<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Stock\StockWriter;
use App\Domain\SupplierReturns\SupplierReturnData;
use App\Domain\SupplierReturns\SupplierReturnRuleException;
use App\Domain\SupplierReturns\SupplierReturnService;
use App\Domain\Suppliers\SupplierBalance;
use App\Livewire\SupplierReturns as S;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class SrFailingAudit extends AuditService
{
    public function __construct(private string $action) {}

    public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
    {
        if ($action === $this->action) {
            throw new RuntimeException('audit down');
        }
        parent::record($action, $subject, $before, $after, $reason);
    }
}

class SrFailingStock extends StockWriter
{
    public function issue(Product $p, string $baseQty, string $type, ?Model $refDoc, ?string $note = null, bool $allowNegative = false, ?StockLot $lot = null, bool $excludeExpired = false): array
    {
        throw new RuntimeException('stock down');
    }
}

// spec: 018-supplier-return-debit-note
class SupplierReturnsTest extends TestCase
{
    use DatabaseMigrations; // the number allocator needs a real level-0 connection

    private const ALL = ['purchase.view', 'purchase.create', 'purchase.void', 'supplier_return.create', 'supplier_return.void', 'supplier.view', 'stock.view', 'product.view_cost'];

    private User $boss;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->boss = $this->userWith(self::ALL);
        $this->actingAs($this->boss);
        $this->supplier = Supplier::create(['code' => 'S-1', 'name' => 'Acme', 'opening_due' => '0', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    private function svc(): SupplierReturnService
    {
        return app(SupplierReturnService::class);
    }

    /** @return array{0: Product, 1: ProductUnit, 2: ProductUnit} product, piece, carton of 12 */
    private function product(string $name = 'Soap'): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => $name, 'category_id' => $cat->id, 'is_active' => true]);

        return [
            $p,
            $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]),
            $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 90]),
        ];
    }

    private function buy(ProductUnit $u, string $qty, string $cost, string $date = '2026-12-10'): Purchase
    {
        return app(PurchaseService::class)->record(new PurchaseData($this->supplier->id, $date, null, null, [
            ['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_date' => null],
        ]), $this->boss);
    }

    private function itemId(Purchase $p): int
    {
        return PurchaseItem::where('purchase_id', $p->id)->firstOrFail()->id;
    }

    private function ret(Purchase $p, string $qty, array $over = [], ?User $by = null): SupplierReturn
    {
        return $this->svc()->create(new SupplierReturnData(...array_merge([
            'purchaseId' => $p->id, 'items' => [['purchase_item_id' => $this->itemId($p), 'quantity' => $qty]],
        ], $over)), $by ?? $this->boss);
    }

    private function due(): string
    {
        return app(SupplierBalance::class)->for([$this->supplier->id])[$this->supplier->id]['due'];
    }

    private function lotQty(Purchase $p): string
    {
        return (string) StockLot::where('purchase_item_id', $this->itemId($p))->sole()->quantity;
    }

    private function avg(Product $p): string
    {
        return bcadd((string) DB::table('products')->where('id', $p->id)->value('avg_cost'), '0', 4);
    }

    private function counter(): int
    {
        return (int) DB::table('number_counters')->where('name', 'supplier_return')->value('last_value');
    }

    private function errors(callable $f): array
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('ValidationException expected');
    }

    private function assertNothingWritten(Purchase $p, string $due, string $lot): void
    {
        $this->assertSame(0, SupplierReturn::count());
        $this->assertSame(0, SupplierReturnItem::count());
        $this->assertSame(0, StockMovement::where('type', 'supplier_return')->count());
        $this->assertSame($due, $this->due());
        $this->assertSame($lot, $this->lotQty($p));
        $this->assertSame(0, $this->counter());
    }

    // 1
    public function test_returning_3_of_10_lowers_the_due_and_empties_the_originating_lot_only(): void
    {
        [$product, $piece] = $this->product();
        $old = $this->buy($piece, '10', '5', '2026-12-01');
        $p = $this->buy($piece, '10', '7');

        $n = $this->ret($p, '3', ['reason' => 'Broken']);

        $this->assertSame('DN-000001', $n->return_no);
        $this->assertSame('21.00', (string) $n->total);
        $this->assertSame('99.00', $this->due()); // 50 + 70 - 21
        $this->assertSame('7.000', $this->lotQty($p));
        $this->assertSame('10.000', $this->lotQty($old)); // FEFO would have taken this one
        $m = StockMovement::where('type', 'supplier_return')->sole();
        $this->assertSame(['-3.000', 'supplier_return', $n->id, $product->id], [(string) $m->quantity, $m->ref_type, $m->ref_id, $m->product_id]);
        $this->assertSame('Broken', AuditLog::where('action', AuditAction::SUPPLIER_RETURN_CREATED)->sole()->reason);
    }

    // 2
    public function test_earlier_active_notes_count_and_voided_ones_do_not(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $first = $this->ret($p, '6');

        $this->assertArrayHasKey('items.0.quantity', $this->errors(fn () => $this->ret($p, '4.001')));
        $this->assertSame(1, SupplierReturn::count());
        $this->svc()->void($first, 'mistake', $this->boss);
        $this->ret($p, '10');
        $this->assertSame('0.00', $this->due());
        $this->assertSame('0.000', $this->lotQty($p));
    }

    // 3
    public function test_goods_already_sold_cannot_be_returned_even_when_other_lots_have_stock(): void
    {
        [$product, $piece] = $this->product('Soap');
        $p = $this->buy($piece, '10', '7');
        $this->buy($piece, '50', '7');
        DB::transaction(fn () => app(StockWriter::class)->issue($product, '8', 'sale', null, null, false, StockLot::where('purchase_item_id', $this->itemId($p))->sole()));

        $e = $this->errors(fn () => $this->ret($p, '3'));
        $this->assertStringContainsString('Soap', $e['items.0.quantity'][0]);
        $this->assertStringContainsString('only 2 left', $e['items.0.quantity'][0]);
        $this->assertNothingWritten($p, '420.00', '2.000');
        $this->ret($p, '2');
        $this->assertSame('0.000', $this->lotQty($p));

        app()->setLocale('bn'); // every digit of the message follows the language, the lot number too
        $bn = $this->errors(fn () => $this->ret($p, '3'))['items.0.quantity'][0];
        $this->assertStringContainsString('লট', $bn);
        $this->assertDoesNotMatchRegularExpression('/[0-9]/', $bn);
    }

    // 4
    public function test_average_cost_is_recomputed_and_logged_and_a_full_return_equals_a_void(): void
    {
        [$product, $piece] = $this->product();
        $this->buy($piece, '10', '100', '2026-12-01');
        $p = $this->buy($piece, '10', '120');
        $this->assertSame('110.0000', $this->avg($product));
        $logs = AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->count();

        $n = $this->ret($p, '5');
        $this->assertSame('106.6667', $this->avg($product)); // (10 x 100 + 5 x 120) / 15
        $this->assertSame($logs + 1, AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->count());
        $this->ret($p, '5');
        $this->assertSame('100.0000', $this->avg($product));
        $this->svc()->void($n, 'x', $this->boss);
        $this->assertSame('106.6667', $this->avg($product));
    }

    // 4: opening stock keeps its weight
    public function test_opening_stock_stays_in_the_recomputed_average(): void
    {
        [$product, $piece] = $this->product();
        DB::table('products')->where('id', $product->id)->update(['avg_cost' => '5']);
        DB::transaction(fn () => app(StockWriter::class)->receive($product, '90', null, 'opening', null, '5'));
        $p = $this->buy($piece, '10', '15');
        $this->assertSame('6.0000', $this->avg($product));

        $this->ret($p, '10');
        $this->assertSame('5.0000', $this->avg($product));
    }

    // 5
    public function test_a_note_above_the_due_leaves_an_advance_and_moves_no_account(): void
    {
        [, $piece] = $this->product();
        $cash = Account::where('type', 'cash')->firstOrFail();
        $p = app(PurchaseService::class)->record(new PurchaseData($this->supplier->id, '2026-12-10', null, null, [
            ['product_unit_id' => $piece->id, 'quantity' => '10', 'unit_cost' => '7', 'expiry_date' => null],
        ], '60', $cash->id), $this->boss);
        $balance = fn () => app(AccountBalance::class)->for([$cash->id])[$cash->id]['balance'];
        $before = $balance();

        $preview = $this->svc()->preview($p->id, [['purchase_item_id' => $this->itemId($p), 'quantity' => '5']], $this->boss);
        $this->assertSame(['10.00', '-25.00', true], [$preview['due_before'], $preview['due_after'], $preview['advance']]);
        $this->ret($p, '5');
        $this->assertSame('-25.00', $this->due());
        $this->assertSame($before, $balance());
    }

    // 6
    public function test_void_purchase_and_debit_note_block_each_other(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $n = $this->ret($p, '1');
        try {
            app(PurchaseService::class)->void($p, 'r', $this->boss);
            $this->fail('refusal expected');
        } catch (PurchaseRuleException $e) {
            $this->assertSame('purchases.errors.has_return', $e->getMessage());
        }
        $this->svc()->void($n, 'r', $this->boss);
        app(PurchaseService::class)->void($p, 'r', $this->boss);
        $this->assertArrayHasKey('purchase_id', $this->errors(fn () => $this->ret($p, '1')));
    }

    // 7, 10
    public function test_any_failure_rolls_everything_back_and_gives_the_number_back(): void
    {
        [$product, $piece] = $this->product();
        $this->buy($piece, '10', '5', '2026-12-01');
        $p = $this->buy($piece, '10', '7');
        $avg = $this->avg($product);

        $fakes = [
            [StockWriter::class, new SrFailingStock],
            [AuditService::class, new SrFailingAudit(AuditAction::PRODUCT_COST_CHANGED)],
            [AuditService::class, new SrFailingAudit(AuditAction::SUPPLIER_RETURN_CREATED)],
        ];
        foreach ($fakes as [$class, $fake]) {
            $this->app->instance($class, $fake);
            try {
                $this->ret($p, '3');
                $this->fail('failure expected');
            } catch (RuntimeException $e) {
                $this->assertStringEndsWith('down', $e->getMessage());
            }
            $this->app->forgetInstance($class);
            $this->assertNothingWritten($p, '120.00', '10.000');
            $this->assertSame($avg, $this->avg($product));
        }
        $this->assertSame(['DN-000001', 'DN-000002'], [$this->ret($p, '1')->return_no, $this->ret($p, '1')->return_no]);
    }

    // 8
    public function test_void_restores_stock_and_due_audits_and_cannot_repeat(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $n = $this->ret($p, '4');
        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->svc()->void($n, ' ', $this->boss)));

        $this->svc()->void($n, 'wrong goods', $this->boss);
        $this->assertSame(['void', 'wrong goods', $this->boss->id], [$n->status, $n->void_reason, $n->voided_by]);
        $this->assertSame('70.00', $this->due());
        $this->assertSame('10.000', $this->lotQty($p));
        $m = StockMovement::where('type', 'adjustment')->sole();
        $this->assertSame(['4.000', 'supplier_return', $n->id], [(string) $m->quantity, $m->ref_type, $m->ref_id]);
        $this->assertSame('wrong goods', AuditLog::where('action', AuditAction::SUPPLIER_RETURN_VOIDED)->sole()->reason);

        $this->expectException(SupplierReturnRuleException::class);
        $this->svc()->void($n, 'again', $this->boss);
    }

    // 8, 10
    public function test_an_audit_failure_rolls_the_void_back(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $n = $this->ret($p, '4');
        $this->app->instance(AuditService::class, new SrFailingAudit(AuditAction::SUPPLIER_RETURN_VOIDED));
        try {
            $this->svc()->void($n, 'x', $this->boss);
            $this->fail('failure expected');
        } catch (RuntimeException) {
        }
        $this->assertSame('active', $n->fresh()->status);
        $this->assertSame('6.000', $this->lotQty($p));
    }

    // 9
    public function test_no_edit_or_delete_exists(): void
    {
        foreach (['update', 'edit', 'delete', 'destroy'] as $m) {
            $this->assertFalse(method_exists(SupplierReturnService::class, $m));
        }
        foreach (Route::getRoutes() as $r) {
            if (str_starts_with($r->uri(), 'supplier-returns')) {
                $this->assertSame(['GET', 'HEAD'], $r->methods());
            }
        }
        [, $piece] = $this->product();
        $n = $this->ret($this->buy($piece, '10', '7'), '1');
        foreach ([fn () => $n->update(['total' => '1']), fn () => $n->delete(), fn () => $n->items->first()->delete()] as $write) {
            try {
                $write();
                $this->fail('write must be refused');
            } catch (LogicException) {
            }
        }
        $this->assertSame('7.00', (string) $n->fresh()->total);
    }

    // 11
    public function test_the_same_token_saves_once(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $a = $this->ret($p, '2', ['idempotencyToken' => 'tok']);
        $b = $this->ret($p, '2', ['idempotencyToken' => 'tok']);
        $this->assertSame($a->id, $b->id);
        $this->assertSame('8.000', $this->lotQty($p));
    }

    // 12
    public function test_cartons_convert_to_pieces_and_rounding_never_exceeds_the_bill(): void
    {
        [, , $carton] = $this->product();
        $p = $this->buy($carton, '3', '33.3333'); // line total 100.00
        $a = $this->ret($p, '1');
        $this->assertSame('12.000', (string) $a->items->first()->base_qty);
        $this->assertSame('24.000', $this->lotQty($p));
        $this->assertSame('33.33', (string) $a->total);
        $this->ret($p, '1');
        $this->assertSame('33.34', (string) $this->ret($p, '1')->total); // the last one takes the remainder
        $this->assertSame('0.00', $this->due());
    }

    public function test_bad_input_is_rejected(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $other = $this->buy($piece, '10', '7');
        $cases = [
            ['items', '0', []], ['items.0.quantity', '-1', []], ['items.0.quantity', '1.0001', []],
            ['date', '1', ['date' => '2026-12-21']], ['date', '1', ['date' => '2026-02-30']], ['date', '1', ['date' => '2026-12-09']],
            ['reason', '1', ['reason' => str_repeat('x', 256)]],
            ['items.0.purchase_item_id', '1', ['items' => [['purchase_item_id' => $this->itemId($other), 'quantity' => '1']]]],
        ];
        foreach ($cases as [$key, $qty, $over]) {
            $this->assertArrayHasKey($key, $this->errors(fn () => $this->ret($p, $qty, $over)), $key.' '.$qty);
        }
        $this->assertNothingWritten($p, '140.00', '10.000');
    }

    // 13
    public function test_permissions_are_checked_on_routes_services_and_screens(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $n = $this->ret($p, '1');
        $viewer = $this->userWith(['purchase.view']);
        foreach ([fn () => $this->ret($p, '1', [], $viewer), fn () => $this->svc()->void($n, 'x', $viewer)] as $f) {
            try {
                $f();
                $this->fail('403 expected');
            } catch (AuthorizationException) {
            }
        }
        $this->actingAs($viewer)->get('/supplier-returns/create')->assertForbidden();
        $this->get('/supplier-returns')->assertOk()->assertSee('DN-000001')->assertDontSee('/supplier-returns/create');
        $this->get('/supplier-returns/DN-000001')->assertOk()->assertDontSee('openVoid', false)->assertDontSee(__('supplier_returns.fields.unit_cost'));
        $this->get('/purchases/'.$p->id)->assertOk()->assertDontSee('/supplier-returns/create');
        Livewire::actingAs($viewer)->test(S\Show::class, ['supplier_return' => $n->return_no])->call('confirmVoid')->assertForbidden();

        $none = $this->userWith(['dashboard.view']);
        $this->actingAs($none)->get('/supplier-returns')->assertForbidden();
        $this->get('/supplier-returns/DN-000001')->assertForbidden();
        $this->get('/')->assertDontSee('/supplier-returns');
    }

    public function test_the_ledger_shows_the_note_and_flags_a_voided_one(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $n = $this->ret($p, '1');
        $this->get('/suppliers/'.$this->supplier->id)->assertOk()->assertSee('Debit note DN-000001')->assertSee('/supplier-returns/'.$n->id);
        $this->get('/stock/movements')->assertOk()->assertSee('/supplier-returns/DN-000001');
        $this->svc()->void($n, 'x', $this->boss);
        $this->get('/suppliers/'.$this->supplier->id)->assertOk()->assertDontSee('Debit note DN-000001');
    }

    public function test_form_saves_once_from_the_purchase_button_and_shows_row_errors(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $id = $this->itemId($p);
        $this->get('/purchases/'.$p->id)->assertSee('/supplier-returns/create?purchase='.$p->id);

        $c = Livewire::withQueryParams(['purchase' => $p->id])->test(S\Form::class)->assertSet('purchaseId', $p->id);
        $c->call('save')->assertHasErrors('form');
        $c->set("qty.$id", '11')->call('save')->assertHasErrors("qty.$id");
        $c->set("qty.$id", '২')->assertHasNoErrors()->assertSee('14.00')->call('save')->assertHasNoErrors()->assertSet('savedNo', 'DN-000001');
        $c->call('save');
        $this->assertSame(1, SupplierReturn::count());
        $c->call('newReturn')->assertSet('purchaseId', 0)
            ->set('supplierId', (string) $this->supplier->id)->assertSee('PUR-000001')
            ->set('choice', (string) $p->id)->assertSet('purchaseId', $p->id);
        $c->call('changePurchase')->set('purchaseNo', 'pur-000009')->call('findPurchase')->assertHasErrors('purchaseNo');
    }

    public function test_list_filters_and_detail_void_dialog(): void
    {
        [, $piece] = $this->product();
        $p = $this->buy($piece, '10', '7');
        $this->ret($p, '1', ['date' => '2026-12-12']);
        $this->ret($p, '1');
        Livewire::test(S\Index::class)->assertSee('DN-000001')->assertSee('DN-000002')
            ->set('dateTo', '2026-12-12')->assertSee('DN-000001')->assertDontSee('DN-000002')
            ->set('dateTo', '')->set('q', '0002')->assertDontSee('DN-000001');
        Livewire::test(S\Show::class, ['supplier_return' => 'DN-000001'])->call('openVoid')
            ->call('confirmVoid')->assertSet('dialogError', __('supplier_returns.errors.reason_required'))
            ->set('voidReason', 'bad')->call('confirmVoid')->assertSet('voidOpen', false)->assertSee(__('supplier_returns.warnings.voided_banner'));
        Livewire::test(S\Index::class)->set('status', 'void')->assertSee('DN-000001')->assertDontSee('DN-000002');
        $this->get('/supplier-returns/DN-999999')->assertNotFound();
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/supplier_returns.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
