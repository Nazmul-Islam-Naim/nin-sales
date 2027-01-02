<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Expenses\ExpenseService;
use App\Domain\OtherMoney\IncomeData;
use App\Domain\OtherMoney\OtherIncomeService;
use App\Domain\OtherMoney\OwnerData;
use App\Domain\OtherMoney\OwnerMoneyService;
use App\Domain\Products\ProductService;
use App\Domain\Reports\Column;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Salary\SalaryData;
use App\Domain\Salary\SalaryService;
use App\Domain\Salary\StaffData;
use App\Domain\Salary\StaffService;
use App\Domain\Stock\StockQuery;
use App\Domain\Suppliers\SupplierBalance;
use App\Livewire\Reports\Show;
use App\Models\Account;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Damage;
use App\Models\Delivery;
use App\Models\DeliveryTrip;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 027-reports. The figures shared with the dashboard are also tested in DashboardTest.
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-21 10:00:00');
        app()->setLocale('en');
        $this->boss = $this->userWith(Permission::pluck('key')->all());
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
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

    private function roleUser(string $role): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', $role)->firstOrFail());
        Permissions::flush();

        return $u;
    }

    private function retailer(string $name, string $limit = '100000', array $extra = []): Retailer
    {
        $n = Retailer::count() + 1;

        return Retailer::create($extra + ['code' => "R$n", 'shop_name' => $name, 'phone' => sprintf('017%08d', $n), 'credit_limit' => $limit, 'opening_due' => '0', 'is_active' => true]);
    }

    private function product(string $name, array $extra = []): Product
    {
        $p = Product::create($extra + ['sku' => 'SKU-'.$name, 'name_en' => $name, 'category_id' => Category::firstOrCreate(['name_en' => 'General'])->id, 'min_stock' => '0', 'is_active' => true]);
        $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => '1', 'is_base' => true, 'mrp' => '100', 'wholesale_price' => '80']);

        return $p->load('units');
    }

    /** @param list<array{0: Product, 1: string, 2: string, 3: string}> $lines product, qty, line total, unit cost */
    private function invoice(Retailer $r, string $at, array $lines, string $discount = '0', string $status = 'active', string $vat = '0'): Invoice
    {
        $sum = array_reduce($lines, fn ($c, $l) => bcadd($c, $l[2], 2), '0');
        $n = ++$this->serial;
        $i = Invoice::create([
            'invoice_no' => "INV-$n", 'fiscal_year' => '2026-27', 'serial' => $n, 'retailer_id' => $r->id, 'invoice_date' => $at, 'subtotal' => $sum, 'discount_total' => $discount,
            'vat_total' => $vat, 'total' => bcadd(bcsub($sum, $discount, 2), $vat, 2), 'status' => $status, 'created_by' => $this->boss->id,
        ]);
        foreach ($lines as [$p, $qty, $total, $cost]) {
            InvoiceItem::create(['invoice_id' => $i->id, 'product_unit_id' => $p->units[0]->id, 'quantity' => $qty, 'base_qty' => $qty, 'list_price' => '80', 'price_source' => 'default', 'unit_price' => '80', 'mrp' => '100', 'cost_at_sale' => $cost, 'line_total' => $total]);
        }

        return $i->load('items');
    }

    private function creditNote(Invoice $i, string $date, string $qty, string $total, string $mode = 'restock', string $status = 'active'): CreditNote
    {
        $n = CreditNote::create(['credit_note_no' => 'CN-'.uniqid(), 'retailer_id' => $i->retailer_id, 'invoice_id' => $i->id, 'note_date' => $date, 'subtotal' => $total, 'total' => $total, 'status' => $status, 'created_by' => $this->boss->id]);
        CreditNoteItem::create(['credit_note_id' => $n->id, 'invoice_item_id' => $i->items[0]->id, 'quantity' => $qty, 'base_qty' => $qty, 'unit_price' => '80', 'line_total' => $total, 'restock' => $mode]);

        return $n;
    }

    private function pay(Retailer $r, string $amount, string $on, string $status = 'active'): Payment
    {
        return Payment::create(['payment_no' => 'PAY-'.uniqid(), 'retailer_id' => $r->id, 'amount' => $amount, 'account_id' => $this->cash->id, 'paid_on' => $on, 'status' => $status, 'created_by' => $this->boss->id]);
    }

    /** @param array<string, mixed> $f */
    private function report(string $key, array $f = [], string $from = '', string $to = '', ?User $by = null): ReportResult
    {
        $by ??= $this->boss;
        $type = app(ReportRegistry::class)->open($key, $by);

        return $type->run($type->filter($from, $to, $f, $by));
    }

    /** @return list<list<mixed>> plain values of the chosen columns */
    private function values(ReportTable $t, string ...$keys): array
    {
        return array_map(fn (array $row) => array_map(fn (string $k) => Column::raw($row[$k]), $keys), $t->rows);
    }

    private function html(string $key, User $by, array $f = []): string
    {
        $this->actingAs($by);

        return Livewire::test(Show::class, ['report' => $key])->set('f', $f)->html().$this->get("/reports/$key/print?".http_build_query(['f' => $f]))->assertOk()->getContent();
    }

    private function expense(string $amount, string $date, int $category = 0): void
    {
        app(ExpenseService::class)->create(new ExpenseData(ExpenseCategory::where('is_active', true)->orderBy('id')->skip($category)->firstOrFail()->id, $this->cash->id, $amount, $date), $this->boss);
    }

    public function test_daily_and_monthly_sales_leave_out_voids_and_include_both_end_days(): void
    {
        $r = $this->retailer('Alpha');
        $p = $this->product('Soap');
        $first = $this->invoice($r, '2026-11-30 23:59:59', [[$p, '1', '100.00', '20']], '10', 'active', '5');
        $this->invoice($r, '2026-12-01 00:00:00', [[$p, '1', '200.00', '20']]);
        $this->invoice($r, '2026-12-01 09:00:00', [[$p, '1', '50.00', '20']]);
        $this->invoice($r, '2026-12-01 10:00:00', [[$p, '1', '9999.00', '20']], '0', 'void');
        $this->invoice($r, '2026-12-31 23:59:59', [[$p, '1', '70.00', '20']]);
        $this->invoice($r, '2027-01-01 00:00:00', [[$p, '1', '8888.00', '20']]);
        $this->creditNote($first, '2026-12-15', '1', '30.00');
        $this->pay($r, '60', '2026-12-31');

        $t = $this->report('sales')->tables[0]; // this month by default
        $this->assertSame([['2026-12-31', 1, '70.00', '0.00', '70.00', '60.00'], ['2026-12-15', 0, '0.00', '30.00', '-30.00', '0.00'], ['2026-12-01', 2, '250.00', '0.00', '250.00', '0.00']], $this->values($t, 'date', 'invoices', 'net_sales', 'returns', 'net', 'collected'));
        $this->assertSame([3, '290.00'], [$t->totals['invoices'], $t->totals['net']]);
        $m = $this->report('sales', ['by' => 'month'], '2026-01-01', '2026-12-31')->tables[0];
        $this->assertSame([['2026-12', 3, '320.00', '0.00', '290.00'], ['2026-11', 1, '90.00', '5.00', '90.00']], $this->values($m, 'date', 'invoices', 'net_sales', 'vat', 'net'));
        $this->assertSame('380.00', $m->totals['net']);
    }

    public function test_product_and_retailer_sales_show_cost_only_with_both_permissions(): void
    {
        $a = $this->retailer('Alpha');
        $p = $this->product('Soap');
        $p->units()->create(['unit_name' => 'Carton', 'qty_in_base' => '12', 'is_base' => false, 'mrp' => '1100', 'wholesale_price' => '900']);
        $q = $this->product('Tea');
        $i = $this->invoice($a, '2026-12-05 10:00:00', [[$p, '30', '900.00', '17.77'], [$q, '1', '100.00', '11']], '100', 'active', '40');
        $this->creditNote($i, '2026-12-06', '1', '27.00');
        $this->pay($a, '200', '2026-12-07');
        $this->pay($this->retailer('Only paid'), '70', '2026-12-07');

        $t = $this->report('sales-breakdown')->tables[0];
        $this->assertSame([['Soap', '30.000', '810.00', '27.00', '783.00', '515.33', '267.67'], ['Tea', '1.000', '90.00', '0.00', '90.00', '11.00', '79.00']], $this->values($t, 'product', 'sold_qty', 'value', 'returns', 'net', 'cost', 'margin'));
        $this->assertSame('2 Carton 6 Piece', $t->rows[0]['sold_qty']['text']);
        $this->assertSame('30', $t->columns[2]->text($this->report('sales-breakdown', ['unit' => 'base'])->tables[0]->rows[0]['sold_qty']));
        $this->assertSame([['Alpha', 1, '900.00', '27.00', '200.00', '713.00'], ['Only paid', 0, '0.00', '0.00', '70.00', '-70.00']], $this->values($this->report('sales-breakdown', ['of' => 'retailer'])->tables[0], 'retailer', 'invoices', 'value', 'returns', 'paid', 'due_change'));

        foreach ([['report.sales'], ['report.sales', 'report.profit'], ['report.sales', 'product.view_cost']] as $keys) {
            $html = $this->html('sales-breakdown', $this->userWith($keys));
            $this->assertStringContainsString('783.00', $html);
            foreach (['515.33', '267.67', '17.77', 'Margin', 'Cost'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $html);
            }
        }
        $this->assertStringContainsString('267.67', $this->html('sales-breakdown', $this->boss));
    }

    public function test_due_report_matches_the_balance_service_and_filters(): void
    {
        $area = Area::create(['name' => 'Mirpur']);
        $p = $this->product('Soap');
        $a = $this->retailer('Alpha', '100', ['opening_due' => '500', 'opening_date' => '2026-07-01', 'area_id' => $area->id]);
        $this->invoice($a, '2026-12-21 09:00:00', [[$p, '1', '100.00', '20']]);
        $this->pay($a, '200', '2026-12-01');
        $this->retailer('Beta', '0', ['opening_due' => '80', 'opening_date' => '2026-11-01']);
        $this->pay($this->retailer('Ahead'), '50', '2026-12-01');
        $this->retailer('Settled');

        $t = $this->report('due')->tables[0];
        $this->assertSame([['Alpha', '400.00', '0.00', '2026-07-01', '100.00', '300.00'], ['Beta', '80.00', '0.00', '2026-11-01', '0.00', '0.00'], ['Ahead', '0.00', '50.00', null, null, null]], $this->values($t, 'retailer', 'due', 'advance', 'oldest', 'b30', 'b90p'));
        $sum = array_reduce(app(RetailerBalance::class)->for(Retailer::pluck('id')->all()), fn ($c, $b) => bcadd($c, $b['due'], 2), '0');
        $this->assertSame($sum, bcsub($t->totals['due'], $t->totals['advance'], 2));
        $this->assertSame([['Alpha']], $this->values($this->report('due', ['area' => (string) $area->id])->tables[0], 'retailer'));
        $this->assertSame([['Alpha']], $this->values($this->report('due', ['min' => '100'])->tables[0], 'retailer'));
        $this->assertSame(['all'], [$this->report('due', ['area' => '999'])->tables[0]->rows ? 'all' : 'none']);
    }

    public function test_over_limit_lists_shops_now_and_flagged_invoices_of_the_period(): void
    {
        $p = $this->product('Soap');
        $a = $this->retailer('Alpha', '100');
        $this->invoice($a, '2026-12-05 10:00:00', [[$p, '1', '150.00', '20']])->update(['over_limit' => true, 'credit_limit_snapshot' => '100']);
        $this->invoice($a, '2026-11-05 10:00:00', [[$p, '1', '10.00', '20']])->update(['over_limit' => true]);
        $this->invoice($a, '2026-12-06 10:00:00', [[$p, '1', '700.00', '20']], '0', 'void')->update(['over_limit' => true]);
        $this->invoice($this->retailer('Beta'), '2026-12-05 10:00:00', [[$p, '1', '50.00', '20']]);
        [$now, $invoices] = $this->report('over-limit')->tables;
        $this->assertSame([['Alpha', '160.00', '100.00', '60.00']], $this->values($now, 'retailer', 'due', 'limit', 'excess'));
        $this->assertSame([['INV-1', '150.00', '100.00']], $this->values($invoices, 'invoice', 'total', 'limit'));
    }

    public function test_stock_and_expiry_show_status_units_and_value_only_to_cost_viewers(): void
    {
        $low = $this->product('Low', ['min_stock' => '60']);
        $low->units()->create(['unit_name' => 'Carton', 'qty_in_base' => '12', 'is_base' => false, 'mrp' => '1100', 'wholesale_price' => '900']);
        $this->product('Out', ['min_stock' => '5']);
        $gone = $this->product('Retired', ['is_active' => false]);
        $this->product('Retired empty', ['is_active' => false]);
        foreach ([[$low, '50', '2026-12-25'], [$low, '3', '2026-12-20'], [$gone, '2', null]] as [$p, $q, $d]) {
            StockLot::create(['product_id' => $p->id, 'quantity' => $q, 'expiry_date' => $d, 'unit_cost' => '33.3333']);
        }
        $t = $this->report('stock')->tables[0];
        $this->assertSame([['Low', '53.000', 'Low', '1766.66'], ['Out', '0.000', 'Out', '0.00'], ['Retired', '2.000', 'OK', '66.67']], $this->values($t, 'product', 'pieces', 'status', 'stock_value'));
        $this->assertSame('4 Carton 5 Piece', $t->rows[0]['stock']['text']);
        $this->assertSame('warn', $t->rows[0]['status']['tone']);
        $this->assertEqualsWithDelta((float) app(StockQuery::class)->stockValue($this->boss), (float) $t->totals['stock_value'], 0.01);
        $this->assertSame([['Low'], ['Out']], $this->values($this->report('stock', ['show' => 'low'])->tables[0], 'product'));

        [$expired, $soon] = $this->report('expiry')->tables;
        $this->assertSame([['Low', '2026-12-20', -1, '3.000', '100.00']], $this->values($expired, 'product', 'expiry', 'days_left', 'stock', 'stock_value'));
        $this->assertSame([['Low', 4, '1666.67']], $this->values($soon, 'product', 'days_left', 'stock_value'));

        $keeper = $this->userWith(['report.stock']);
        $html = $this->html('stock', $keeper).$this->html('expiry', $keeper);
        $this->assertStringContainsString('4 Carton 5 Piece', $html);
        foreach (['33.33', '1,766.66', '1,666.67', '66.67', 'at cost'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
    }

    public function test_profit_pages_match_a_hand_calculation_and_ignore_owner_money(): void
    {
        $r = $this->retailer('Alpha');
        $p = $this->product('Soap');
        $i = $this->invoice($r, '2026-12-05 10:00:00', [[$p, '100', '3000.00', '20']], '200', 'active', '150');
        $this->creditNote($i, '2026-12-10', '5', '140.00');
        $bad = $this->creditNote($i, '2026-12-11', '2', '56.00', 'damage');
        Damage::create(['damage_date' => '2026-12-11', 'product_id' => $p->id, 'unit_cost' => '20', 'reason' => 'other', 'created_by' => $this->boss->id, 'quantity' => '2', 'credit_note_id' => $bad->id]);
        $this->expense('300', '2026-12-12');
        $this->expense('45', '2026-12-13', 1);
        $staff = app(StaffService::class)->create(new StaffData('Karim', '20000'), $this->boss);
        foreach (['salary' => '433', 'advance' => '100', 'deduction' => '70'] as $type => $amount) {
            app(SalaryService::class)->pay(new SalaryData($staff->id, $type, '2026-12', $amount, $type === 'deduction' ? null : $this->cash->id, '2026-12-15'), $this->boss);
        }
        app(OtherIncomeService::class)->create(new IncomeData('Cartons', $this->cash->id, '90', '2026-12-15'), $this->boss);
        $expected = [['Net sales', '2604.00'], ['Cost of goods sold', '-1860.00'], ['Gross profit', '744.00'], ['Damage loss', '-40.00'], ['Expenses', '-345.00'], ['Salary cost', '-533.00'], ['Other income', '90.00'], ['Net profit', '-84.00']];
        $this->assertSame($expected, $this->values($this->report('profit')->tables[0], 'line', 'amount'));
        app(OwnerMoneyService::class)->create(new OwnerData('capital', $this->cash->id, '5000', '2026-12-15'), $this->boss);
        $full = $this->values($this->report('profit-loss')->tables[0], 'line', 'amount');
        $this->assertSame([['Invoices (without VAT)', '2800.00'], ['Returns', '-196.00']], array_slice($full, 0, 2));
        $this->assertSame(['-300.00', '-45.00'], array_column(array_filter($full, fn ($x) => str_starts_with($x[0], '– ')), 1));
        $this->assertSame(['Net profit', '-84.00'], end($full));

        $noSalary = $this->userWith(['report.profit', 'product.view_cost']);
        foreach (['profit', 'profit-loss'] as $key) {
            $html = $this->html($key, $noSalary);
            $this->assertStringContainsString('Hidden', $html);
            $this->assertStringContainsString('744.00', $html);
            $this->assertStringNotContainsString('533', $html);
            $this->assertStringNotContainsString('84.00', $html);
            $noCost = $this->html($key, $this->userWith(['report.profit', 'salary.view']));
            $this->assertStringContainsString('2,604.00', $noCost);
            foreach (['1,860', '744', '345', '533'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $noCost);
            }
        }
    }

    public function test_supplier_due_matches_the_balance_service(): void
    {
        $owed = Supplier::create(['code' => 'S1', 'name' => 'Mill', 'opening_due' => '900', 'is_active' => true]);
        $ahead = Supplier::create(['code' => 'S2', 'name' => 'Press', 'opening_due' => '0', 'is_active' => true]);
        Supplier::create(['code' => 'S3', 'name' => 'Even', 'opening_due' => '0', 'is_active' => true]);
        foreach ([[$owed, '100', '2026-12-02', 'active'], [$owed, '800', '2026-12-09', 'reversed'], [$ahead, '30', '2026-12-03', 'active']] as $n => [$s, $amount, $on, $status]) {
            SupplierPayment::create(['payment_no' => "SP-$n", 'supplier_id' => $s->id, 'amount' => $amount, 'account_id' => $this->cash->id, 'paid_on' => $on, 'status' => $status, 'created_by' => $this->boss->id]);
        }
        $t = $this->report('supplier-due')->tables[0];
        $this->assertSame([['Mill', '800.00', '0.00'], ['Press', '0.00', '30.00']], $this->values($t, 'supplier', 'due', 'advance'));
        $this->assertStringStartsWith('2026-12-02', $t->rows[0]['last_payment']);
        $sum = array_reduce(app(SupplierBalance::class)->for(Supplier::pluck('id')->all()), fn ($c, $b) => bcadd($c, $b['due'], 2), '0');
        $this->assertSame($sum, bcsub($t->totals['due'], $t->totals['advance'], 2));
    }

    public function test_delivery_report_counts_and_limits_a_driver_to_their_own_without_money(): void
    {
        $driver = $this->userWith(['report.delivery', 'delivery.view']);
        $p = $this->product('Soap');
        $trip = DeliveryTrip::create(['trip_no' => 'TRIP-1', 'trip_date' => '2026-11-30', 'driver_user_id' => $driver->id, 'status' => 'on_the_way', 'created_by' => $this->boss->id]);
        $make = fn (string $shop, array $d) => Delivery::create($d + ['invoice_id' => $this->invoice($this->retailer($shop), '2026-12-05 10:00:00', [[$p, '1', '150.00', '20']])->id]);
        $make('Alpha', ['method' => 'own', 'trip_id' => $trip->id, 'status' => 'on_the_way']);
        $make('Beta', ['method' => 'own', 'trip_id' => $trip->id, 'status' => 'delivered']);
        $make('Gamma', ['method' => 'courier', 'courier_name' => 'Pathao', 'courier_fee' => '123.45', 'status' => 'delivered']);
        $make('Delta', ['method' => 'courier', 'courier_name' => 'Pathao', 'courier_fee' => '60', 'status' => 'cancelled']);

        [$status, $drivers, $couriers, $open] = $this->report('delivery')->tables;
        $this->assertSame([['On the way', 1, 0, 1], ['Delivered', 1, 1, 2], ['Cancelled', 0, 1, 1]], $this->values($status, 'status', 'own', 'courier', 'deliveries'));
        $this->assertSame([[$driver->name, 1, 2, 1]], $this->values($drivers, 'driver', 'trips', 'deliveries', 'delivered'));
        $this->assertSame([['Pathao', 1, 1, '123.45']], $this->values($couriers, 'courier', 'deliveries', 'delivered', 'fee'));
        $this->assertSame([['Alpha', 'TRIP-1', 0]], $this->values($open, 'retailer', 'trip', 'age'));
        $this->assertSame([], $this->report('delivery', ['date' => 'trip'])->tables[0]->rows); // the trip was in November
        $this->assertCount(2, $this->report('delivery', ['date' => 'trip'], '2026-11-30', '2026-11-30')->tables[0]->rows);

        $html = $this->html('delivery', $driver);
        $this->assertStringContainsString('Alpha', $html);
        foreach (['Pathao', '123.45', 'Courier fee', '150.00'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }
    }

    public function test_price_changes_come_from_the_audit_log(): void
    {
        $p = $this->product('Soap');
        $unit = $p->units[0];
        app(ProductService::class)->update($p, ['sku' => $p->sku, 'name_en' => 'Soap', 'category_id' => $p->category_id], [['id' => $unit->id, 'unit_name' => 'Piece', 'qty_in_base' => '1', 'is_base' => true, 'mrp' => '100', 'wholesale_price' => '85']], null, false, $this->boss);
        $i = $this->invoice($this->retailer('Alpha'), '2026-12-05 10:00:00', [[$p, '1', '75.00', '20']]);
        DB::transaction(fn () => app(AuditService::class)->record(AuditAction::INVOICE_PRICE_CHANGED, $i->items[0], ['unit_price' => '85.00'], ['unit_price' => '75.00', 'invoice_no' => $i->invoice_no]));

        $t = $this->report('price-changes')->tables[0];
        $this->assertSame([['Soap (Piece)', 'INV-1', 'Invoice price', '85.00', '75.00'], ['Soap (Piece)', 'Product list', 'Wholesale price', '80.00', '85.00']], $this->values($t, 'product', 'record', 'price_type', 'old_price', 'new_price'));
        $this->assertSame("/invoices/{$i->id}", $t->rows[0]['record']['url']);
        $this->assertCount(1, $this->report('price-changes', ['in' => 'product'])->tables[0]->rows);
        $this->assertSame([], $this->report('price-changes', [], '2026-11-01', '2026-11-30')->tables[0]->rows);
    }

    public function test_salary_report_is_by_salary_month_and_needs_salary_view(): void
    {
        $k = app(StaffService::class)->create(new StaffData('Karim', '20000', joinedOn: '2026-11-10'), $this->boss);
        app(StaffService::class)->create(new StaffData('Rahim', '9000', joinedOn: '2026-12-01'), $this->boss);
        foreach ([['advance', '3000', '2026-12-02'], ['salary', '16500', '2026-12-20'], ['bonus', '1000', '2026-12-20'], ['deduction', '3000', '2026-12-20']] as [$type, $amount, $on]) {
            app(SalaryService::class)->pay(new SalaryData($k->id, $type, '2026-11', $amount, $type === 'deduction' ? null : $this->cash->id, $on), $this->boss);
        }
        $t = $this->report('salary', [], '2026-10-01', '2027-01-31')->tables[0];
        $this->assertSame([['2026-12', 'Karim', '0.00', '20000.00'], ['2026-12', 'Rahim', '0.00', '9000.00'], ['2026-11', 'Karim', '20500.00', '1500.00']], $this->values($t, 'month', 'staff', 'paid_out', 'remaining'));
        $this->actingAs($this->userWith(['report.view', 'report.expense', 'report.profit']));
        $this->get('/reports/salary')->assertForbidden();
        $this->get('/reports/salary/print')->assertForbidden();
        $this->get('/reports')->assertOk()->assertDontSee('/reports/salary')->assertSee('/reports/expense');
    }

    public function test_expense_and_cash_flow_totals_equal_their_services(): void
    {
        $this->expense('300', '2026-12-12');
        $this->expense('45.50', '2026-12-21', 1);
        $this->expense('20', '2026-11-30');
        $this->pay($this->retailer('Alpha'), '1000', '2026-12-01');
        [$cat, $months] = $this->report('expense')->tables;
        $this->assertSame([['300.00'], ['45.50']], $this->values($cat, 'amount'));
        $this->assertSame(app(ExpenseQuery::class)->total('2026-12-01', '2026-12-31'), $cat->totals['amount']);
        [, $months] = $this->report('expense', [], '2026-11-01', '2026-12-31')->tables;
        $this->assertSame([['2026-12', '300.00'], ['2026-12', '45.50'], ['2026-11', '20.00']], $this->values($months, 'month', 'amount'));

        $t = $this->report('cash-flow')->tables[0];
        $row = array_find($t->rows, fn ($r) => $r['account']['v'] === $this->cash->name);
        $this->assertSame(['-20.00', '1000.00', '345.50', '654.50', '634.50'], [$row['opening'], $row['in'], $row['out'], $row['net_flow'], $row['closing']]);
        $sum = array_reduce(app(AccountBalance::class)->for(Account::pluck('id')->all()), fn ($c, $b) => bcadd($c, $b['balance'], 2), '0');
        $this->assertSame(0, bccomp($sum, $t->totals['closing'], 2));
    }

    public function test_hub_and_pages_follow_permissions(): void
    {
        $this->get('/reports')->assertOk()->assertSee('/reports/profit-loss')->assertDontSee('/reports/vat');
        $this->get('/reports/vat')->assertNotFound();
        $this->get('/reports/nothing')->assertNotFound();
        $manager = $this->roleUser('Manager');
        $this->actingAs($manager)->get('/reports')->assertOk()->assertSee('/reports/sales')->assertDontSee('/reports/profit')->assertDontSee('/reports/salary');
        foreach (['profit', 'profit-loss'] as $key) {
            $this->get("/reports/$key")->assertForbidden();
            $this->get("/reports/$key/print")->assertForbidden();
        }
        $this->actingAs($this->roleUser('Accountant'))->get('/reports/profit')->assertOk();
        $this->actingAs($this->roleUser('Sales'))->get('/reports')->assertForbidden();
        $this->get('/reports/sales')->assertForbidden();
    }

    public function test_every_report_opens_and_prints_in_both_languages_without_an_audit_row(): void
    {
        $before = AuditLog::count();
        foreach (['bn', 'en'] as $locale) {
            $this->boss->update(['language' => $locale]);
            foreach (app(ReportRegistry::class)->visible($this->boss) as $reports) {
                foreach ($reports as $r) {
                    $missing = '/reports\.(names|about|filters|options|columns|tables|lines|notes|stock_status|price|[a-z_]+<)/'; // an untranslated key shows itself
                    $this->assertDoesNotMatchRegularExpression($missing, $this->get('/reports/'.$r->key())->assertOk()->getContent());
                    $print = $this->get('/reports/'.$r->key().'/print')->assertOk();
                    $this->assertDoesNotMatchRegularExpression($missing, $print->getContent());
                    $print->assertSee('size:A4', false)->assertSee($this->boss->name);
                }
            }
        }
        $this->assertSame($before, AuditLog::count());
    }

    public function test_dates_sorting_and_paging_survive_bad_input(): void
    {
        $p = $this->product('Soap');
        foreach (range(1, 55) as $n) {
            $this->invoice($this->retailer(sprintf('Shop %02d', $n)), '2026-12-05 10:00:00', [[$p, '1', (string) ($n * 10), '20']]);
        }
        $page = Livewire::test(Show::class, ['report' => 'sales-breakdown'])->set('f.of', 'retailer')->assertSee('Shop 55')->assertDontSee('Shop 05')->assertSee('1–50 of 55');
        $page->call('goTo', 'main', 2)->assertSee('Shop 05')->assertDontSee('Shop 55');
        $page->call('sortBy', 'main', 'net')->call('sortBy', 'main', 'net')->assertSet('sort', 'main:net:asc')->assertSee('Shop 01')->assertDontSee('Shop 55');
        $page->set('sort', 'main:nothing:desc')->assertSee('Shop 55');
        $page->set('from', '2026-12-31')->set('to', '2026-12-01')->assertSee('dates are not right')->assertDontSee('Shop 55');
        $page->set('to', 'garbage')->assertSee('dates are not right');
        $page->call('preset', 'last_month')->assertSet('from', '2026-11-01')->assertSet('to', '2026-11-30')->assertSee('Nothing to show');
        $this->get('/reports/sales/print?from=2026-12-31&to=2026-12-01')->assertNotFound();
        $this->get('/reports/due?f[area][]=x&f[min]=-5')->assertOk();
        $this->get('/reports/sales-breakdown/print?f[of]=retailer')->assertSee('Shop 01')->assertSee('Shop 55'); // a print holds every row
    }
}
