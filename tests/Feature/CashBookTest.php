<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\TransferService;
use App\Domain\CashBook\CashBookResult;
use App\Domain\CashBook\CashBookService;
use App\Domain\CashBook\CashCountException;
use App\Domain\CashBook\CashCountService;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseService;
use App\Domain\OtherMoney\IncomeData;
use App\Domain\OtherMoney\OtherIncomeService;
use App\Domain\OtherMoney\OwnerData;
use App\Domain\OtherMoney\OwnerMoneyService;
use App\Domain\Salary\SalaryData;
use App\Domain\Salary\SalaryService;
use App\Domain\Salary\StaffData;
use App\Domain\Salary\StaffService;
use App\Livewire\CashBook\Count;
use App\Livewire\CashBook\Index;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\CashCount;
use App\Models\ExpenseCategory;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\PrinterProfile;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

// spec: 023-cash-book-and-cash-count
class CashBookTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->boss = $this->userWith(Permission::pluck('key')->all());
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        $this->cash->update(['opening_balance' => '1000']);
        $this->bank = Account::create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => '5000', 'is_active' => true]);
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

    /** One entry of every kind on each of two days, plus void ones. */
    private function everySource(): void
    {
        $retailer = Retailer::create(['code' => 'R1', 'shop_name' => 'Janata Store', 'phone' => '01700000001', 'credit_limit' => '0', 'opening_due' => '0', 'is_active' => true]);
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Square Ltd', 'phone' => '01700000002', 'opening_due' => '0', 'is_active' => true]);
        $staff = app(StaffService::class)->create(new StaffData('Karim Uddin', '20000'), $this->boss);
        $category = ExpenseCategory::where('is_active', true)->firstOrFail();
        foreach (['2026-12-10', '2026-12-20'] as $i => $day) {
            foreach (['active', 'reversed'] as $j => $status) {
                $common = ['amount' => '300', 'account_id' => $this->cash->id, 'paid_on' => $day, 'status' => $status, 'created_by' => $this->boss->id];
                Payment::create($common + ['payment_no' => "PAY-$i$j", 'retailer_id' => $retailer->id]);
                SupplierPayment::create(['amount' => '120'] + $common + ['payment_no' => "SPAY-$i$j", 'supplier_id' => $supplier->id]);
            }
            app(TransferService::class)->create(['from_account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '50', 'transfer_date' => $day], $this->boss);
            $expense = fn () => app(ExpenseService::class)->create(new ExpenseData($category->id, $this->cash->id, '40', $day), $this->boss)->expense;
            $expense();
            app(ExpenseService::class)->void($expense(), 'x', $this->boss);
            $income = fn () => app(OtherIncomeService::class)->create(new IncomeData('Cartons', $this->cash->id, '25.50', $day), $this->boss);
            $income();
            app(OtherIncomeService::class)->void($income(), 'x', $this->boss);
            app(OwnerMoneyService::class)->create(new OwnerData('capital', $this->cash->id, '500', $day), $this->boss);
            app(OwnerMoneyService::class)->create(new OwnerData('withdrawal', $this->cash->id, '200', $day), $this->boss);
            $salary = fn (string $type) => app(SalaryService::class)->pay(new SalaryData($staff->id, $type, '2026-12', '150', $type === 'deduction' ? null : $this->cash->id, $day), $this->boss)->payment;
            $salary('salary');
            $salary('deduction');
            app(SalaryService::class)->reverse($salary('bonus'), 'x', $this->boss);
        }
    }

    private function book(string $from = '2026-12-20', string $to = '2026-12-20', bool $void = false, ?User $by = null): CashBookResult
    {
        return app(CashBookService::class)->forAccount($this->cash->id, Carbon::parse($from), Carbon::parse($to), $by ?? $this->boss, $void);
    }

    private function balance(?string $until = null): string
    {
        return app(AccountBalance::class)->for([$this->cash->id], $until ? Carbon::parse($until) : null)[$this->cash->id]['balance'];
    }

    // 1, 3
    public function test_the_book_always_agrees_with_the_account_balance(): void
    {
        $this->everySource(); // each day: in 300 + 50 + 25.50 + 500, out 120 + 40 + 200 + 150
        $book = $this->book();
        $this->assertSame(['1365.50', '875.50', '510.00', '1731.00'], [$book->opening, $book->totalIn, $book->totalOut, $book->closing]);
        $this->assertSame([$this->balance('2026-12-19'), $this->balance()], [$book->opening, $book->closing]);
        $this->assertSame($book->closing, $book->rows[count($book->rows) - 1]['running']);

        $whole = $this->book('2026-12-01', '2026-12-20');
        $this->assertSame(['1000.00', '1751.00', '1020.00', '1731.00'], [$whole->opening, $whole->totalIn, $whole->totalOut, $whole->closing]);
        $quiet = $this->book('2026-12-15', '2026-12-16');
        $this->assertSame(['1365.50', '0.00', '1365.50', []], [$quiet->opening, $quiet->totalIn, $quiet->closing, $quiet->rows]);
    }

    // 2
    public function test_rows_are_in_order_and_void_rows_only_show_on_request(): void
    {
        $this->everySource();
        $plain = $this->book('2026-12-01', '2026-12-20');
        $this->assertCount(16, $plain->rows);
        $this->assertSame([], array_filter($plain->rows, fn ($r) => $r['entry']->isVoid));
        $days = array_map(fn ($r) => $r['entry']->date->toDateString(), $plain->rows);
        $this->assertSame(collect($days)->sort()->values()->all(), $days);

        $all = $this->book('2026-12-01', '2026-12-20', true);
        $this->assertCount(26, $all->rows);
        $this->assertSame([$plain->totalIn, $plain->totalOut, $plain->closing], [$all->totalIn, $all->totalOut, $all->closing]);
        $this->assertSame([null], array_values(array_unique(array_map(fn ($r) => $r['running'], array_filter($all->rows, fn ($r) => $r['entry']->isVoid)))));
    }

    public function test_same_day_rows_follow_the_time_they_were_entered(): void
    {
        $income = fn (string $title) => app(OtherIncomeService::class)->create(new IncomeData($title, $this->cash->id, '1', '2026-12-20'), $this->boss);
        $income('First');
        Carbon::setTestNow('2026-12-20 11:00:00');
        app(OwnerMoneyService::class)->create(new OwnerData('withdrawal', $this->cash->id, '5', '2026-12-20'), $this->boss);
        Carbon::setTestNow('2026-12-20 12:00:00');
        $income('Last');
        $this->assertSame(['other_income', 'owner_transaction', 'other_income'], array_map(fn ($r) => $r['entry']->sourceType, $this->book()->rows));
    }

    // 4, 5
    public function test_rows_link_to_their_source_and_hide_salary_names(): void
    {
        $this->everySource();
        foreach ($this->book(void: true)->rows as $row) {
            $this->assertNotNull($row['entry']->url, $row['entry']->sourceType);
            $this->get($row['entry']->url)->assertOk();
        }
        $this->get('/cash-book')->assertSee('Karim Uddin')->assertSee('Janata Store')->assertSee('Square Ltd')->assertSee('href="/staff/', false);
        $viewer = $this->userWith(['account.view']);
        foreach (['/cash-book', '/accounts/'.$this->cash->id, '/cash-book/print?account='.$this->cash->id.'&from=2026-12-20&to=2026-12-20'] as $url) {
            $this->actingAs($viewer)->get($url)->assertOk()->assertDontSee('Karim Uddin')->assertDontSee('SAL-')->assertDontSee('href="/staff/', false)->assertSee('Salary');
        }
    }

    // 6, 7, 8
    public function test_a_count_is_saved_once_and_changes_no_balance(): void
    {
        $svc = app(CashCountService::class);
        $before = $this->balance();
        $this->assertSame('0.00', (string) $svc->record($this->cash->id, '2026-12-20', '1000', null, $this->boss)->difference);
        $this->assertSame(0, AuditLog::where('action', 'cash.difference')->count());

        $fields = function (callable $work): array {
            try {
                $work();
            } catch (ValidationException $e) {
                return array_keys($e->errors());
            }
            $this->fail('validation error expected');
        };
        $this->assertSame(['note'], $fields(fn () => $svc->record($this->cash->id, '2026-12-19', '990.50', ' ', $this->boss)));
        $this->assertSame(['date'], $fields(fn () => $svc->record($this->cash->id, '2026-12-21', '1000', null, $this->boss)));
        $this->assertSame(['accountId', 'counted'], $fields(fn () => $svc->record(999, '2026-12-19', '-5', null, $this->boss)));
        $this->assertSame('-9.50', (string) $svc->record($this->cash->id, '2026-12-19', '990.50', 'Change given', $this->boss)->difference);
        $log = AuditLog::where('action', 'cash.difference')->sole();
        $this->assertSame(['1000.00', '990.50', '-9.50', 'Change given'], [$log->new_values['system'], $log->new_values['counted'], $log->new_values['difference'], $log->reason]);
        $this->assertSame($before, $this->balance());
        $this->assertSame(2, CashCount::count());

        $this->expectException(CashCountException::class);
        $svc->record($this->cash->id, '2026-12-20', '1000', null, $this->boss);
    }

    public function test_an_audit_failure_rolls_the_count_back(): void
    {
        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('record')->andThrow(new RuntimeException('down'));
        $this->app->instance(AuditService::class, $audit);
        try {
            app(CashCountService::class)->record($this->cash->id, '2026-12-20', '1', 'x', $this->boss);
            $this->fail('failure expected');
        } catch (RuntimeException) {
        }
        $this->assertSame(0, CashCount::count());
    }

    // 9
    public function test_counts_are_permanent(): void
    {
        $count = app(CashCountService::class)->record($this->cash->id, '2026-12-20', '1000', null, $this->boss);
        foreach ([fn () => $count->update(['note' => 'x']), fn () => $count->delete(), fn () => CashCount::query()->delete()] as $write) {
            try {
                $write();
                $this->fail('write must be refused');
            } catch (LogicException) {
            }
        }
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'cash-')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    // 10
    public function test_every_registered_source_lists_rows_that_match_its_totals(): void
    {
        $this->everySource();
        $sources = app(AccountBalanceSourceRegistry::class)->all();
        $this->assertCount(7, $sources);
        foreach ($sources as $source) {
            $sum = ['in' => '0.00', 'out' => '0.00'];
            $rows = 0;
            foreach ($source->entries([$this->cash->id], Carbon::parse('2026-01-01'), today()) as $e) {
                $rows++;
                if (! $e->isVoid) {
                    $sum = ['in' => bcadd($sum['in'], $e->in, 2), 'out' => bcadd($sum['out'], $e->out, 2)];
                }
            }
            $this->assertGreaterThan(0, $rows, $source::class);
            $this->assertSame($source->totals([$this->cash->id])[$this->cash->id], $sum, $source::class);
        }
    }

    // 11
    public function test_five_thousand_rows_load_quickly_and_are_paginated(): void
    {
        $retailer = Retailer::create(['code' => 'R1', 'shop_name' => 'Janata', 'phone' => '01700000001', 'credit_limit' => '0', 'opening_due' => '0', 'is_active' => true]);
        $rows = array_map(fn ($i) => ['payment_no' => "P$i", 'retailer_id' => $retailer->id, 'amount' => '1', 'account_id' => $this->cash->id, 'paid_on' => '2026-12-'.str_pad((string) (1 + $i % 20), 2, '0', STR_PAD_LEFT), 'status' => 'active', 'created_by' => $this->boss->id, 'created_at' => now(), 'updated_at' => now()], range(1, 5000));
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('payments')->insert($chunk);
        }
        $start = microtime(true);
        $page = Livewire::withQueryParams(['from' => '2026-12-01', 'to' => '2026-12-20'])->test(Index::class);
        $this->assertLessThan(1.0, microtime(true) - $start);
        $this->assertSame(100, substr_count($page->html(), 'wire:key="cb-'));
        $page->assertSee('6,000.00');
    }

    // 12
    public function test_the_print_matches_the_screen_and_uses_the_a4_profile(): void
    {
        $this->everySource();
        app(CashCountService::class)->record($this->cash->id, '2026-12-20', '1700', 'Short by 31', $this->boss);
        $profile = PrinterProfile::create(['name' => 'Office', 'paper' => 'a4', 'font_size_pt' => 13, 'margin_mm' => 17, 'visible_fields' => [], 'is_default' => false, 'copies' => 1, 'show_logo' => false]);
        $url = '/cash-book/print?account='.$this->cash->id.'&from=2026-12-20&to=2026-12-20';
        $print = $this->get($url.'&profile='.$profile->id)->assertOk()->assertSee('margin:17mm', false)->assertSee('font:13pt', false)->assertSee('Short by 31');
        foreach (['1,365.50', '875.50', '510.00', '1,731.00'] as $figure) {
            $print->assertSee($figure);
            $this->get('/cash-book')->assertSee($figure);
        }
        $this->get('/cash-book/print?account='.$this->cash->id.'&from=2026-12-20&to=2026-12-01')->assertRedirect();
    }

    // 13
    public function test_permissions(): void
    {
        $viewer = $this->userWith(['account.view']);
        $counter = $this->userWith(['account.cash_count']);
        $this->actingAs($viewer)->get('/cash-book')->assertOk()->assertDontSee('/cash-count', false);
        $this->get('/cash-count')->assertForbidden();
        $this->actingAs($counter)->get('/cash-count')->assertOk()->assertDontSee('href="/cash-book', false);
        $this->get('/cash-book')->assertForbidden();
        $this->get('/cash-book/print?account=1&from=2026-12-20&to=2026-12-20')->assertForbidden();
    }

    public function test_screens(): void
    {
        $this->everySource();
        Livewire::test(Index::class)->assertSee('1,731.00')->assertDontSee(__('cash_book.fields.void').'</span>', false)->set('showVoid', true)->assertSee('PAY-11')
            ->set('from', '2026-12-21')->assertSee(__('cash_book.errors.range_invalid'))
            ->set('from', '')->assertSee(__('cash_book.errors.date_invalid'))->assertDontSee(__('cash_book.errors.range_invalid'));
        Livewire::test(Count::class)->assertSee('1,731.00')->set('counted', '১,৭৩০')->assertSee(__('cash_book.difference.short'))
            ->call('save')->assertHasErrors('note')->set('note', 'Tea')->call('save')->assertHasNoErrors()->assertSee('Tea')
            ->set('counted', '1731')->assertSee(__('cash_book.difference.match'))->call('save')->assertHasErrors('form')
            ->set('dateFrom', '2026-12-21')->assertSee(__('cash_book.empty.counts'));
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/cash_book.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
