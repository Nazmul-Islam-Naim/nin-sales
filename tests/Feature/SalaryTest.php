<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Salary\SalaryData;
use App\Domain\Salary\SalaryQuery;
use App\Domain\Salary\SalaryResult;
use App\Domain\Salary\SalaryRuleException;
use App\Domain\Salary\SalaryService;
use App\Domain\Salary\StaffData;
use App\Domain\Salary\StaffService;
use App\Livewire\Audit\Activity;
use App\Livewire\Salary\Entry;
use App\Livewire\Salary\History;
use App\Livewire\Salary\StaffForm;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalaryPayment;
use App\Models\Staff;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

// spec: 022-staff-and-salary
class SalaryTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    private Staff $karim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->boss = $this->userWith(['salary.view', 'salary.manage', 'salary.pay']);
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        $this->cash->update(['opening_balance' => '50000']);
        $this->karim = app(StaffService::class)->create(new StaffData('Karim', '20000', '01711000000', 'Salesman'), $this->boss);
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

    /** @param array<string, mixed> $with */
    private function pay(string $type = 'salary', string $amount = '15000', array $with = [], ?User $by = null): SalaryResult
    {
        return app(SalaryService::class)->pay(new SalaryData(...$with + [
            'staffId' => $this->karim->id, 'type' => $type, 'month' => '2026-12', 'amount' => $amount,
            'accountId' => $type === 'deduction' ? null : $this->cash->id, 'paidOn' => '2026-12-20',
        ]), $by ?? $this->boss);
    }

    private function balance(): string
    {
        return app(AccountBalance::class)->for([$this->cash->id])[$this->cash->id]['balance'];
    }

    private function cost(): string
    {
        return app(SalaryQuery::class)->costTotal('2026-12-01', '2026-12-31');
    }

    /** @return list<string> the fields in error */
    private function invalid(callable $work): array
    {
        try {
            $work();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }
        $this->fail('validation error expected');
    }

    // 1
    public function test_the_documented_example_costs_exactly_the_cash_paid(): void
    {
        $this->assertSame('SAL-000001', $this->pay('advance', '5000')->payment->entry_no);
        $this->pay('salary', '15000');
        $this->assertSame('SAL-000003', $this->pay('deduction', '5000')->payment->entry_no);
        $this->assertSame(['30000.00', '20000.00'], [$this->balance(), $this->cost()]);
        $this->assertSame(
            ['monthly' => '20000.00', 'salary' => '15000.00', 'advance' => '5000.00', 'bonus' => '0.00', 'deduction' => '5000.00', 'remaining' => '0.00'],
            app(SalaryQuery::class)->monthSummary($this->karim, '2026-12', $this->boss),
        );
        $this->pay('bonus', '1000', ['paidOn' => '2026-11-30']);
        $this->assertSame(['29000.00', '20000.00'], [$this->balance(), $this->cost()]);
        $this->assertSame(4, AuditLog::where('action', 'salary.paid')->count());
    }

    // 2, 3
    public function test_bad_entries_are_rejected(): void
    {
        $this->assertSame(['accountId'], $this->invalid(fn () => $this->pay('deduction', '5', ['accountId' => $this->cash->id])));
        foreach (['salary', 'advance', 'bonus'] as $type) {
            $this->assertSame(['accountId'], $this->invalid(fn () => $this->pay($type, '5', ['accountId' => null])));
        }
        $this->assertSame(['amount'], $this->invalid(fn () => $this->pay('salary', '0')));
        $this->assertSame(['amount'], $this->invalid(fn () => $this->pay('salary', '-1')));
        $this->assertSame(['type', 'month'], $this->invalid(fn () => $this->pay('gift', '5', ['month' => '2026-13'])));
        $this->assertSame(['date'], $this->invalid(fn () => $this->pay('salary', '5', ['paidOn' => '2026-12-21'])));
        $this->cash->update(['is_active' => false]);
        $this->karim->update(['is_active' => false]);
        $this->assertSame(['staffId', 'accountId'], $this->invalid(fn () => $this->pay()));
        $this->assertSame(0, SalaryPayment::count());
    }

    // 4
    public function test_reversal_restores_money_and_cost_once(): void
    {
        $salary = $this->pay()->payment;
        $deduction = $this->pay('deduction', '500')->payment;
        $svc = app(SalaryService::class);
        $this->assertSame(['reason'], $this->invalid(fn () => $svc->reverse($salary, ' ', $this->boss)));
        $svc->reverse($deduction, 'typo', $this->boss);
        $this->assertSame(['35000.00', '15000.00'], [$this->balance(), $this->cost()]);
        $svc->reverse($salary, 'typo', $this->boss);
        $this->assertSame(['50000.00', '0.00'], [$this->balance(), $this->cost()]);
        $this->assertSame(2, AuditLog::where('action', 'salary.reversed')->where('reason', 'typo')->count());
        $this->expectException(SalaryRuleException::class);
        $svc->reverse($salary, 'again', $this->boss);
    }

    // 5
    public function test_entries_have_no_edit_or_delete(): void
    {
        $names = array_map(fn ($m) => $m->name, (new ReflectionClass(SalaryService::class))->getMethods(ReflectionMethod::IS_PUBLIC));
        $this->assertSame([], preg_grep('/update|delete|edit/i', $names));
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'staff')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    // 6
    public function test_a_salary_change_is_audited_and_keeps_history(): void
    {
        $paid = $this->pay()->payment;
        $svc = app(StaffService::class);
        $svc->update($this->karim, new StaffData('Karim Uddin', '20000'), $this->boss);
        $this->assertSame(0, AuditLog::where('action', 'salary.changed')->count());
        $svc->update($this->karim, new StaffData('Karim Uddin', '22000'), $this->boss);
        $log = AuditLog::where('action', 'salary.changed')->sole();
        $this->assertSame([['monthly_salary' => '20000.00'], ['monthly_salary' => '22000.00']], [$log->old_values, $log->new_values]);
        $this->assertSame('15000.00', (string) $paid->fresh()->amount);
    }

    // 7
    public function test_warnings_do_not_block(): void
    {
        $first = $this->pay('salary', '10000');
        $this->assertSame([false, false], [$first->secondSalaryThisMonth, $first->lowBalance]);
        $this->assertFalse($this->pay('advance', '100')->secondSalaryThisMonth);
        $second = $this->pay('salary', '60000');
        $this->assertSame([true, true], [$second->secondSalaryThisMonth, $second->lowBalance]);
        $this->assertFalse($this->pay('salary', '5', ['month' => '2026-11'])->secondSalaryThisMonth);
        $this->assertSame(4, SalaryPayment::count());
    }

    // 8
    public function test_staff_with_entries_can_only_be_deactivated(): void
    {
        $svc = app(StaffService::class);
        $unpaid = $svc->create(new StaffData('Temp', '100'), $this->boss);
        $svc->delete($unpaid, $this->boss);
        $this->assertSoftDeleted($unpaid);
        $this->pay();
        try {
            $svc->delete($this->karim, $this->boss);
            $this->fail('delete must be refused');
        } catch (SalaryRuleException $e) {
            $this->assertSame('salary.errors.has_entries', $e->getMessage());
        }
        $this->assertTrue($svc->picker()->has($this->karim->id));
        $svc->update($this->karim, new StaffData('Karim', '20000', isActive: false), $this->boss);
        $this->assertFalse($svc->picker()->has($this->karim->id));
    }

    // 9
    public function test_a_login_links_to_one_staff_record(): void
    {
        $svc = app(StaffService::class);
        $login = User::factory()->create();
        $a = $svc->create(new StaffData('A', '100', userId: $login->id), $this->boss);
        $this->assertSame(['userId'], $this->invalid(fn () => $svc->create(new StaffData('B', '100', userId: $login->id), $this->boss)));
        $svc->update($a, new StaffData('A2', '100', userId: $login->id), $this->boss);
        $this->assertFalse($svc->linkableUsers()->has($login->id));
        $this->assertTrue($svc->linkableUsers($a->id)->has($login->id));
        $svc->delete($a, $this->boss);
        $this->assertSame($login->id, $svc->create(new StaffData('B', '100', userId: $login->id), $this->boss)->user_id);
    }

    // 10
    public function test_salary_stays_hidden_without_its_permissions(): void
    {
        $this->pay('salary', '15432.10');
        $manager = User::factory()->create();
        $manager->roles()->attach(Role::where('name', 'Manager')->sole());
        Permissions::flush();
        $urls = ['/staff', '/staff/create', '/staff/pay', '/staff/'.$this->karim->id, '/staff/'.$this->karim->id.'/edit'];
        foreach ($urls as $url) {
            $this->actingAs($manager)->get($url)->assertForbidden();
        }
        foreach (['/', '/expenses', '/accounts', '/users'] as $url) {
            $html = (string) $this->get($url)->getContent();
            $this->assertStringNotContainsString('href="/staff"', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/15,432|15432\.10|monthly_salary|20,?000\.00/', $html, $url);
        }
        $allowed = fn (string $role) => tap(User::factory()->create(), fn ($u) => $u->roles()->attach(Role::where('name', $role)->sole()));
        $accountant = $allowed('Accountant');
        $sales = $allowed('Sales');
        Permissions::flush();
        $this->assertSame([true, false], [Gate::forUser($accountant)->allows('salary.view'), Gate::forUser($sales)->allows('salary.view')]);

        // paying alone does not reveal the salary
        $payer = $this->userWith(['salary.pay']);
        Livewire::actingAs($payer)->test(Entry::class)->set('staffId', (string) $this->karim->id)->assertDontSee('20,000')->assertDontSee('15,432');
        foreach ([fn () => app(SalaryQuery::class)->history($this->karim, $payer), fn () => app(StaffService::class)->create(new StaffData('X', '1'), $payer), fn () => $this->pay(by: $manager)] as $work) {
            try {
                $work();
                $this->fail('403 expected');
            } catch (AuthorizationException) {
            }
        }
    }

    // 11
    public function test_an_audit_failure_rolls_back_and_a_double_click_saves_once(): void
    {
        $this->assertSame($this->pay(with: ['token' => 'a'])->payment->id, $this->pay(with: ['token' => 'a'])->payment->id);
        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('record')->andThrow(new RuntimeException('down'));
        $this->app->instance(AuditService::class, $audit);
        foreach ([fn () => $this->pay(), fn () => app(StaffService::class)->update($this->karim, new StaffData('Karim', '1'), $this->boss)] as $work) {
            try {
                $work();
                $this->fail('failure expected');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame([1, '20000.00'], [SalaryPayment::count(), (string) $this->karim->fresh()->monthly_salary]);
    }

    public function test_screens(): void
    {
        Livewire::test(StaffForm::class)->call('save')->assertHasErrors(['name', 'monthlySalary'])
            ->set('name', 'Rahim')->assertHasNoErrors('name')->set('monthlySalary', '১২,০০০')->call('save')->assertRedirect('/staff');
        $this->get('/staff?search=Rahim')->assertSee('Rahim')->assertDontSee('Karim');

        Livewire::withQueryParams(['staff' => (string) $this->karim->id])->test(Entry::class)->assertSee(__('salary.title.summary'))->set('amount', '60000')->assertSee(__('salary.warnings.low_balance'))
            ->set('type', 'deduction')->assertDontSee(__('salary.warnings.low_balance'))->assertDontSee('name="accountId"', false)->set('amount', '500')->call('save')->assertHasNoErrors()->assertSee('SAL-000001')
            ->call('save')->assertHasErrors('amount')
            ->set('type', 'salary')->set('amount', '19500')->call('save')->assertSee(__('salary.warnings.second_salary'));
        $this->assertSame(2, SalaryPayment::count());

        Livewire::test(History::class, ['staff' => (string) $this->karim->id])->assertSee('SAL-000002')->call('openReverse', 2)->call('confirmReverse')->assertHasErrors('reason')
            ->set('reason', 'Wrong person')->call('confirmReverse')->assertSee('Wrong person')->assertSet('reverseId', 0);
        $viewer = $this->userWith(['salary.view']);
        Livewire::actingAs($viewer)->test(History::class, ['staff' => (string) $this->karim->id])->assertDontSee('openReverse', false)->call('openReverse', 1)->assertForbidden();
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/salary.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }

    public function test_the_audit_log_hides_salary_entries_from_readers_without_salary_view(): void
    {
        app(SalaryService::class)->pay(new SalaryData($this->karim->id, 'salary', '2026-12', '15321', $this->cash->id, '2026-12-20'), $this->boss);
        app(StaffService::class)->update($this->karim, new StaffData('Karim', '21987', '01711000000', 'Salesman'), $this->boss);
        $manager = User::factory()->create(); // the default Manager reads the audit log but has no salary.*
        $manager->roles()->sync([Role::where('name', 'Manager')->value('id')]);

        foreach ([[], ['action' => 'salary.*'], ['action' => 'salary.paid'], ['entity_type' => 'salary_payment']] as $filters) {
            Livewire::withQueryParams($filters)->actingAs($manager)->test(Activity::class)->assertOk()
                ->assertDontSee('15321')->assertDontSee('21987')->assertDontSee('SAL-000001')->assertDontSee('salary.paid', false)->assertDontSee('salary_payment"', false);
        }
        Livewire::withQueryParams([])->actingAs($this->userWith(['audit.view', 'salary.view']))->test(Activity::class)->assertSee('15321')->assertSee('21987')->assertSee('SAL-000001');
    }
}
