<?php

namespace Tests\Feature;

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceDeliveryCheck;
use App\Domain\Invoices\InvoiceReturnCheck;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NeedsConfirmation;
use App\Domain\Invoices\NumberAllocator;
use App\Domain\Invoices\PaymentRecorder;
use App\Domain\Products\ProductLookup;
use App\Domain\Products\ProductUsage;
use App\Domain\Retailers\BalanceSource;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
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
use App\Models\StockMovement;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/** SQLite ignores FOR UPDATE; this grammar leaves a visible marker so the test can see where a lock was requested. */
class InvoiceLockMarkingGrammar extends SQLiteGrammar
{
    protected function compileLock(\Illuminate\Database\Query\Builder $query, $value)
    {
        return $value ? ' /* LOCK-FOR-UPDATE */' : '';
    }
}

/** Stand-in for spec 013: records calls and can fail on demand. */
class FakePaymentRecorder implements PaymentRecorder
{
    /** @var list<array{invoice: int, retailer: int, amount: string, account: ?int, by: int, reversed: bool}> */
    public array $calls = [];

    public int $reverseCalls = 0;

    public ?string $lastReason = null;

    public bool $failPay = false;

    public bool $failReverse = false;

    public function isAvailable(): bool
    {
        return true;
    }

    public function forInvoice(Invoice $i, string $amount, ?int $accountId, User $by): void
    {
        if ($this->failPay) {
            throw new RuntimeException('payment down');
        }
        $this->calls[] = ['invoice' => $i->id, 'retailer' => $i->retailer_id, 'amount' => $amount, 'account' => $accountId, 'by' => $by->id, 'reversed' => false];
    }

    public function reverseForInvoice(Invoice $i, string $reason, User $by): void
    {
        if ($this->failReverse) {
            throw new RuntimeException('reverse down');
        }
        $this->reverseCalls++;
        $this->lastReason = $reason;
        foreach ($this->calls as &$c) {
            $c['reversed'] = $c['reversed'] || $c['invoice'] === $i->id;
        }
    }
}

/** The credit side of the retailer balance, fed by the fake recorder (what spec 013 will do for real). */
class FakePaidSource implements BalanceSource
{
    public function __construct(private FakePaymentRecorder $rec) {}

    public function kind(): string
    {
        return 'paid';
    }

    public function totals(array $ids): array
    {
        $out = [];
        foreach ($this->rec->calls as $c) {
            if (! $c['reversed'] && in_array($c['retailer'], $ids, true)) {
                $out[$c['retailer']] = ['debit' => '0.00', 'credit' => bcadd($out[$c['retailer']]['credit'] ?? '0', $c['amount'], 2)];
            }
        }

        return $out;
    }

    public function hasActivity(int $retailerId): bool
    {
        return false;
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        return [];
    }
}

class InvoiceFailingAudit extends AuditService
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

/** Fails on the Nth issue() call, after the earlier rows already moved stock. */
class InvoiceFailingStock extends StockWriter
{
    public int $calls = 0;

    public function __construct(private int $failOn) {}

    public function issue(Product $p, string $baseQty, string $type, ?Model $refDoc, ?string $note = null, bool $allowNegative = false, ?StockLot $lot = null, bool $excludeExpired = false): array
    {
        if (++$this->calls >= $this->failOn) {
            throw new RuntimeException('stock down');
        }

        return parent::issue($p, $baseQty, $type, $refDoc, $note, $allowNegative, $lot, $excludeExpired);
    }
}

class InvoicesTest extends TestCase
{
    use DatabaseMigrations; // not RefreshDatabase: the number allocator and stock writer need a real level-0 connection

    private FakePaymentRecorder $pay;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->pay = new FakePaymentRecorder;
        $this->app->instance(PaymentRecorder::class, $this->pay);
        app(BalanceSourceRegistry::class)->register(new FakePaidSource($this->pay));
        $this->boss = $this->userWith(['invoice.view', 'invoice.create', 'invoice.void', 'invoice.change_price', 'product.view_cost', 'stock.view']);
        $this->actingAs($this->boss);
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

    private function svc(): InvoiceService
    {
        return app(InvoiceService::class);
    }

    /** @return array{0: Product, 1: ProductUnit, 2: ProductUnit} product, piece (x1, list 8), carton (x12, list 100) */
    private function product(string $sku = 'P1', string $avg = '5', bool $active = true): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => $sku, 'category_id' => $cat->id, 'is_active' => $active]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        $carton = $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 100]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => $avg]);

        return [$p, $piece, $carton];
    }

    private function lot(Product $p, string $qty, ?string $expiry = null, string $cost = '5'): StockLot
    {
        return DB::transaction(fn () => app(StockWriter::class)->receive($p, $qty, $expiry, 'opening', null, $cost));
    }

    private function retailer(string $limit = '100000', string $opening = '0', bool $active = true): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => $limit, 'opening_due' => $opening, 'is_active' => $active]);
    }

    private function row(ProductUnit $u, string $qty, ?string $price = null, string $disc = '0'): array
    {
        return ['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_price' => $price ?? (string) $u->wholesale_price, 'discount_amount' => $disc];
    }

    private function data(Retailer $r, array $items, array $over = []): InvoiceData
    {
        return new InvoiceData(...array_merge(['retailerId' => $r->id, 'date' => '2026-12-15', 'items' => $items], $over));
    }

    private function make(Retailer $r, array $items, array $over = [], ?User $by = null): Invoice
    {
        return $this->svc()->create($this->data($r, $items, $over), $by ?? $this->boss);
    }

    private function due(Retailer $r): string
    {
        return app(RetailerBalance::class)->for([$r->id])[$r->id]['due'];
    }

    private function qty(StockLot $l): string
    {
        return (string) $l->fresh()->quantity;
    }

    private function counter(): int
    {
        return (int) DB::table('number_counters')->where('name', 'invoice')->value('last_value');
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

    private function raises(callable $f, string $class): void
    {
        try {
            $f();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);

            return;
        }
        $this->fail("$class expected");
    }

    private function ruleKey(callable $f): InvoiceRuleException
    {
        try {
            $f();
        } catch (InvoiceRuleException $e) {
            return $e;
        }
        $this->fail('InvoiceRuleException expected');
    }

    // 1
    public function test_create_stores_header_and_items_decreases_stock_fefo_and_raises_due_by_total_minus_paid(): void
    {
        [$p, $piece] = $this->product();
        $late = $this->lot($p, '10', '2027-06-01');
        $early = $this->lot($p, '10', '2027-01-01');
        $none = $this->lot($p, '10', null);
        $r = $this->retailer();
        $this->assertSame('0.00', $this->due($r));

        $inv = $this->make($r, [$this->row($piece, '5')], ['paidAmount' => '15']);

        $this->assertSame('INV-000001', $inv->invoice_no);
        $this->assertSame(1, $inv->serial);
        $this->assertNull($inv->fiscal_year);
        $this->assertSame('active', $inv->status);
        $this->assertSame('off', $inv->vat_mode_snapshot);
        $this->assertSame('40.00', (string) $inv->subtotal);
        $this->assertSame('40.00', (string) $inv->total);
        $this->assertSame('15.00', (string) $inv->paid_amount);
        $this->assertSame($this->boss->id, $inv->created_by);
        $this->assertSame('2026-12-15', $inv->invoice_date->toDateString());
        $this->assertSame(1, InvoiceItem::count());
        $item = InvoiceItem::first();
        $this->assertSame($early->id, $item->stock_lot_id); // earliest expiry first
        $this->assertSame('5.000', (string) $item->base_qty);
        $this->assertSame('5.000', (string) $item->quantity);
        $this->assertSame('8.00', (string) $item->unit_price);
        $this->assertSame('default', $item->price_source);
        $this->assertSame('10.00', (string) $item->mrp);
        $this->assertSame('40.00', (string) $item->line_total);

        $this->assertSame('5.000', $this->qty($early));
        $this->assertSame('10.000', $this->qty($late));
        $this->assertSame('10.000', $this->qty($none));
        $m = StockMovement::where('type', 'sale')->sole();
        $this->assertSame('-5.000', (string) $m->quantity);
        $this->assertSame('invoice', $m->ref_type);
        $this->assertSame($inv->id, $m->ref_id);

        $this->assertSame('25.00', $this->due($r), 'due rises by total - paid (40 - 15)'); // opening 0 + 40 invoiced - 15 paid
        $this->assertCount(1, $this->pay->calls);
        $this->assertSame('40.00', app(RetailerBalance::class)->for([$r->id])[$r->id]['invoiced']);
        $this->assertSame('15.00', app(RetailerBalance::class)->for([$r->id])[$r->id]['paid']);
    }

    // 2
    public function test_an_item_spanning_two_lots_becomes_two_rows_that_add_up(): void
    {
        [$p, , $carton] = $this->product();
        $a = $this->lot($p, '3', '2027-01-01');
        $b = $this->lot($p, '20', '2027-06-01');
        $r = $this->retailer();

        $inv = $this->make($r, [$this->row($carton, '1', '100', '10')]);

        $items = InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertSame($a->id, $items[0]->stock_lot_id);
        $this->assertSame('3.000', (string) $items[0]->base_qty);
        $this->assertSame('0.250', (string) $items[0]->quantity);
        $this->assertSame($b->id, $items[1]->stock_lot_id);
        $this->assertSame('9.000', (string) $items[1]->base_qty);
        $this->assertSame('0.750', (string) $items[1]->quantity);
        $this->assertSame('100.00', (string) $items[0]->unit_price); // price fields are shared
        $this->assertSame('100.00', (string) $items[1]->unit_price);
        $this->assertSame('10.00', bcadd((string) $items[0]->discount_amount, (string) $items[1]->discount_amount, 2));
        $this->assertSame('90.00', bcadd((string) $items[0]->line_total, (string) $items[1]->line_total, 2));
        $this->assertSame('90.00', (string) $inv->total);
        $this->assertSame('0.000', $this->qty($a));
        $this->assertSame('11.000', $this->qty($b));
    }

    // 3
    public function test_short_stock_saves_nothing_consumes_no_number_and_names_product_and_available(): void
    {
        [$p, $piece, $carton] = $this->product('SOAP');
        $lot = $this->lot($p, '5');
        $r = $this->retailer();

        // rows are summed per product: 4 + 24 base > 5
        $e = $this->ruleKey(fn () => $this->make($r, [$this->row($piece, '4'), $this->row($carton, '2')]));
        $this->assertSame('invoices.errors.stock_short', $e->getMessage());
        $this->assertStringContainsString('SOAP', $e->params['products']);
        $this->assertStringContainsString('available 5', $e->params['products']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceItem::count());
        $this->assertSame(0, $this->counter(), 'no number consumed');
        $this->assertSame('5.000', $this->qty($lot));
        $this->assertSame(0, StockMovement::where('type', 'sale')->count());

        $ok = $this->make($r, [$this->row($piece, '5')]);
        $this->assertSame('INV-000001', $ok->invoice_no);
    }

    // 4
    public function test_expired_lots_are_never_used_and_only_expired_stock_blocks_the_sale(): void
    {
        [$p, $piece] = $this->product();
        $expired = $this->lot($p, '10', '2026-12-14'); // yesterday
        $today = $this->lot($p, '3', '2026-12-15');    // the expiry day itself is still sellable
        $r = $this->retailer();

        $this->assertSame('3.000', app(StockWriter::class)->availableForSale($p));
        $inv = $this->make($r, [$this->row($piece, '3')]);
        $this->assertSame($today->id, InvoiceItem::where('invoice_id', $inv->id)->sole()->stock_lot_id);
        $this->assertSame('10.000', $this->qty($expired));

        $e = $this->ruleKey(fn () => $this->make($r, [$this->row($piece, '1')]));
        $this->assertSame('invoices.errors.stock_short', $e->getMessage());
        $this->assertStringContainsString('available 0', $e->params['products']);
        $this->assertSame('10.000', $this->qty($expired));

        $pre = $this->svc()->preview($this->data($r, [$this->row($piece, '1')]), $this->boss);
        $this->assertTrue($pre->rows[0]['short']);
        $this->assertSame('0.000', $pre->rows[0]['available']);
        $this->assertSame('0', rtrim(rtrim($pre->shortProducts[0]['available'], '0'), '.'));

        // the writer still draws expired lots unless asked not to (spec 011 default unchanged)
        DB::transaction(fn () => app(StockWriter::class)->issue($p, '1', 'adjustment', null));
        $this->assertSame('9.000', $this->qty($expired));
    }

    // 5
    public function test_numbers_are_consecutive_and_a_failed_invoice_does_not_consume_one(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '1000');
        $r = $this->retailer();
        $nos = [];
        for ($i = 1; $i <= 20; $i++) {
            if ($i === 8) { // a failure in the middle must leave no gap
                $this->ruleKey(fn () => $this->make($r, [$this->row($piece, '5000')]));
            }
            $nos[] = $this->make($r, [$this->row($piece, '1')])->invoice_no;
        }
        $this->assertSame(array_map(fn ($n) => sprintf('INV-%06d', $n), range(1, 20)), $nos);
        $this->assertSame(20, $this->counter());
        $this->assertSame(20, Invoice::distinct()->count('invoice_no'));
        $this->assertSame(range(1, 20), Invoice::orderBy('serial')->pluck('serial')->all());
    }

    // 5 (concurrency): SQLite cannot run parallel requests, so the proof is the lock position.
    public function test_the_counter_row_is_locked_inside_the_transaction_before_it_is_written(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();
        $conn = DB::connection();
        $conn->setQueryGrammar(new InvoiceLockMarkingGrammar($conn));
        $conn->enableQueryLog();
        $levelAtLock = null;
        DB::listen(function ($q) use (&$levelAtLock) {
            if (str_contains($q->sql, 'number_counters') && str_contains($q->sql, 'LOCK-FOR-UPDATE')) {
                $levelAtLock = DB::transactionLevel();
            }
        });

        $this->make($r, [$this->row($piece, '1')]);

        $this->assertGreaterThanOrEqual(1, $levelAtLock, 'lock taken inside a transaction');
        $log = collect($conn->getQueryLog())->pluck('query');
        $lock = $log->search(fn ($q) => str_contains($q, 'from "number_counters"') && str_contains($q, 'LOCK-FOR-UPDATE'));
        $bump = $log->search(fn ($q) => str_starts_with($q, 'update "number_counters"'));
        $insert = $log->search(fn ($q) => str_starts_with($q, 'insert into "invoices"'));
        $this->assertIsInt($lock);
        $this->assertIsInt($bump);
        $this->assertIsInt($insert);
        $this->assertLessThan($bump, $lock);
        $this->assertLessThan($insert, $bump);
    }

    public function test_allocator_needs_a_transaction_and_each_fiscal_year_has_its_own_sequence(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        try {
            NumberAllocator::next('invoice');
            $this->fail('LogicException expected');
        } catch (LogicException $e) {
            $this->assertStringContainsString('transaction', $e->getMessage());
        }
        $seq = DB::transaction(fn () => [
            NumberAllocator::next('invoice', '2026-2027'), NumberAllocator::next('invoice', '2026-2027'), NumberAllocator::next('invoice', '2027-2028'), NumberAllocator::next('invoice'),
        ]);
        $this->assertSame([1, 2, 1, 1], $seq, 'the serial restarts per fiscal year');
        try {
            DB::transaction(function () {
                NumberAllocator::next('invoice', '2026-2027');
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(3, DB::transaction(fn () => NumberAllocator::next('invoice', '2026-2027')), 'a rolled-back number is given back');
    }

    // 6
    public function test_a_changed_price_needs_the_permission_is_stored_manual_and_audited(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '50');
        $r = $this->retailer();
        $clerk = $this->userWith(['invoice.create', 'invoice.view']);

        $e = $this->errors(fn () => $this->make($r, [$this->row($piece, '2', '7')], by: $clerk));
        $this->assertArrayHasKey('items.0.unit_price', $e);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->counter());
        $this->assertSame(0, AuditLog::where('action', AuditAction::INVOICE_PRICE_CHANGED)->count());
        // the same list price is fine without the permission and writes no price audit
        $this->make($r, [$this->row($piece, '2')], by: $clerk);
        $this->assertSame(0, AuditLog::where('action', AuditAction::INVOICE_PRICE_CHANGED)->count());
        $this->assertSame('default', InvoiceItem::first()->price_source);

        $inv = $this->make($r, [$this->row($piece, '2', '7.50')]);
        $item = InvoiceItem::where('invoice_id', $inv->id)->sole();
        $this->assertSame('manual', $item->price_source);
        $this->assertSame('7.50', (string) $item->unit_price);
        $this->assertSame('8.00', (string) $item->list_price);
        $this->assertSame('15.00', (string) $inv->total);
        $log = AuditLog::where('action', AuditAction::INVOICE_PRICE_CHANGED)->sole();
        $this->assertSame('invoice_item', $log->entity_type);
        $this->assertSame($item->id, $log->entity_id);
        $this->assertSame('8.00', $log->old_values['unit_price']);
        $this->assertSame('7.50', $log->new_values['unit_price']);
    }

    // 7
    public function test_over_limit_needs_confirmation_then_is_stored_and_never_blocks(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '500');
        $r = $this->retailer('100', '50'); // due 50, limit 100
        $items = [$this->row($piece, '10')]; // total 80 => 130 > 100

        try {
            $this->make($r, $items);
            $this->fail('NeedsConfirmation expected');
        } catch (NeedsConfirmation $e) {
            $this->assertSame('invoices.warnings.over_limit', $e->getMessage());
            $this->assertTrue($e->preview->overLimit);
            $this->assertSame('50.00', $e->preview->dueBefore);
            $this->assertSame('130.00', $e->preview->dueAfter);
            $this->assertSame('100.00', $e->preview->creditLimit);
        }
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->counter());
        $this->assertSame('0.000', bcsub('500', (string) StockLot::sum('quantity'), 3));

        $inv = $this->make($r, $items, ['confirmedOverLimit' => true]);
        $this->assertTrue($inv->over_limit);
        $this->assertSame('50.00', (string) $inv->due_before);
        $this->assertSame('100.00', (string) $inv->credit_limit_snapshot);
        $this->assertSame('INV-000001', $inv->invoice_no);

        // paying enough keeps it under the limit: no confirmation, flag false
        $r2 = $this->retailer('100', '50');
        $ok = $this->make($r2, $items, ['paidAmount' => '40']); // 50 + 80 - 40 = 90
        $this->assertFalse($ok->over_limit);
    }

    // 8
    public function test_line_and_invoice_discounts_amount_and_percent_give_the_right_totals(): void
    {
        [$p, $piece, $carton] = $this->product();
        $this->lot($p, '500');
        $r = $this->retailer();
        $items = [$this->row($piece, '10', '8', '5'), $this->row($carton, '1')]; // 80-5 + 100 = 175; subtotal 180

        $pct = $this->make($r, $items, ['discountType' => 'percent', 'discountValue' => '10']);
        $this->assertSame('180.00', (string) $pct->subtotal);
        $this->assertSame('22.50', (string) $pct->discount_total); // 5 + 17.50
        $this->assertSame('157.50', (string) $pct->total);
        $this->assertSame('percent', $pct->discount_type);
        $this->assertSame('10.00', (string) $pct->discount_value);
        $this->assertSame('75.00', (string) InvoiceItem::where('invoice_id', $pct->id)->orderBy('id')->first()->line_total); // invoice discount is not spread

        $amt = $this->make($r, $items, ['discountType' => 'amount', 'discountValue' => '20']);
        $this->assertSame('25.00', (string) $amt->discount_total);
        $this->assertSame('155.00', (string) $amt->total);

        $none = $this->make($r, $items);
        $this->assertSame('5.00', (string) $none->discount_total);
        $this->assertNull($none->discount_type);
        $this->assertSame('175.00', (string) $none->total);

        // percent rounds to 2 decimals: 33.33% of 175 = 58.3275 -> 58.33
        $odd = $this->make($r, $items, ['discountType' => 'percent', 'discountValue' => '33.33']);
        $this->assertSame('63.33', (string) $odd->discount_total);

        $this->assertArrayHasKey('discount_value', $this->errors(fn () => $this->make($r, $items, ['discountType' => 'amount', 'discountValue' => '175.01'])));
        $this->assertArrayHasKey('discount_value', $this->errors(fn () => $this->make($r, $items, ['discountType' => 'percent', 'discountValue' => '101'])));
        $this->assertArrayHasKey('items.0.discount_amount', $this->errors(fn () => $this->make($r, [$this->row($piece, '1', '8', '8.01')])));
    }

    // 8
    public function test_below_cost_warning_is_returned_only_to_users_who_can_see_cost(): void
    {
        [$p, $piece, $carton] = $this->product('P1', '5');
        [$q, $qpiece] = $this->product('P2', '5');
        $r = $this->retailer();
        $seller = $this->userWith(['invoice.create', 'invoice.view', 'invoice.change_price']); // may change price, may not see cost

        $items = [$this->row($piece, '1', '4'), $this->row($qpiece, '1', '5'), $this->row($carton, '1', '50')]; // 4 < 5, 5 = 5, 50/12 = 4.17 < 5
        $cost = $this->svc()->preview($this->data($r, $items), $this->boss);
        $this->assertSame(['P1'], $cost->belowCost); // one product once
        $blind = $this->svc()->preview($this->data($r, $items), $seller);
        $this->assertNull($blind->belowCost);

        $fine = $this->svc()->preview($this->data($r, [$this->row($piece, '1', '9')]), $this->boss);
        $this->assertSame([], $fine->belowCost);
    }

    // 9
    public function test_cost_at_sale_is_the_average_cost_at_save_time_and_never_reaches_users_without_cost_permission(): void
    {
        [$p, $piece, $carton] = $this->product('P1', '5.5000');
        $this->lot($p, '100');
        $r = $this->retailer();
        $seller = $this->userWith(['invoice.create', 'invoice.view']);

        $inv = $this->make($r, [$this->row($carton, '1')]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '9']); // a later cost change must not touch the sale
        $this->assertSame('5.5000', (string) InvoiceItem::where('invoice_id', $inv->id)->sole()->cost_at_sale);

        $asBoss = $this->svc()->find($inv->id, $this->boss);
        $this->assertSame('5.5000', (string) $asBoss->items[0]->cost_at_sale);
        $this->assertSame('5.5000', (string) $this->svc()->findByNo('INV-000001', $this->boss)->items[0]->cost_at_sale);

        $blind = $this->svc()->find($inv->id, $seller);
        $item = $blind->items[0];
        $this->assertArrayNotHasKey('cost_at_sale', $item->getAttributes());
        $this->assertNull($item->cost_at_sale);
        $this->assertArrayNotHasKey('avg_cost', $item->unit->product->getAttributes());
        $this->assertArrayNotHasKey('unit_cost', $item->lot->getAttributes());
        $json = $blind->toJson();
        $this->assertStringNotContainsString('cost_at_sale', $json);
        $this->assertStringNotContainsString('avg_cost', $json);
        $this->assertStringNotContainsString('unit_cost', $json);
        $this->assertStringNotContainsString('5.5000', $json);
        // serialization hides it even for a cost user (the UI reads the attribute on purpose)
        $this->assertStringNotContainsString('cost_at_sale', $asBoss->toJson());

        // what create() hands back to a clerk carries no cost either
        $made = $this->make($r, [$this->row($piece, '1')], by: $seller);
        $this->assertArrayNotHasKey('cost_at_sale', $made->items[0]->getAttributes());
        $this->assertStringNotContainsString('cost_at_sale', $made->toJson());
        $this->assertSame('9.0000', (string) InvoiceItem::where('invoice_id', $made->id)->sole()->cost_at_sale);
    }

    // 10
    public function test_paid_amount_calls_the_recorder_once_and_more_than_total_is_rejected(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '100');
        $r = $this->retailer();

        $inv = $this->make($r, [$this->row($piece, '5')], ['paidAmount' => '40']);
        $this->assertCount(1, $this->pay->calls);
        $this->assertSame($inv->id, $this->pay->calls[0]['invoice']);
        $this->assertSame('40.00', $this->pay->calls[0]['amount']);
        $this->assertSame(Account::where('type', 'cash')->where('is_default', true)->value('id'), $this->pay->calls[0]['account']);
        $this->assertSame($this->boss->id, $this->pay->calls[0]['by']);

        $this->make($r, [$this->row($piece, '1')]); // paid 0 never calls it
        $this->assertCount(1, $this->pay->calls);

        $this->assertArrayHasKey('paid_amount', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['paidAmount' => '8.01'])));
        $this->assertArrayHasKey('paid_amount', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['paidAmount' => '-1'])));
        $this->assertArrayHasKey('paid_amount', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['paidAmount' => 'abc'])));
        $this->assertArrayHasKey('account_id', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['paidAmount' => '1', 'accountId' => 999999])));
        $this->assertSame(2, Invoice::count());
        $this->assertCount(1, $this->pay->calls);
    }

    public function test_without_a_payment_module_paid_now_is_refused_so_no_money_data_is_half_written(): void
    {
        $this->app->forgetInstance(PaymentRecorder::class);
        $this->app->bind(PaymentRecorder::class, \App\Domain\Invoices\NoPaymentRecorder::class);
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();

        $this->assertFalse(app(PaymentRecorder::class)->isAvailable());
        $this->assertArrayHasKey('paid_amount', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['paidAmount' => '5'])));
        $this->assertSame(0, Invoice::count());
        $this->assertSame('INV-000001', $this->make($r, [$this->row($piece, '1')])->invoice_no); // paid 0 still works
    }

    // 11
    public function test_void_restocks_original_lots_reverses_payment_restores_due_keeps_number_and_audits(): void
    {
        [$p, , $carton] = $this->product();
        $a = $this->lot($p, '3', '2027-01-01');
        $b = $this->lot($p, '20', '2027-06-01');
        $r = $this->retailer('100000', '10');
        $inv = $this->make($r, [$this->row($carton, '1')], ['paidAmount' => '30']);
        $this->assertSame('80.00', $this->due($r)); // 10 + 100 - 30
        $this->assertSame('11.000', $this->qty($b));

        $this->svc()->void($inv, '  customer cancelled ', $this->boss);

        $this->assertSame('3.000', $this->qty($a), 'back into the original lot');
        $this->assertSame('20.000', $this->qty($b));
        $this->assertSame(2, StockMovement::where('type', 'sale_void')->count());
        $this->assertSame(['3.000', '9.000'], StockMovement::where('type', 'sale_void')->orderBy('id')->pluck('quantity')->map(fn ($q) => (string) $q)->all());
        $this->assertSame(1, $this->pay->reverseCalls);
        $this->assertSame('customer cancelled', $this->pay->lastReason);
        $this->assertSame('10.00', $this->due($r), 'due restored to the opening due');
        $fresh = Invoice::find($inv->id);
        $this->assertSame('void', $fresh->status);
        $this->assertSame('customer cancelled', $fresh->void_reason);
        $this->assertSame($this->boss->id, $fresh->voided_by);
        $this->assertNotNull($fresh->voided_at);
        $this->assertSame('void', $inv->status);
        $log = AuditLog::where('action', AuditAction::INVOICE_VOIDED)->sole();
        $this->assertSame('invoice', $log->entity_type);
        $this->assertSame($inv->id, $log->entity_id);
        $this->assertSame('customer cancelled', $log->reason);

        $this->assertSame('INV-000002', $this->make($r, [$this->row($carton, '1')])->invoice_no, 'the voided number stays used');
        $this->assertSame(1, $this->pay->reverseCalls);
    }

    // 11
    public function test_void_is_refused_when_already_void_has_credit_note_or_has_no_reason_or_permission(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();
        $inv = $this->make($r, [$this->row($piece, '2')]);

        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->svc()->void($inv, '   ', $this->boss)));
        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->svc()->void($inv, str_repeat('x', 256), $this->boss)));
        $clerk = $this->userWith(['invoice.view', 'invoice.create']);
        $this->raises(fn () => $this->svc()->void($inv, 'x', $clerk), AuthorizationException::class);
        $this->assertSame('active', Invoice::find($inv->id)->status);

        $this->app->bind(InvoiceReturnCheck::class, fn () => new class implements InvoiceReturnCheck
        {
            public function hasActiveCreditNote(Invoice $i): bool
            {
                return true;
            }
        });
        $this->assertSame('invoices.errors.has_credit_note', $this->ruleKey(fn () => $this->svc()->void($inv, 'x', $this->boss))->getMessage());
        $this->assertSame('active', Invoice::find($inv->id)->status);
        $this->assertSame('8.000', $this->qty($lot));
        $this->app->bind(InvoiceReturnCheck::class, \App\Domain\Invoices\NoInvoiceReturnCheck::class);

        $this->svc()->void($inv, 'first', $this->boss);
        $this->assertSame('invoices.errors.already_void', $this->ruleKey(fn () => $this->svc()->void($inv, 'again', $this->boss))->getMessage());
        $this->assertSame('10.000', $this->qty($lot));
        $this->assertSame(1, AuditLog::where('action', AuditAction::INVOICE_VOIDED)->count());
    }

    // 11b
    public function test_void_is_refused_while_a_delivery_is_open_and_for_good_once_delivered(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();
        $inv = $this->make($r, [$this->row($piece, '2')]);

        foreach (['cancel_first' => 'invoices.errors.cancel_delivery_first', 'delivered' => 'invoices.errors.delivered_use_credit_note'] as $blocker => $key) {
            $this->app->bind(InvoiceDeliveryCheck::class, fn () => new class($blocker) implements InvoiceDeliveryCheck
            {
                public function __construct(private string $b) {}

                public function blocker(Invoice $i): ?string
                {
                    return $this->b;
                }
            });
            $this->assertSame($key, $this->ruleKey(fn () => $this->svc()->void($inv, 'x', $this->boss))->getMessage());
            $this->assertSame('active', Invoice::find($inv->id)->status);
            $this->assertSame('8.000', $this->qty($lot));
        }
        $this->app->bind(InvoiceDeliveryCheck::class, \App\Domain\Invoices\NoInvoiceDeliveryCheck::class);
        $this->svc()->void($inv, 'now fine', $this->boss);
        $this->assertSame('10.000', $this->qty($lot));
    }

    // 12
    public function test_invoices_cannot_be_edited_or_deleted_no_method_route_or_action_exists(): void
    {
        foreach (['update', 'edit', 'delete', 'destroy', 'remove', 'save', 'forceDelete'] as $m) {
            $this->assertFalse(method_exists(InvoiceService::class, $m), "InvoiceService::$m must not exist");
        }
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(invoices|orders)(/|$)#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
                $this->assertDoesNotMatchRegularExpression('/edit|destroy|delete|update/', $route->uri().' '.$route->getName());
            }
        }
        $this->assertTrue(Route::has('invoices.index') && Route::has('orders.create') && Route::has('invoices.show'));
        $files = glob(app_path('Livewire/Invoices/*.php'));
        $this->assertNotEmpty($files);
        foreach ($files as $f) {
            $this->assertDoesNotMatchRegularExpression('/function\s+(edit|update|delete|destroy)(\(|[A-Z_])/', file_get_contents($f), basename($f));
        }

        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $inv = $this->make($this->retailer(), [$this->row($piece, '1')]);
        $item = InvoiceItem::first();
        $this->raises(fn () => $item->update(['quantity' => 9]), LogicException::class);
        $this->raises(fn () => $item->delete(), LogicException::class);
        $this->raises(fn () => InvoiceItem::query()->update(['quantity' => 9]), LogicException::class);
        $this->assertSame(1, InvoiceItem::where('invoice_id', $inv->id)->count());
    }

    // 13
    public function test_a_failure_in_stock_rolls_back_the_whole_invoice_including_the_number(): void
    {
        [$p, $piece] = $this->product('P1');
        [$q, $qpiece] = $this->product('P2');
        $a = $this->lot($p, '10');
        $b = $this->lot($q, '10');
        $r = $this->retailer();
        $movements = StockMovement::count();
        $this->app->instance(StockWriter::class, new InvoiceFailingStock(2)); // the first row already moved stock

        try {
            $this->make($r, [$this->row($piece, '3'), $this->row($qpiece, '4')]);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertSame('stock down', $e->getMessage());
        }
        $this->assertNothingLeft($movements, [$a, $b], '10.000');
    }

    // 13
    public function test_a_failure_in_payment_rolls_back_the_whole_invoice_including_the_number(): void
    {
        [$p, $piece] = $this->product();
        $a = $this->lot($p, '10');
        $r = $this->retailer();
        $movements = StockMovement::count();
        $this->pay->failPay = true;

        try {
            $this->make($r, [$this->row($piece, '3')], ['paidAmount' => '10']);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertSame('payment down', $e->getMessage());
        }
        $this->assertNothingLeft($movements, [$a], '10.000');
        $this->assertSame([], $this->pay->calls);
    }

    // 13
    public function test_a_failure_in_audit_rolls_back_the_whole_invoice_including_the_number(): void
    {
        [$p, $piece] = $this->product();
        $a = $this->lot($p, '10');
        $r = $this->retailer();
        $movements = StockMovement::count();
        $this->app->instance(AuditService::class, new InvoiceFailingAudit(AuditAction::INVOICE_PRICE_CHANGED));

        try {
            $this->make($r, [$this->row($piece, '3', '7')]);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertSame('audit down', $e->getMessage());
        }
        $this->assertNothingLeft($movements, [$a], '10.000');
        $this->assertSame(0, AuditLog::where('action', AuditAction::INVOICE_PRICE_CHANGED)->count());
    }

    private function assertNothingLeft(int $movements, array $lots, string $qty): void
    {
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceItem::count());
        $this->assertSame($movements, StockMovement::count());
        foreach ($lots as $l) {
            $this->assertSame($qty, $this->qty($l));
        }
        $this->assertSame(0, $this->counter(), 'the rolled-back number is not consumed');
        $this->app->forgetInstance(StockWriter::class);
        $this->app->forgetInstance(AuditService::class);
        $this->app->forgetInstance(InvoiceService::class);
        $this->app->bind(StockWriter::class);
        $this->app->bind(AuditService::class);
        $p = Product::first();
        $this->assertSame('INV-000001', $this->make($this->retailer(), [$this->row($p->units()->where('is_base', true)->first(), '1')])->invoice_no);
    }

    // 13 (void side)
    public function test_a_failure_while_voiding_rolls_everything_back(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();
        $inv = $this->make($r, [$this->row($piece, '4')], ['paidAmount' => '10']);

        $this->pay->failReverse = true; // after the stock was already restored in the same transaction
        try {
            $this->svc()->void($inv, 'x', $this->boss);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException) {
        }
        $this->assertSame('active', Invoice::find($inv->id)->status);
        $this->assertSame('6.000', $this->qty($lot));
        $this->assertSame(0, StockMovement::where('type', 'sale_void')->count());

        $this->pay->failReverse = false;
        $this->app->instance(AuditService::class, new InvoiceFailingAudit(AuditAction::INVOICE_VOIDED));
        $this->app->forgetInstance(InvoiceService::class);
        try {
            $this->svc()->void($inv, 'x', $this->boss);
            $this->fail('RuntimeException expected');
        } catch (RuntimeException) {
        }
        $this->assertSame('active', Invoice::find($inv->id)->status);
        $this->assertSame('6.000', $this->qty($lot));
    }

    // 14
    public function test_double_submit_with_the_same_token_creates_one_invoice(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();
        $d = $this->data($r, [$this->row($piece, '3')], ['token' => 'form-abc', 'paidAmount' => '5']);

        $first = $this->svc()->create($d, $this->boss);
        $second = $this->svc()->create($d, $this->boss);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, InvoiceItem::count());
        $this->assertSame('7.000', $this->qty($lot));
        $this->assertSame(1, $this->counter());
        $this->assertCount(1, $this->pay->calls);
        $third = $this->svc()->create($this->data($r, [$this->row($piece, '1')], ['token' => 'form-def']), $this->boss);
        $this->assertNotSame($first->id, $third->id);
        $this->assertSame('INV-000002', $third->invoice_no);
    }

    // 15
    public function test_inactive_retailers_and_products_are_neither_offered_nor_accepted(): void
    {
        [$p, $piece] = $this->product('LIVE');
        [$dead, $deadPiece] = $this->product('DEAD', '5', false);
        [$gone, $gonePiece] = $this->product('GONE');
        $gone->delete(); // soft delete
        $this->lot($p, '10');
        $this->lot($dead, '10');
        $off = $this->retailer('1000', '0', false);
        $on = $this->retailer();

        $this->assertArrayHasKey('retailer_id', $this->errors(fn () => $this->make($off, [$this->row($piece, '1')])));
        $this->assertArrayHasKey('retailer_id', $this->errors(fn () => $this->svc()->create(new InvoiceData(999999, '2026-12-15', [$this->row($piece, '1')]), $this->boss)));
        $this->assertArrayHasKey('items.0.product_unit_id', $this->errors(fn () => $this->make($on, [$this->row($deadPiece, '1')])));
        $this->assertArrayHasKey('items.0.product_unit_id', $this->errors(fn () => $this->make($on, [$this->row($gonePiece, '1')])));
        $this->assertArrayHasKey('items.1.product_unit_id', $this->errors(fn () => $this->make($on, [$this->row($piece, '1'), ['product_unit_id' => 999999, 'quantity' => '1', 'unit_price' => '1']])));
        $this->assertArrayHasKey('items', $this->errors(fn () => $this->make($on, [])));
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->counter());

        $this->assertCount(0, app(ProductLookup::class)->search('DEAD'));
        $this->assertCount(1, app(ProductLookup::class)->search('LIVE'));
        $ids = app(RetailerService::class)->picker('Shop')->pluck('id');
        $this->assertTrue($ids->contains($on->id));
        $this->assertFalse($ids->contains($off->id));
    }

    // input rules
    public function test_row_and_date_validation_names_the_field(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $r = $this->retailer();
        foreach ([['0', '8', 'items.0.quantity'], ['-1', '8', 'items.0.quantity'], ['1.0001', '8', 'items.0.quantity'], ['x', '8', 'items.0.quantity'],
            ['1', '-1', 'items.0.unit_price'], ['1', '8.001', 'items.0.unit_price'], ['1', '', 'items.0.unit_price']] as [$q, $price, $field]) {
            $this->assertArrayHasKey($field, $this->errors(fn () => $this->make($r, [['product_unit_id' => $piece->id, 'quantity' => $q, 'unit_price' => $price]])), "$q / $price");
        }
        $this->assertArrayHasKey('date', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['date' => '2026-02-30'])));
        $this->assertArrayHasKey('date', $this->errors(fn () => $this->make($r, [$this->row($piece, '1')], ['date' => 'tomorrow'])));
        $free = $this->make($r, [$this->row($piece, '1', '0')]); // a free item is allowed (price >= 0)
        $this->assertSame('0.00', (string) $free->total);
    }

    // preview
    public function test_preview_calculates_without_writing_and_never_consumes_a_number(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '5');
        $r = $this->retailer('100', '20');
        $before = [Invoice::count(), InvoiceItem::count(), StockMovement::count(), DB::table('number_counters')->count()];

        $pre = $this->svc()->preview($this->data($r, [$this->row($piece, '10', '8', '10'), $this->row($piece, '1', '9')], ['discountType' => 'amount', 'discountValue' => '5', 'paidAmount' => '10']), $this->boss);

        $this->assertSame('89.00', $pre->subtotal);
        $this->assertSame('15.00', $pre->discountTotal);
        $this->assertSame('0.00', $pre->vatTotal);
        $this->assertSame('74.00', $pre->total);
        $this->assertSame('10.00', $pre->paid);
        $this->assertSame('20.00', $pre->dueBefore);
        $this->assertSame('100.00', $pre->creditLimit);
        $this->assertSame('84.00', $pre->dueAfter); // 20 + 74 - 10
        $this->assertFalse($pre->overLimit);
        $this->assertSame('70.00', $pre->rows[0]['line_total']);
        $this->assertSame('10.000', $pre->rows[0]['base_qty']);
        $this->assertTrue($pre->rows[0]['short']);
        $this->assertSame('5.000', $pre->rows[0]['available']);
        $this->assertFalse($pre->rows[0]['price_changed']);
        $this->assertTrue($pre->rows[1]['price_changed']);
        $this->assertSame([['name' => 'P1', 'available' => '5.000']], $pre->shortProducts);
        $this->assertSame($before, [Invoice::count(), InvoiceItem::count(), StockMovement::count(), DB::table('number_counters')->count()]);

        // a half-typed screen still previews; a forged price does not
        $half = $this->svc()->preview($this->data($r, [['product_unit_id' => $piece->id, 'quantity' => '', 'unit_price' => '8']]), $this->boss);
        $this->assertSame('0.00', $half->total);
        $clerk = $this->userWith(['invoice.create']);
        $this->assertArrayHasKey('items.0.unit_price', $this->errors(fn () => $this->svc()->preview($this->data($r, [$this->row($piece, '1', '1')]), $clerk)));
        $this->raises(fn () => $this->svc()->preview($this->data($r, [$this->row($piece, '1')]), $this->userWith(['invoice.view'])), AuthorizationException::class);
    }

    // search, find, ledger, usage
    public function test_search_find_balance_source_ledger_and_product_usage(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '100');
        $r = $this->retailer('10', '0');
        $r2 = $this->retailer();
        $a = $this->make($r, [$this->row($piece, '5')], ['confirmedOverLimit' => true]);
        $b = $this->make($r2, [$this->row($piece, '1')], ['date' => '2026-11-01']);
        $c = $this->make($r2, [$this->row($piece, '2')]);
        $this->svc()->void($c, 'oops', $this->boss);

        $s = fn (array $f) => $this->svc()->search($f)->pluck('invoice_no')->all();
        $this->assertSame([$c->invoice_no, $a->invoice_no, $b->invoice_no], $s([]));
        $this->assertSame(['INV-000002'], $s(['q' => '000002']));
        $this->assertSame([$a->invoice_no], $s(['over_limit' => true]));
        $this->assertSame([$c->invoice_no], $s(['status' => 'void']));
        $this->assertEqualsCanonicalizing([$a->invoice_no, $b->invoice_no], $s(['status' => 'active']));
        $this->assertSame([$b->invoice_no], $s(['retailer_id' => $r2->id, 'to' => '2026-11-30']));
        $this->assertEqualsCanonicalizing([$a->invoice_no, $c->invoice_no], $s(['from' => '2026-12-01']));
        $this->assertSame($r2->shop_name, $this->svc()->search([])->first()->retailer->shop_name);

        $this->assertSame($a->id, $this->svc()->find($a->id, $this->boss)->id);
        $this->assertSame($a->id, $this->svc()->findByNo($a->invoice_no, $this->boss)->id);
        $this->raises(fn () => $this->svc()->find($a->id, $this->userWith(['invoice.create'])), AuthorizationException::class);

        // void invoices leave the balance, but stay in the ledger flagged
        $bal = app(RetailerBalance::class)->for([$r2->id])[$r2->id];
        $this->assertSame('8.00', $bal['invoiced']);
        $ledger = app(RetailerBalance::class)->ledger($r2, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'), true);
        $this->assertCount(2, $ledger['rows']);
        $this->assertSame('Invoice INV-000002', $ledger['rows'][0]['entry']->description);
        $this->assertSame('invoice', $ledger['rows'][0]['entry']->sourceType);
        $this->assertFalse($ledger['rows'][0]['entry']->isVoid);
        $this->assertTrue($ledger['rows'][1]['entry']->isVoid);
        $this->assertSame('8.00', $ledger['closing']);
        $this->assertCount(1, app(RetailerBalance::class)->ledger($r2, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'))['rows']);

        $registry = app(BalanceSourceRegistry::class);
        $src = collect($registry->all())->first(fn ($x) => $x instanceof \App\Domain\Invoices\InvoiceSource);
        $this->assertTrue($src->hasActivity($r->id));
        $this->assertFalse($src->hasActivity($this->retailer()->id));

        $this->assertTrue(app(ProductUsage::class)->hasTransactions($p));
        $this->assertTrue(app(ProductUsage::class)->unitUsed($piece));
        $this->assertFalse(app(ProductUsage::class)->unitUsed($p->units()->where('is_base', false)->first()));
        $this->assertSame('invoice', \Illuminate\Database\Eloquent\Relations\Relation::getMorphAlias(Invoice::class));
        $this->assertSame('invoice_item', \Illuminate\Database\Eloquent\Relations\Relation::getMorphAlias(InvoiceItem::class));
    }


    // stock writer additions
    public function test_stock_writer_additions_behave_and_keep_the_old_defaults(): void
    {
        [$p] = $this->product();
        $w = app(StockWriter::class);
        $expired = $this->lot($p, '4', '2026-12-14');
        $fresh = $this->lot($p, '6', '2026-12-31');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('6.000', $w->availableForSale($p), 'read-only, works outside a transaction');

        try {
            $w->restore($fresh, '1', 'sale_void', null);
            $this->fail('LogicException expected');
        } catch (LogicException $e) {
            $this->assertStringContainsString('transaction', $e->getMessage());
        }
        DB::transaction(function () use ($w, $fresh) {
            $w->restore($fresh, '2.5', 'sale_void', null, 'back');
            $this->raises(fn () => $w->restore($fresh, '0', 'sale_void', null), \InvalidArgumentException::class);
        });
        $this->assertSame('8.500', $this->qty($fresh));
        $m = StockMovement::where('type', 'sale_void')->sole();
        $this->assertSame('2.500', (string) $m->quantity);
        $this->assertSame($fresh->id, $m->stock_lot_id);
        $this->assertSame('8.500', $w->availableForSale($p));

        $touched = DB::transaction(fn () => $w->issue($p, '8.5', 'sale', null, null, false, null, true));
        $this->assertCount(1, $touched);
        $this->assertSame('4.000', $this->qty($expired));
        $this->raises(fn () => DB::transaction(fn () => $w->issue($p, '5', 'sale', null, null, false, null, true)), \App\Domain\Stock\InsufficientStock::class);
        $this->assertSame('4.000', $this->qty($expired));
    }

    // 16 (backend side: the routes are gated; the screens belong to the UI spec)
    public function test_routes_are_gated_by_the_invoice_permissions(): void
    {
        $none = $this->userWith(['stock.view']);
        $this->actingAs($none);
        foreach (['/invoices', '/orders/create', '/invoices/1'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $viewer = $this->userWith(['invoice.view']);
        $this->actingAs($viewer)->get('/orders/create')->assertForbidden();
        $creator = $this->userWith(['invoice.create']);
        $this->actingAs($creator)->get('/invoices')->assertForbidden();
        auth()->logout();
        $this->get('/invoices')->assertRedirect();
    }
}
