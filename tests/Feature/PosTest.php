<?php

namespace Tests\Feature;

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NeedsConfirmation;
use App\Domain\Invoices\PosLookup;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\StockWriter;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// contract: 016-pos v1
class PosTest extends TestCase
{
    use DatabaseMigrations; // not RefreshDatabase: the number allocator and stock writer need a real level-0 connection

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Account::where('type', 'cash')->exists() || Account::forceCreate(['name' => 'Cash', 'type' => 'cash', 'is_default' => true, 'is_active' => true]);
        $this->boss = $this->userWith(['pos.use', 'invoice.create', 'invoice.change_price', 'product.view_cost']);
        $this->actingAs($this->boss);
    }

    /** @param list<string> $keys */
    private function userWith(array $keys): User
    {
        $u = User::factory()->create();
        $r = Role::create(['name' => 'r'.uniqid()]);
        $r->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
        $u->roles()->attach($r);
        Permissions::flush();

        return $u;
    }

    /** @return array{0: Product, 1: ProductUnit, 2: ProductUnit} product, piece (x1, list 8), carton (x12, list 100) */
    private function product(string $sku = 'P1', bool $active = true): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => "Soap $sku", 'name_bn' => "সাবান $sku", 'category_id' => $cat->id, 'is_active' => $active]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8, 'barcode' => "pc-$sku"]);
        $carton = $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 100, 'barcode' => "ct-$sku"]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '5']);

        return [$p, $piece, $carton];
    }

    private function lot(Product $p, string $qty, ?string $expiry = null): StockLot
    {
        return DB::transaction(fn () => app(StockWriter::class)->receive($p, $qty, $expiry, 'opening', null, '5'));
    }

    private function retailer(string $limit = '100000'): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop', 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => $limit, 'opening_due' => '0', 'is_active' => true]);
    }

    private function make(Retailer $r, ProductUnit $u, string $qty, array $over = [], ?User $by = null): Invoice
    {
        return app(InvoiceService::class)->create(new InvoiceData(...array_merge([
            'retailerId' => $r->id, 'date' => now()->toDateString(), 'source' => 'pos',
            'items' => [['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_price' => (string) $u->wholesale_price]],
        ], $over)), $by ?? $this->boss);
    }

    // 2
    public function test_carton_barcode_finds_the_carton_and_saves_base_quantity(): void
    {
        [$p, , $carton] = $this->product();
        $lot = $this->lot($p, '30');

        $row = app(PosLookup::class)->search(' ct-P1 ')[0];
        $this->assertSame($carton->id, $row['unit_id']);
        $this->assertTrue($row['exact']);
        $this->assertSame('12.000', $row['qty_in_base']);
        $this->assertSame('100.00', $row['price']);
        $this->assertSame('30.000', $row['available_base']);

        $inv = $this->make($this->retailer(), $carton, '2');

        $this->assertSame('24.000', (string) InvoiceItem::where('invoice_id', $inv->id)->sole()->base_qty);
        $this->assertSame('6.000', (string) $lot->fresh()->quantity);
    }

    // 3
    public function test_pos_and_order_source_have_identical_effect(): void
    {
        $results = [];
        foreach (['order' => 'A', 'pos' => 'B'] as $source => $sku) {
            [$p, $piece] = $this->product($sku);
            $late = $this->lot($p, '10', now()->addYear()->toDateString());
            $early = $this->lot($p, '4', now()->addMonth()->toDateString());
            $r = $this->retailer();

            $inv = $this->make($r, $piece, '6', ['source' => $source, 'paidAmount' => '0']);

            $this->assertSame($source, $inv->fresh()->source);
            $results[] = [
                'serial_step' => $inv->serial - count($results),
                'total' => (string) $inv->total,
                'due' => app(RetailerBalance::class)->for([$r->id])[$r->id]['due'],
                'lots' => [(string) $early->fresh()->quantity, (string) $late->fresh()->quantity],
                'costs' => InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->pluck('cost_at_sale')->map(fn ($c) => (string) $c)->all(),
            ];
        }

        $this->assertSame($results[0], $results[1]);
        $this->assertSame(['0.000', '8.000'], $results[1]['lots']); // FEFO
        $this->assertSame('48.00', $results[1]['due']);
    }

    public function test_unknown_source_is_rejected_and_writes_nothing(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');

        try {
            $this->make($this->retailer(), $piece, '1', ['source' => 'web']);
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('source', $e->errors());
        }
        $this->assertSame(0, Invoice::count());
    }

    // 4
    public function test_insufficient_stock_blocks_and_names_the_product(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '3');

        try {
            $this->make($this->retailer(), $piece, '4');
            $this->fail('stock error expected');
        } catch (InvoiceRuleException $e) {
            $this->assertSame('invoices.errors.stock_short', $e->getMessage());
        }
        $this->assertSame(0, Invoice::count());
    }

    // 5
    public function test_over_limit_needs_confirmation_then_records_over_limit(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer('10');

        try {
            $this->make($r, $piece, '2');
            $this->fail('NeedsConfirmation expected');
        } catch (NeedsConfirmation) {
            $this->assertSame(0, Invoice::count());
        }

        $this->assertTrue($this->make($r, $piece, '2', ['confirmedOverLimit' => true])->over_limit);
    }

    // 7
    public function test_forged_price_is_rejected_without_permission_and_audited_with_it(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $items = ['items' => [['product_unit_id' => $piece->id, 'quantity' => '1', 'unit_price' => '1']]];

        try {
            $this->make($this->retailer(), $piece, '1', $items, $this->userWith(['pos.use', 'invoice.create']));
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.unit_price', $e->errors());
        }
        $this->assertSame(0, Invoice::count());

        $this->make($this->retailer(), $piece, '1', $items);
        $this->assertSame(1, AuditLog::where('action', AuditAction::INVOICE_PRICE_CHANGED)->count());
    }

    // 11
    public function test_same_token_creates_one_invoice(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();

        $a = $this->make($r, $piece, '2', ['token' => 'tok-1']);
        $b = $this->make($r, $piece, '2', ['token' => 'tok-1']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Invoice::count());
        $this->assertSame('8.000', (string) $lot->fresh()->quantity);
    }

    // 12
    public function test_pos_route_is_forbidden_without_pos_use(): void
    {
        $this->actingAs($this->userWith(['invoice.create']))->get('/pos')->assertForbidden();
        $this->actingAs($this->userWith(['pos.use']))->get('/pos')->assertForbidden();
    }

    // 12
    public function test_lookup_rows_never_carry_cost_and_skip_inactive_or_deleted(): void
    {
        [, $piece] = $this->product('A');
        [, $inactive] = $this->product('B', false);
        [$gone, $deleted] = $this->product('C');
        $gone->delete();
        $keys = ['unit_id', 'product_id', 'name', 'sku', 'unit_name', 'qty_in_base', 'price', 'available_base', 'barcode', 'exact'];

        $found = app(PosLookup::class)->search('Soap');
        $saved = app(PosLookup::class)->units([$inactive->id, $deleted->id, $piece->id, 999999, 'x']);

        foreach ([$found, $saved] as $rows) {
            $this->assertCount(1, $rows);
            $this->assertSame($keys, array_keys($rows[0]));
            $this->assertSame($piece->id, $rows[0]['unit_id']);
            $this->assertFalse($rows[0]['exact']);
        }
    }
}
