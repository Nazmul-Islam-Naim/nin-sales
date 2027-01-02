<?php

namespace Tests\Feature;

use App\Domain\Dashboard\DashboardService;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseService;
use App\Domain\OtherMoney\IncomeData;
use App\Domain\OtherMoney\OtherIncomeService;
use App\Domain\OtherMoney\OwnerData;
use App\Domain\OtherMoney\OwnerMoneyService;
use App\Domain\Reports\AgingService;
use App\Domain\Reports\Period;
use App\Domain\Reports\ProfitService;
use App\Domain\Reports\SalesQuery;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Salary\SalaryData;
use App\Domain\Salary\SalaryService;
use App\Domain\Salary\StaffData;
use App\Domain\Salary\StaffService;
use App\Livewire\Dashboard\Index;
use App\Livewire\Dashboard\Section;
use App\Models\Account;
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
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

// spec: 028-dashboard, and the shared figures of 027-reports
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-21 10:00:00'); // a Monday; the business week began on Saturday the 19th
        app()->setLocale('en');
        Cache::flush();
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

    private function load(string $section, string $period = 'today', ?User $by = null): array
    {
        $svc = app(DashboardService::class);
        $by ??= $this->boss;

        return $svc->load($section, $period, $svc->stamp($by), $by);
    }

    private function html(string $section, User $by, string $period = 'today'): string
    {
        return Livewire::withoutLazyLoading()->actingAs($by)->test(Section::class, ['name' => $section, 'period' => $period, 'stamp' => 't'])->html();
    }

    public function test_periods_are_whole_calendar_ranges(): void
    {
        $p = fn (string $n) => [Period::preset($n)->from, Period::preset($n)->to];
        $this->assertSame(['2026-12-21', '2026-12-21'], $p('today'));
        $this->assertSame(['2026-12-19', '2026-12-25'], $p('week'));
        $this->assertSame(['2026-12-01', '2026-12-31'], $p('month'));
        $this->assertSame(['2026-11-01', '2026-11-30'], $p('last_month'));
        Carbon::setTestNow('2026-12-19 00:00:01');
        $this->assertSame(['2026-12-19', '2026-12-25'], $p('week'));
        Carbon::setTestNow('2026-12-18 23:59:59');
        $this->assertSame(['2026-12-12', '2026-12-18'], $p('week'));
    }

    public function test_sales_figures_leave_out_void_documents_vat_and_other_days(): void
    {
        $a = $this->retailer('Alpha');
        $b = $this->retailer('Beta');
        $soap = $this->product('Soap');
        $tea = $this->product('Tea');
        $one = $this->invoice($a, '2026-12-21 00:00:00', [[$soap, '10', '300.00', '20'], [$tea, '5', '100.00', '10']], '40', 'active', '15');
        $this->invoice($b, '2026-12-21 23:59:59', [[$tea, '2', '50.00', '10']]);
        $this->invoice($b, '2026-12-21 12:00:00', [[$tea, '99', '9999.00', '10']], '0', 'void');
        $this->invoice($b, '2026-12-20 23:59:59', [[$tea, '1', '25.00', '10']]);
        $this->invoice($b, '2026-12-22 00:00:00', [[$tea, '1', '7.00', '10']]);
        $this->creditNote($one, '2026-12-21', '1', '27.00');
        $this->creditNote($one, '2026-12-21', '1', '500.00', 'restock', 'void');
        $this->pay($a, '120', '2026-12-21');
        $this->pay($a, '999', '2026-12-21', 'reversed');

        $this->assertSame(['empty' => false, 'net' => '383.00', 'invoices' => 2, 'returns' => '27.00'], $this->load('sales'));
        $this->assertSame(['total' => '120.00', 'count' => 1], $this->load('collection'));
        $s = app(SalesQuery::class)->summary(Period::preset('today'));
        $this->assertSame(['450.00', '40.00', '15.00', '410.00'], [$s['gross'], $s['discount'], $s['vat'], $s['net_sales']]);

        $products = app(SalesQuery::class)->byProduct(Period::preset('today'), null, true);
        $this->assertSame([['Soap', '243.00', '180.00'], ['Tea', '140.00', '70.00']], $products->map(fn ($r) => [$r->name_en, $r->net, $r->cost])->all()); // 300 - 30 of the discount - 27 returned
        $this->assertSame('383.00', $products->reduce(fn ($c, $r) => bcadd($c, $r->net, 2), '0'));
        $this->assertSame([['Alpha', '333.00', '120.00'], ['Beta', '50.00', '0.00']], app(SalesQuery::class)->byRetailer(Period::preset('today'))->map(fn ($r) => [$r->shop_name, $r->net, $r->paid])->all());

        $chart = $this->load('chart');
        $this->assertCount(30, $chart['days']);
        $this->assertSame(['25.00', '383.00'], array_slice(array_values($chart['days']), -2));
        $this->assertSame(['2026-12-15', '2026-12-21'], [$this->load('chart', 'week')['from'], $this->load('chart', 'week')['to']]);
    }

    public function test_the_profit_statement_matches_a_hand_calculation(): void
    {
        $r = $this->retailer('Alpha');
        $p = $this->product('Soap');
        $i = $this->invoice($r, '2026-12-05 10:00:00', [[$p, '100', '3000.00', '20']], '200', 'active', '150');
        $this->creditNote($i, '2026-12-10', '5', '140.00');
        $bad = $this->creditNote($i, '2026-12-11', '2', '56.00', 'damage');
        $damage = ['damage_date' => '2026-12-11', 'product_id' => $p->id, 'unit_cost' => '20', 'reason' => 'other', 'created_by' => $this->boss->id];
        Damage::create($damage + ['quantity' => '2', 'credit_note_id' => $bad->id]);
        Damage::create($damage + ['quantity' => '3']);
        Damage::create($damage + ['quantity' => '50', 'voided_at' => now()]);
        app(ExpenseService::class)->create(new ExpenseData(ExpenseCategory::where('is_active', true)->firstOrFail()->id, $this->cash->id, '300', '2026-12-12'), $this->boss);
        $staff = app(StaffService::class)->create(new StaffData('Karim', '20000'), $this->boss);
        foreach (['salary' => '400', 'advance' => '100', 'deduction' => '70'] as $type => $amount) {
            app(SalaryService::class)->pay(new SalaryData($staff->id, $type, '2026-12', $amount, $type === 'deduction' ? null : $this->cash->id, '2026-12-15'), $this->boss);
        }
        app(OtherIncomeService::class)->create(new IncomeData('Cartons', $this->cash->id, '90', '2026-12-15'), $this->boss);
        $expected = [
            'net_sales' => '2604.00', // 3000 - 200 - 140 - 56
            'cogs' => '1860.00', // (100 - 5 - 2) x 20
            'gross_profit' => '744.00', 'damage_loss' => '100.00', 'expenses' => '300.00', 'salary' => '500.00', 'other_income' => '90.00', 'net_profit' => '-66.00',
        ];
        $svc = app(ProfitService::class);
        $this->assertSame($expected, $svc->statement(Period::preset('month'), $this->boss));
        app(OwnerMoneyService::class)->create(new OwnerData('capital', $this->cash->id, '5000', '2026-12-15'), $this->boss);
        app(OwnerMoneyService::class)->create(new OwnerData('withdrawal', $this->cash->id, '700', '2026-12-15'), $this->boss);
        $this->assertSame($expected, $svc->statement(Period::preset('month'), $this->boss));
        $this->assertSame('-66.00', $this->load('profit', 'month')['net']);

        $noSalary = $svc->statement(Period::preset('month'), $this->userWith(['report.profit', 'product.view_cost']));
        $this->assertSame([null, null, '744.00'], [$noSalary['salary'], $noSalary['net_profit'], $noSalary['gross_profit']]);
        $noCost = $svc->statement(Period::preset('month'), $this->userWith(['report.profit', 'salary.view']));
        $this->assertSame([null, null, null, null, '2604.00'], [$noCost['cogs'], $noCost['gross_profit'], $noCost['damage_loss'], $noCost['net_profit'], $noCost['net_sales']]);
        $this->expectException(AuthorizationException::class);
        $svc->statement(Period::preset('month'), $this->userWith(['report.sales']));
    }

    public function test_aging_pays_the_oldest_charge_first_and_adds_up_to_the_due(): void
    {
        $p = $this->product('Soap');
        $a = $this->retailer('Alpha', '100000', ['opening_due' => '500', 'opening_date' => '2026-07-01']);
        $this->invoice($a, '2026-09-12 10:00:00', [[$p, '1', '300.00', '20']]); // 100 days
        $this->invoice($a, '2026-10-22 10:00:00', [[$p, '1', '200.00', '20']]); // 60 days
        $this->invoice($a, '2026-12-21 09:00:00', [[$p, '1', '100.00', '20']]);
        $this->pay($a, '600', '2026-12-01');
        $b = $this->retailer('Beta', '0', ['opening_due' => '80', 'opening_date' => '2026-11-01']);
        $c = $this->retailer('Paid ahead');
        $this->pay($c, '50', '2026-12-01');

        $aged = app(AgingService::class)->forRetailers(today());
        $this->assertSame([$a->id, $b->id], array_keys($aged));
        $this->assertSame(['due' => '500.00', 'oldest' => '2026-09-12', 'buckets' => ['b30' => '100.00', 'b60' => '200.00', 'b90' => '0.00', 'b90p' => '200.00']], $aged[$a->id]);
        $this->assertSame(['80.00', '2026-11-01'], [$aged[$b->id]['buckets']['b60'], $aged[$b->id]['oldest']]);
        foreach (app(RetailerBalance::class)->for(array_keys($aged)) as $id => $bal) {
            $this->assertSame($bal['due'], array_reduce($aged[$id]['buckets'], fn ($x, $v) => bcadd($x, $v, 2), '0'));
        }

        $this->assertSame(['empty' => false, 'total' => '580.00', 'count' => 2], $this->load('retailer_due'));
        $this->assertSame(['Alpha', 'Beta'], array_column($this->load('oldest_dues')['rows'], 'name'));
        $over = $this->load('over_limit');
        $this->assertSame([1, 'Beta', '80.00'], [$over['count'], $over['rows'][0]['name'], $over['rows'][0]['excess']]);
    }

    public function test_attention_lists_show_the_most_urgent_first(): void
    {
        $low = $this->product('Low', ['min_stock' => '10']);
        $out = $this->product('Out', ['min_stock' => '5']);
        $fine = $this->product('Fine', ['min_stock' => '1']);
        foreach ([[$low, '4', '2026-12-25'], [$fine, '9', '2026-12-01'], [$fine, '9', null]] as [$p, $q, $d]) {
            StockLot::create(['product_id' => $p->id, 'quantity' => $q, 'expiry_date' => $d, 'unit_cost' => '33.3333']);
        }
        $this->assertSame(['Out', 'Low'], array_column($this->load('low_stock')['rows'], 'name_en'));
        $e = $this->load('expiring');
        $this->assertSame([1, 1, [-20, 4]], [$e['expired'], $e['count'], array_column($e['rows'], 'days')]);
        $this->assertStringContainsString('Out of stock', $this->html('low_stock', $this->boss));
        $this->assertStringNotContainsString('33.33', $this->html('low_stock', $this->boss).$this->html('expiring', $this->boss));
    }

    public function test_each_role_gets_only_its_own_sections(): void
    {
        $svc = app(DashboardService::class);
        $keys = fn (User $u) => array_merge(...array_values($svc->sections($u)));
        $this->assertNotContains('my_trips', $keys($this->boss));
        $this->assertCount(17, $keys($this->boss));
        $this->assertNotContains('profit', $keys($this->roleUser('Manager')));
        $this->assertSame(['my_trips'], $keys($this->roleUser('Delivery')));
        $this->assertSame(['collection', 'retailer_due', 'low_stock', 'expiring'], $keys($sales = $this->roleUser('Sales')));
        $this->assertNotContains('profit', $keys($this->userWith(['report.profit', 'product.view_cost'])));

        $page = $this->actingAs($sales)->get('/')->assertOk();
        foreach (['Net profit', 'You owe suppliers', 'Cash and bank', 'Net sales'] as $hidden) {
            $page->assertDontSee($hidden);
        }
        foreach (['profit', 'supplier_due', 'cash', 'chart', 'nonsense'] as $section) {
            try {
                $this->load($section, 'today', $sales);
                $this->fail($section);
            } catch (AuthorizationException) {
            }
        }
        Livewire::withoutLazyLoading()->actingAs($sales)->test(Section::class, ['name' => 'cash'])->assertForbidden();
    }

    public function test_a_driver_sees_only_their_own_deliveries_and_no_price(): void
    {
        $p = $this->product('Soap');
        $r = $this->retailer('Alpha');
        $driver = $this->roleUser('Delivery');
        $other = $this->roleUser('Delivery');
        foreach ([$driver, $other] as $n => $u) {
            $trip = DeliveryTrip::create(['trip_no' => "TRIP-$n", 'trip_date' => '2026-12-21', 'driver_user_id' => $u->id, 'created_by' => $this->boss->id]);
            Delivery::create(['invoice_id' => $this->invoice($r, '2026-12-21 10:00:00', [[$p, '1', '7777.00', '20']])->id, 'trip_id' => $trip->id, 'status' => 'packed', 'courier_fee' => '8888']);
        }
        $html = $this->html('my_trips', $driver);
        $this->assertStringContainsString('INV-1', $html);
        $this->assertStringNotContainsString('INV-2', $html);
        $this->assertDoesNotMatchRegularExpression('/7,?777|8,?888/', $html);
        $this->assertSame(['INV-2'], array_column($this->load('my_trips', 'today', $other)['rows'], 'invoice')); // the cache never mixes two drivers
        $this->assertSame([2, 0], [$this->load('deliveries')['pending'], $this->load('deliveries')['on_the_way']]);
    }

    public function test_the_period_changes_cards_and_charts_but_not_the_lists(): void
    {
        $page = Livewire::test(Index::class);
        $keys = function (string $period) use ($page) {
            preg_match_all('/wire:key="s-([a-z_]+)-([a-z]+)-/', $page->set('period', $period)->html(), $m);

            return array_combine($m[1], $m[2]);
        };
        $month = $keys('month');
        $this->assertSame(['month', 'month', 'month', 'today', 'today'], [$month['sales'], $month['chart'], $month['top_products'], $month['low_stock'], $month['retailer_due']]);
        $this->assertSame('today', $page->set('period', 'forever')->get('period'));
    }

    public function test_a_broken_section_shows_its_own_error_and_can_retry(): void
    {
        $this->mock(AgingService::class, fn ($m) => $m->shouldReceive('forRetailers')->once()->andThrow(new RuntimeException('secret detail')));
        $c = Livewire::withoutLazyLoading()->test(Section::class, ['name' => 'oldest_dues', 'stamp' => 't'])->assertOk()->assertSee('Could not load')->assertSee('Try again')->assertDontSee('secret detail');
        $this->assertStringContainsString('You owe', $this->html('supplier_due', $this->boss).'You owe');
        $this->mock(AgingService::class, fn ($m) => $m->shouldReceive('forRetailers')->andReturn([]));
        $c->call('$refresh')->assertSee('Nobody owes you');
    }

    public function test_figures_are_cached_for_a_minute_per_permission_set(): void
    {
        $r = $this->retailer('Alpha');
        $p = $this->product('Soap');
        $this->invoice($r, '2026-12-21 09:00:00', [[$p, '1', '100.00', '20']]);
        $this->assertSame('100.00', $this->load('sales')['net']);
        $this->invoice($r, '2026-12-21 09:30:00', [[$p, '1', '50.00', '20']]);
        $this->assertSame('100.00', $this->load('sales')['net']);
        $this->assertSame('150.00', $this->load('sales', 'today', $this->userWith(['report.sales']))['net']); // other permissions, other cache
        Livewire::test(Index::class)->call('refresh');
        $this->assertSame('150.00', $this->load('sales')['net']);
        $this->invoice($r, '2026-12-21 09:45:00', [[$p, '1', '5.00', '20']]);
        $this->travel(61)->seconds();
        $this->assertSame('155.00', $this->load('sales')['net']);
    }

    public function test_the_chart_has_a_table_with_the_same_figures_and_no_cost(): void
    {
        $this->invoice($this->retailer('Alpha'), '2026-12-21 09:00:00', [[$this->product('Soap'), '3', '1234.00', '217.17']]);
        $html = $this->html('chart', $this->boss);
        $this->assertSame(30, substr_count($html, '<tr>') - 1);
        $this->assertGreaterThanOrEqual(3, substr_count($html, '1,234.00'));
        $top = $this->html('top_products', $this->boss).$this->html('top_retailers', $this->boss);
        $this->assertStringContainsString('1,234.00', $top);
        $this->assertDoesNotMatchRegularExpression('/217\.17|651\.51|582\.49/', $html.$top);
    }

    public function test_an_empty_database_gives_hints_with_links_instead_of_zeros(): void
    {
        Livewire::test(Index::class)->assertSee('Add your first product')->assertSee('href="/products/create"', false);
        $this->assertStringContainsString('href="/orders/create"', $html = $this->html('sales', $this->boss));
        $this->assertStringNotContainsString('0.00', $html);
        foreach (array_keys(array_flip(array_merge(...array_values(app(DashboardService::class)->sections($this->boss))))) as $section) {
            $this->assertStringNotContainsString('Could not load', $this->html($section, $this->boss), $section);
        }
    }

    public function test_quick_actions_follow_permissions(): void
    {
        $this->actingAs($this->boss)->get('/')->assertSee('Collect payment')->assertSee('New expense');
        $this->actingAs($this->userWith(['dashboard.view', 'expense.create']))->get('/')->assertOk()->assertSee('New expense')->assertDontSee('Collect payment')->assertDontSee('New order');
    }

    public function test_without_the_dashboard_the_first_allowed_page_opens_and_never_a_403(): void
    {
        $this->actingAs($this->userWith(['stock.view', 'product.view']))->get('/')->assertRedirect('/products');
        $this->actingAs($this->userWith([]))->get('/')->assertOk()->assertSee('You have no access yet');
    }

    public function test_bangla_digits_follow_the_language(): void
    {
        $this->invoice($this->retailer('Alpha'), '2026-12-21 09:00:00', [[$this->product('Soap'), '3', '1234.00', '20']]);
        app()->setLocale('bn');
        $this->assertStringContainsString('১,২৩৪.০০', $this->html('sales', $this->boss));
        foreach (array_merge(...array_values(app(DashboardService::class)->sections($this->boss))) as $section) {
            $this->assertStringNotContainsString('dashboard.', strip_tags($this->html($section, $this->boss)), $section);
        }
    }
}
