<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\CashEntry;
use App\Domain\Products\ProductUsage;
use App\Domain\Purchases\AverageCost;
use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseProductUsage;
use App\Domain\Purchases\PurchaseReturnCheck;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Purchases\PurchaseSource;
use App\Domain\Purchases\StockMovementWriter;
use App\Domain\Purchases\SupplierPaymentAccountSource;
use App\Domain\Purchases\SupplierPaymentService;
use App\Domain\Purchases\SupplierPaymentSource;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/** In-memory stand-in for the stock module (spec 011). */
class FakeStockWriter implements StockMovementWriter
{
    /** @var array<int, string> product id => base qty */
    public array $stock = [];

    public ?int $failOnProduct = null;

    public function increase(\App\Models\ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void
    {
        if ($this->failOnProduct === $unit->product_id) {
            throw new RuntimeException('stock down');
        }
        $this->stock[$unit->product_id] = bcadd($this->stock[$unit->product_id] ?? '0', $baseQty, 3);
    }

    public function decrease(\App\Models\ProductUnit $unit, string $baseQty, Model $source): void
    {
        $this->stock[$unit->product_id] = bcsub($this->stock[$unit->product_id] ?? '0', $baseQty, 3);
    }

    public function currentStock(Product $product): string
    {
        return $this->stock[$product->id] ?? '0';
    }
}

class PurchaseFailingAudit extends AuditService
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

class ThrowingPayments extends SupplierPaymentService
{
    public function store(int $supplierId, string $amount, int $accountId, string $date, ?int $purchaseId, ?string $note, User $by): SupplierPayment
    {
        throw new RuntimeException('payment down');
    }
}

class PurchasesTest extends TestCase
{
    use RefreshDatabase;

    private FakeStockWriter $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->fake = new FakeStockWriter;
        $this->app->instance(StockMovementWriter::class, $this->fake);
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

    private function boss(): User
    {
        return $this->userWith(['purchase.view', 'purchase.create', 'purchase.void', 'supplier_payment.view', 'supplier_payment.create', 'supplier_payment.reverse', 'account.view']);
    }

    private function purchases(): PurchaseService
    {
        return app(PurchaseService::class);
    }

    private function payments(): SupplierPaymentService
    {
        return app(SupplierPaymentService::class);
    }

    private function supplier(string $opening = '0', bool $active = true, string $name = 'Acme'): Supplier
    {
        return Supplier::create(['code' => 'S-'.uniqid(), 'name' => $name, 'opening_due' => $opening, 'is_active' => $active]);
    }

    /** @return array{0: Product, 1: ProductUnit, 2: ProductUnit} product, base unit (x1), carton (x12) */
    private function product(string $sku = 'P1', bool $expiry = false): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => $sku, 'category_id' => $cat->id, 'track_expiry' => $expiry]);
        $base = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        $carton = $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 120, 'wholesale_price' => 100]);

        return [$p, $base, $carton];
    }

    private function item(ProductUnit $u, string $qty, string $cost, ?string $expiry = null): array
    {
        return ['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_date' => $expiry];
    }

    private function buy(Supplier $s, array $items, array $over = [], ?User $by = null): Purchase
    {
        $d = new PurchaseData(...array_merge(['supplierId' => $s->id, 'date' => '2026-03-01', 'supplierInvoiceNo' => null, 'note' => null, 'items' => $items], $over));

        return $this->purchases()->record($d, $by ?? $this->boss());
    }

    private function avg(Product $p): string
    {
        return bcadd((string) DB::table('products')->where('id', $p->id)->value('avg_cost'), '0', 4);
    }

    private function setAvg(Product $p, string $v): void
    {
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => $v]);
    }

    private function due(Supplier $s): string
    {
        return app(SupplierBalance::class)->for([$s->id])[$s->id]['due'];
    }

    private function cash(): Account
    {
        return Account::where('type', 'cash')->firstOrFail();
    }

    private function cashBal(): string
    {
        return app(AccountBalance::class)->for([$this->cash()->id])[$this->cash()->id]['balance'];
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

    // 1
    public function test_record_creates_header_items_increases_stock_and_raises_supplier_due(): void
    {
        [$p, $base, $carton] = $this->product();
        $s = $this->supplier('50');
        $pur = $this->buy($s, [$this->item($carton, '2', '120'), $this->item($base, '3', '10.5')]);

        $this->assertSame('PUR-000001', $pur->purchase_no);
        $this->assertSame('active', $pur->status);
        $this->assertSame('271.50', (string) $pur->total); // 240 + 31.50
        $this->assertSame('0.00', (string) $pur->vat_total);
        $this->assertSame(2, PurchaseItem::where('purchase_id', $pur->id)->count());
        $this->assertSame('27.000', $this->fake->stock[$p->id]); // 2 x 12 + 3
        $it = PurchaseItem::where('product_unit_id', $carton->id)->first();
        $this->assertSame('24.000', (string) $it->base_qty);
        $this->assertSame('10.0000', (string) $it->base_unit_cost);
        $this->assertSame('321.50', $this->due($s)); // opening 50 + purchase
    }

    // 2
    public function test_average_cost_cases(): void
    {
        $this->assertSame('110.0000', AverageCost::next('10', '100', '10', '120'));
        $this->assertSame('120.0000', AverageCost::next('0', '100', '10', '120'));
        $this->assertSame('120.0000', AverageCost::next('-5', '100', '10', '120'));
        $this->assertSame('3.3333', AverageCost::next('1', '2', '1', '4.6666'));

        [$p, $base, $carton] = $this->product();
        $s = $this->supplier();
        $this->fake->stock[$p->id] = '10';
        $this->setAvg($p, '100');
        $this->buy($s, [$this->item($base, '10', '120')]);
        $this->assertSame('110.0000', $this->avg($p));

        [$q, , $qCarton] = $this->product('P2');
        $this->buy($s, [$this->item($qCarton, '1', '120')]); // stock 0: 120 per carton = 10 per base
        $this->assertSame('10.0000', $this->avg($q));
    }

    // 3
    public function test_cost_change_is_audited_with_old_and_new_and_unchanged_cost_is_not(): void
    {
        [$p, $base] = $this->product();
        $s = $this->supplier();
        $this->fake->stock[$p->id] = '10';
        $this->setAvg($p, '100');
        $this->buy($s, [$this->item($base, '10', '120')]);

        $log = AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->where('entity_id', $p->id)->sole();
        $this->assertSame('product', $log->entity_type);
        $this->assertEquals(['avg_cost' => '100.0000'], $log->old_values);
        $this->assertEquals(['avg_cost' => '110.0000'], $log->new_values);

        $this->buy($s, [$this->item($base, '20', '110')]); // 20 @110 on stock 20 @110 -> unchanged
        $this->assertSame(1, AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->count());
    }

    // 4
    public function test_paid_amount_creates_one_linked_payment_and_overpaying_is_rejected(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier();
        $pur = $this->buy($s, [$this->item($base, '10', '10')], ['paidAmount' => '40']);

        $pay = SupplierPayment::sole();
        $this->assertSame($pur->id, $pay->purchase_id);
        $this->assertSame($this->cash()->id, $pay->account_id); // default Cash
        $this->assertSame('40.00', (string) $pay->amount);
        $this->assertSame('SPAY-000001', $pay->payment_no);
        $this->assertSame('60.00', $this->due($s));
        $this->assertSame('-40.00', $this->cashBal());

        $e = $this->errors(fn () => $this->buy($s, [$this->item($base, '1', '10')], ['paidAmount' => '10.01']));
        $this->assertArrayHasKey('paid_amount', $e);
        $this->assertSame(1, Purchase::count());

        $bank = Account::create(['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => true]);
        $this->buy($s, [$this->item($base, '1', '10')], ['paidAmount' => '10', 'accountId' => $bank->id]);
        $this->assertSame(1, SupplierPayment::where('account_id', $bank->id)->count());
        $this->buy($s, [$this->item($base, '1', '10')]); // nothing paid: no payment row
        $this->assertSame(2, SupplierPayment::count());
    }

    // 5
    public function test_expiry_required_only_when_product_tracks_expiry(): void
    {
        [, $tracked] = $this->product('T1', true);
        [, $plain] = $this->product('N1');
        $s = $this->supplier();

        $e = $this->errors(fn () => $this->buy($s, [$this->item($tracked, '1', '5')]));
        $this->assertArrayHasKey('items.0.expiry_date', $e);

        $this->buy($s, [$this->item($tracked, '1', '5', '2027-01-31'), $this->item($plain, '1', '5', '2027-01-31')]);
        $this->assertSame('2027-01-31', PurchaseItem::where('product_unit_id', $tracked->id)->first()->expiry_date->toDateString());
        $this->assertNull(PurchaseItem::where('product_unit_id', $plain->id)->first()->expiry_date);
    }

    // 6
    public function test_no_edit_or_delete_and_void_needs_permission_and_reason_then_reverses_everything(): void
    {
        foreach (['update', 'edit', 'delete', 'destroy'] as $m) {
            $this->assertFalse(method_exists(PurchaseService::class, $m));
            $this->assertFalse(method_exists(SupplierPaymentService::class, $m));
        }
        foreach (Route::getRoutes() as $r) {
            if (str_starts_with($r->uri(), 'purchases') || str_starts_with($r->uri(), 'supplier-payments')) {
                $this->assertSame(['GET', 'HEAD'], $r->methods());
            }
        }

        [$p, $base] = $this->product();
        $s = $this->supplier();
        $first = $this->buy($s, [$this->item($base, '10', '100')]);
        $second = $this->buy($s, [$this->item($base, '10', '120')], ['paidAmount' => '500', 'date' => '2026-03-05']);
        $this->assertSame('110.0000', $this->avg($p));

        $viewer = $this->userWith(['purchase.view', 'purchase.create']);
        try {
            $this->purchases()->void($second, 'x', $viewer);
            $this->fail('403 expected');
        } catch (AuthorizationException) {
        }
        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->purchases()->void($second, '  ', $this->boss())));
        $this->assertSame('active', $second->fresh()->status);

        $by = $this->boss();
        $this->purchases()->void($second, 'wrong supplier', $by);

        $second->refresh();
        $this->assertSame('void', $second->status);
        $this->assertSame('wrong supplier', $second->void_reason);
        $this->assertSame($by->id, $second->voided_by);
        $this->assertNotNull($second->voided_at);
        $this->assertSame('10.000', $this->fake->stock[$p->id]);
        $this->assertSame('100.0000', $this->avg($p)); // recomputed from the remaining purchase
        $this->assertSame('reversed', SupplierPayment::sole()->status);
        $this->assertSame('0.00', $this->cashBal());
        $this->assertSame('1000.00', $this->due($s));
        $voided = AuditLog::where('action', AuditAction::PURCHASE_VOIDED)->sole();
        $this->assertSame($second->id, $voided->entity_id);
        $this->assertSame('wrong supplier', $voided->reason);
        $this->assertSame(1, AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->where('old_values->avg_cost', '110.0000')->where('new_values->avg_cost', '100.0000')->count());

        $this->expectException(PurchaseRuleException::class);
        $this->expectExceptionMessage('purchases.errors.already_void');
        $this->purchases()->void($second, 'again', $by);
    }

    // 7
    public function test_void_is_refused_with_product_names_when_stock_would_go_negative(): void
    {
        [$p, $base] = $this->product('SHORTY');
        $s = $this->supplier();
        $pur = $this->buy($s, [$this->item($base, '10', '100')], ['paidAmount' => '100']);
        $this->fake->stock[$p->id] = '4'; // 6 already sold

        try {
            $this->purchases()->void($pur, 'oops', $this->boss());
            $this->fail('refusal expected');
        } catch (PurchaseRuleException $e) {
            $this->assertSame('purchases.errors.stock_short', $e->getMessage());
            $this->assertStringContainsString('SHORTY', $e->params['products']);
        }
        $this->assertSame('active', $pur->fresh()->status);
        $this->assertSame('4', $this->fake->stock[$p->id]);
        $this->assertSame('active', SupplierPayment::sole()->status);
    }

    // 7b
    public function test_void_is_refused_when_an_active_supplier_return_exists(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier();
        $pur = $this->buy($s, [$this->item($base, '1', '10')]);
        $this->app->instance(PurchaseReturnCheck::class, new class implements PurchaseReturnCheck
        {
            public function hasActiveReturn(Purchase $p): bool
            {
                return true;
            }
        });

        try {
            $this->purchases()->void($pur, 'r', $this->boss());
            $this->fail('refusal expected');
        } catch (PurchaseRuleException $e) {
            $this->assertSame('purchases.errors.has_return', $e->getMessage());
        }
        $this->assertSame('active', $pur->fresh()->status);
    }

    // 8
    public function test_supplier_payment_lowers_due_and_account_reverse_restores_and_overpayment_warns(): void
    {
        $s = $this->supplier('50');
        $by = $this->boss();
        $this->assertNull($this->payments()->overpaymentWarning($s->id, '50'));
        $this->assertSame('purchases.warnings.overpayment', $this->payments()->overpaymentWarning($s->id, '50.01'));

        $pay = $this->payments()->create($s->id, '20', $this->cash()->id, '2026-03-02', null, 'part', $by);
        $this->assertSame('SPAY-000001', $pay->payment_no);
        $this->assertSame('30.00', $this->due($s));
        $this->assertSame('-20.00', $this->cashBal());

        $over = $this->payments()->create($s->id, '60', $this->cash()->id, '2026-03-03', null, null, $by); // allowed: becomes an advance
        $this->assertSame('-30.00', $this->due($s));

        $this->payments()->reverse($over, 'typo', $by);
        $this->payments()->reverse($pay, 'typo', $by);
        $this->assertSame('50.00', $this->due($s));
        $this->assertSame('0.00', $this->cashBal());
        $this->assertSame('reversed', $pay->status);
        $this->assertSame(2, AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->count());

        $this->assertArrayHasKey('reason', $this->errors(fn () => $this->payments()->reverse(SupplierPayment::first(), '', $by)));
        $this->expectException(PurchaseRuleException::class);
        $this->payments()->reverse($pay, 'again', $by);
    }

    public function test_payment_guards(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier();
        $other = $this->supplier('0', true, 'Other');
        $pur = $this->buy($s, [$this->item($base, '1', '10')]);
        $by = $this->boss();

        $this->assertArrayHasKey('purchase_id', $this->errors(fn () => $this->payments()->create($other->id, '5', $this->cash()->id, '2026-03-02', $pur->id, null, $by)));
        $this->assertArrayHasKey('amount', $this->errors(fn () => $this->payments()->create($s->id, '0', $this->cash()->id, '2026-03-02', null, null, $by)));
        $this->payments()->create($s->id, '5', $this->cash()->id, '2026-03-02', $pur->id, null, $by);

        $noPerm = $this->userWith(['supplier_payment.view']);
        $this->expectException(AuthorizationException::class);
        $this->payments()->create($s->id, '5', $this->cash()->id, '2026-03-02', null, null, $noPerm);
    }

    // 9
    public function test_inactive_supplier_product_and_account_are_rejected_server_side(): void
    {
        [$p, $base] = $this->product();
        $s = $this->supplier();
        $off = $this->supplier('0', false, 'Off');
        $bank = Account::create(['name' => 'Old', 'type' => 'bank', 'opening_balance' => 0, 'is_active' => false]);

        $this->assertArrayHasKey('supplier_id', $this->errors(fn () => $this->buy($off, [$this->item($base, '1', '1')])));
        $this->assertArrayHasKey('account_id', $this->errors(fn () => $this->buy($s, [$this->item($base, '1', '1')], ['paidAmount' => '1', 'accountId' => $bank->id])));
        $this->assertArrayHasKey('account_id', $this->errors(fn () => $this->payments()->create($s->id, '1', $bank->id, '2026-03-01', null, null, $this->boss())));
        $this->assertArrayHasKey('supplier_id', $this->errors(fn () => $this->payments()->create($off->id, '1', $this->cash()->id, '2026-03-01', null, null, $this->boss())));

        $p->update(['is_active' => false]);
        $this->assertArrayHasKey('items.0.product_unit_id', $this->errors(fn () => $this->buy($s, [$this->item($base, '1', '1')])));
        $this->assertSame(0, Purchase::count());
    }

    public function test_item_and_header_validation(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier();

        $this->assertArrayHasKey('items', $this->errors(fn () => $this->buy($s, [])));
        $this->assertArrayHasKey('items.0.quantity', $this->errors(fn () => $this->buy($s, [$this->item($base, '0', '1')])));
        $this->assertArrayHasKey('items.0.unit_cost', $this->errors(fn () => $this->buy($s, [$this->item($base, '1', '-1')])));
        $this->buy($s, [$this->item($base, '1', '0')]); // free goods are allowed
        $this->assertSame(1, Purchase::count());
    }

    // 10
    public function test_any_failure_rolls_back_the_whole_purchase(): void
    {
        [$p1, $u1] = $this->product('A');
        [$p2, $u2] = $this->product('B');
        $s = $this->supplier();
        $this->fake->stock[$p1->id] = '10';
        $this->setAvg($p1, '100');
        $items = [$this->item($u1, '10', '120'), $this->item($u2, '5', '10')];

        $assertClean = function () use ($p1) {
            $this->assertSame(0, Purchase::count());
            $this->assertSame(0, PurchaseItem::count());
            $this->assertSame(0, SupplierPayment::count());
            $this->assertSame(0, AuditLog::count());
            $this->assertSame('100.0000', $this->avg($p1));
            $this->assertSame(0, (int) DB::table('counters')->where('name', 'purchase')->value('value'));
        };

        // stock fails on the second item (first item already written)
        $this->fake->failOnProduct = $p2->id;
        try {
            $this->buy($s, $items, ['paidAmount' => '10']);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertSame('stock down', $e->getMessage());
        }
        $assertClean();
        $this->fake->failOnProduct = null;

        // audit of the cost change fails
        $this->app->instance(AuditService::class, new PurchaseFailingAudit(AuditAction::PRODUCT_COST_CHANGED));
        try {
            $this->buy($s, $items, ['paidAmount' => '10']);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertSame('audit down', $e->getMessage());
        }
        $assertClean();

        // the linked payment fails
        $this->app->forgetInstance(AuditService::class);
        $this->app->instance(SupplierPaymentService::class, new ThrowingPayments(app(AuditService::class), app(SupplierBalance::class)));
        try {
            $this->buy($s, $items, ['paidAmount' => '10']);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertSame('payment down', $e->getMessage());
        }
        $assertClean();
    }

    public function test_void_failure_rolls_back_the_void(): void
    {
        [$p, $base] = $this->product();
        $s = $this->supplier();
        $this->buy($s, [$this->item($base, '10', '100')]);
        $second = $this->buy($s, [$this->item($base, '10', '120')], ['paidAmount' => '50']);

        $this->app->instance(AuditService::class, new PurchaseFailingAudit(AuditAction::PURCHASE_VOIDED));
        try {
            $this->purchases()->void($second, 'r', $this->boss());
            $this->fail();
        } catch (RuntimeException) {
        }
        $this->assertSame('active', $second->fresh()->status);
        $this->assertSame('active', SupplierPayment::sole()->status);
        $this->assertSame('110.0000', $this->avg($p));
        $this->assertSame(0, AuditLog::where('action', AuditAction::PAYMENT_REVERSED)->count());
    }

    // 11
    public function test_same_token_creates_one_purchase_only(): void
    {
        [$p, $base] = $this->product();
        $s = $this->supplier();
        $a = $this->buy($s, [$this->item($base, '10', '10')], ['token' => 'tok-1', 'paidAmount' => '5']);
        $b = $this->buy($s, [$this->item($base, '10', '10')], ['token' => 'tok-1', 'paidAmount' => '5']);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Purchase::count());
        $this->assertSame(1, SupplierPayment::count());
        $this->assertSame('10.000', $this->fake->stock[$p->id]);
        $this->buy($s, [$this->item($base, '1', '10')], ['token' => 'tok-2']);
        $this->assertSame(2, Purchase::count());
    }

    public function test_record_needs_purchase_create(): void
    {
        [, $base] = $this->product();
        $this->expectException(AuthorizationException::class);
        $this->buy($this->supplier(), [$this->item($base, '1', '1')], [], $this->userWith(['purchase.view']));
    }

    // 13: balance sources and ledger
    // found in the browser: a line rejected for its expiry made "paid exceeds total" show as a second, false error
    public function test_a_rejected_line_does_not_cause_a_false_paid_exceeds_total_error(): void
    {
        [, $base] = $this->product('PX', true);
        $s = $this->supplier('0');
        try {
            $this->buy($s, [$this->item($base, '6', '50')], ['paidAmount' => '120']);
            $this->fail('expiry should be required');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame(['items.0.expiry_date'], array_keys($e->errors()));
        }
    }

    // the range's last day must be included (found in the browser: a purchase dated today was missing from the ledger)
    public function test_entries_include_the_last_day_of_the_range(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier('0');
        $this->buy($s, [$this->item($base, '1', '10')], ['paidAmount' => '5', 'date' => '2026-03-31']);
        $from = Carbon::create(2026, 3, 1);
        $to = Carbon::create(2026, 3, 31);

        $this->assertCount(1, iterator_to_array((new PurchaseSource)->entries($s->id, $from, $to), false));
        $this->assertCount(1, iterator_to_array((new SupplierPaymentSource)->entries($s->id, $from, $to), false));
        $this->assertCount(1, iterator_to_array((new SupplierPaymentAccountSource)->entries([Account::where('is_default', true)->value('id')], $from, $to), false));
    }

    public function test_supplier_ledger_entries_and_voided_rows(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier('0');
        $pur = $this->buy($s, [$this->item($base, '10', '10')], ['paidAmount' => '30', 'date' => '2026-03-01']);

        $from = Carbon::create(2026, 3, 1);
        $to = Carbon::create(2026, 3, 31);
        $p = iterator_to_array((new PurchaseSource)->entries($s->id, $from, $to), false);
        $this->assertCount(1, $p);
        $this->assertSame('Purchase PUR-000001', $p[0]->description);
        $this->assertSame('100.00', $p[0]->debit);
        $this->assertSame('0.00', $p[0]->credit);
        $this->assertSame(['purchase', $pur->id, false], [$p[0]->sourceType, $p[0]->sourceId, $p[0]->isVoid]);

        $c = iterator_to_array((new SupplierPaymentSource)->entries($s->id, $from, $to), false);
        $this->assertSame('Payment SPAY-000001', $c[0]->description);
        $this->assertSame(['0.00', '30.00', 'supplier_payment'], [$c[0]->debit, $c[0]->credit, $c[0]->sourceType]);
        $this->assertSame([], iterator_to_array((new PurchaseSource)->entries($s->id, Carbon::create(2026, 4, 1), Carbon::create(2026, 4, 30)), false));

        $this->assertSame(['debit' => '100.00', 'credit' => '0.00'], (new PurchaseSource)->totals([$s->id])[$s->id]);
        $this->assertSame(['debit' => '0.00', 'credit' => '30.00'], (new SupplierPaymentSource)->totals([$s->id])[$s->id]);
        $this->assertTrue((new PurchaseSource)->hasActivity($s->id));
        $this->assertTrue((new SupplierPaymentSource)->hasActivity($s->id));
        $this->assertFalse((new PurchaseSource)->hasActivity($this->supplier('0', true, 'Idle')->id));

        $bal = app(SupplierBalance::class)->for([$s->id])[$s->id];
        $this->assertSame(['100.00', '30.00', '70.00'], [$bal['purchased'], $bal['paid'], $bal['due']]);

        $this->purchases()->void($pur, 'bad', $this->boss());
        $ledger = app(SupplierBalance::class)->ledger($s, $from, $to, true);
        $this->assertCount(2, $ledger['rows']);
        $this->assertSame([true, true], array_map(fn ($r) => $r['entry']->isVoid, $ledger['rows']));
        $this->assertSame('0.00', $ledger['closing']);
        $this->assertCount(0, app(SupplierBalance::class)->ledger($s, $from, $to)['rows']);
        $this->assertSame([], (new PurchaseSource)->totals([$s->id]));
        $this->assertSame('0.00', $this->due($s));
        $this->assertTrue((new PurchaseSource)->hasActivity($s->id)); // a void row still counts
    }

    public function test_account_source_entries_and_balance(): void
    {
        $s = $this->supplier('100');
        $pay = $this->payments()->create($s->id, '40', $this->cash()->id, '2026-03-10', null, null, $this->boss());
        $src = new SupplierPaymentAccountSource;
        $this->assertContains(SupplierPaymentAccountSource::class, array_map('get_class', app(AccountBalanceSourceRegistry::class)->all()));

        $rows = iterator_to_array($src->entries([$this->cash()->id], Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31)), false);
        $this->assertCount(1, $rows);
        $this->assertInstanceOf(CashEntry::class, $rows[0]);
        $this->assertSame('Supplier payment SPAY-000001', $rows[0]->description);
        $this->assertSame(['0.00', '40.00', 'supplier_payment', $pay->id, false], [$rows[0]->in, $rows[0]->out, $rows[0]->sourceType, $rows[0]->sourceId, $rows[0]->isVoid]);
        $this->assertSame(['in' => '0.00', 'out' => '40.00'], $src->totals([$this->cash()->id])[$this->cash()->id]);
        $this->assertSame('0.00', $src->totals([$this->cash()->id], Carbon::create(2026, 3, 9))[$this->cash()->id]['out']);
        $this->assertTrue($src->hasActivity($this->cash()->id));

        $this->payments()->reverse($pay, 'oops', $this->boss());
        $rows = iterator_to_array($src->entries([$this->cash()->id], Carbon::create(2026, 3, 1), Carbon::create(2026, 3, 31)), false);
        $this->assertTrue($rows[0]->isVoid);
        $this->assertSame('0.00', $src->totals([$this->cash()->id])[$this->cash()->id]['out']);
        $this->assertSame('0.00', $this->cashBal());
    }

    public function test_product_usage_binding_locks_bought_units(): void
    {
        [$p, $base, $carton] = $this->product();
        $this->assertInstanceOf(PurchaseProductUsage::class, app(ProductUsage::class));
        $usage = app(ProductUsage::class);
        $this->assertFalse($usage->hasTransactions($p));
        $this->assertFalse($usage->unitUsed($base));

        $this->buy($this->supplier(), [$this->item($base, '1', '10')]);
        $this->assertTrue($usage->hasTransactions($p));
        $this->assertTrue($usage->unitUsed($base));
        $this->assertFalse($usage->unitUsed($carton));
        [$other] = $this->product('P9');
        $this->assertFalse($usage->hasTransactions($other));
    }

    public function test_search_and_find(): void
    {
        [, $base] = $this->product();
        $s = $this->supplier();
        $t = $this->supplier('0', true, 'Beta');
        $a = $this->buy($s, [$this->item($base, '1', '10')], ['supplierInvoiceNo' => 'INV-77']);
        $b = $this->buy($t, [$this->item($base, '1', '10')], ['date' => '2026-04-01']);
        $this->purchases()->void($b, 'x', $this->boss());

        $this->assertSame(1, $this->purchases()->search(['q' => 'INV-77'])->total());
        $this->assertSame(1, $this->purchases()->search(['q' => 'PUR-000002'])->total());
        $this->assertSame(1, $this->purchases()->search(['supplier_id' => $t->id])->total());
        $this->assertSame(1, $this->purchases()->search(['from' => '2026-03-15'])->total());
        $this->assertSame(1, $this->purchases()->search(['status' => 'void'])->total());
        $this->assertSame(2, $this->purchases()->search([])->total());
        $f = $this->purchases()->find($a->id);
        $this->assertTrue($f->relationLoaded('items') && $f->relationLoaded('supplier') && $f->relationLoaded('payments'));
        $this->assertSame(0, $this->payments()->search(['status' => 'active'])->total());
    }

    public function test_permissions_are_seeded(): void
    {
        foreach (['supplier_payment.view', 'supplier_payment.create', 'supplier_payment.reverse'] as $k) {
            $this->assertTrue(Permission::where('key', $k)->exists(), $k);
        }
    }
}
