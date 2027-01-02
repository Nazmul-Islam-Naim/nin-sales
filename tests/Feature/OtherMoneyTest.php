<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\OtherMoney\IncomeData;
use App\Domain\OtherMoney\IncomeQuery;
use App\Domain\OtherMoney\OtherIncomeService;
use App\Domain\OtherMoney\OtherMoneyRuleException;
use App\Domain\OtherMoney\OwnerData;
use App\Domain\OtherMoney\OwnerMoneyResult;
use App\Domain\OtherMoney\OwnerMoneyService;
use App\Livewire\OtherMoney\Income;
use App\Livewire\OtherMoney\Owner;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\OtherIncome;
use App\Models\OwnerTransaction;
use App\Models\Permission;
use App\Models\Role;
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
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

// spec: 021-other-income-and-owner-money
class OtherMoneyTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->boss = $this->userWith(['income.manage', 'owner.manage']);
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        $this->cash->update(['opening_balance' => '1000']);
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

    private function income(string $amount = '100', string $date = '2026-12-20', ?string $token = null, string $title = 'Cartons', ?User $by = null): OtherIncome
    {
        return app(OtherIncomeService::class)->create(new IncomeData($title, $this->cash->id, $amount, $date, null, $token), $by ?? $this->boss);
    }

    private function owner(string $type = 'capital', string $amount = '100', string $date = '2026-12-20', ?string $token = null, ?User $by = null): OwnerMoneyResult
    {
        return app(OwnerMoneyService::class)->create(new OwnerData($type, $this->cash->id, $amount, $date, null, $token), $by ?? $this->boss);
    }

    private function balance(): string
    {
        return app(AccountBalance::class)->for([$this->cash->id])[$this->cash->id]['balance'];
    }

    /** @param class-string<\Throwable> $class */
    private function throws(string $class, callable $work): \Throwable
    {
        try {
            $work();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);

            return $e;
        }
        $this->fail("$class expected");
    }

    // 1, 2
    public function test_entries_get_gapless_numbers_move_the_balance_and_are_audited(): void
    {
        $this->assertSame(['INC-000001', 'INC-000002'], [$this->income('100.50')->income_no, $this->income('10')->income_no]);
        $this->assertSame('1110.50', $this->balance());
        $this->assertSame('OWN-000001', $this->owner('capital', '500')->transaction->txn_no);
        $this->assertSame('1610.50', $this->balance());
        $this->owner('withdrawal', '300');
        $this->assertSame('1310.50', $this->balance());
        $this->assertSame(['income.created' => 2, 'owner.capital' => 1, 'owner.withdrawal' => 1], AuditLog::whereIn('action', ['income.created', 'owner.capital', 'owner.withdrawal'])->orderBy('action')->get()->countBy('action')->all());
        $log = AuditLog::where('action', 'owner.withdrawal')->sole();
        $this->assertSame([$this->cash->id, '300.00'], [$log->new_values['account_id'], $log->new_values['amount']]);
    }

    // 3
    #[DataProvider('bad')]
    public function test_bad_values_are_rejected(string $field, string $amount, string $date, bool $active = true): void
    {
        $this->cash->update(['is_active' => $active]);
        foreach ([fn () => $this->income($amount, $date), fn () => $this->owner('capital', $amount, $date)] as $work) {
            $this->assertSame([$field], array_keys($this->throws(ValidationException::class, $work)->errors()));
        }
        $this->assertSame(0, OtherIncome::count() + OwnerTransaction::count());
    }

    /** @return array<string, array<int, mixed>> */
    public static function bad(): array
    {
        return [
            'zero' => ['amount', '0', '2026-12-20'], 'negative' => ['amount', '-5', '2026-12-20'], 'three decimals' => ['amount', '1.234', '2026-12-20'],
            'future' => ['date', '5', '2026-12-21'], 'no date' => ['date', '5', ''], 'inactive account' => ['accountId', '5', '2026-12-20', false],
        ];
    }

    public function test_title_and_type_are_required(): void
    {
        $this->assertArrayHasKey('title', $this->throws(ValidationException::class, fn () => $this->income(title: ' '))->errors());
        $this->assertArrayHasKey('type', $this->throws(ValidationException::class, fn () => $this->owner('gift'))->errors());
    }

    // 4
    public function test_a_withdrawal_above_the_balance_warns_and_saves(): void
    {
        $this->assertFalse($this->owner('withdrawal', '1000')->lowBalance);
        $this->assertTrue($this->owner('withdrawal', '0.01')->lowBalance);
        $this->assertSame('-0.01', $this->balance());
        $this->assertFalse($this->owner('capital', '5000')->lowBalance);
    }

    // 5
    public function test_void_restores_the_balance_once_and_needs_a_reason(): void
    {
        $income = $this->income();
        $txn = $this->owner('withdrawal', '300')->transaction;
        $voidIncome = fn (string $reason) => app(OtherIncomeService::class)->void($income, $reason, $this->boss);
        $voidOwner = fn (string $reason) => app(OwnerMoneyService::class)->void($txn, $reason, $this->boss);
        foreach ([$voidIncome, $voidOwner] as $void) {
            $this->throws(ValidationException::class, fn () => $void(' '));
            $this->assertSame('void', $void('typo')->status);
            $this->throws(OtherMoneyRuleException::class, fn () => $void('again'));
        }
        $this->assertSame('1000.00', $this->balance());
        $this->assertSame(['typo', 'typo'], AuditLog::whereIn('action', ['income.voided', 'owner.voided'])->pluck('reason')->all());
    }

    // 6
    public function test_no_edit_or_delete_exists(): void
    {
        foreach ([OtherIncomeService::class, OwnerMoneyService::class] as $class) {
            $names = array_map(fn ($m) => $m->name, (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC));
            $this->assertSame([], preg_grep('/update|delete|edit/i', $names));
        }
        foreach (Route::getRoutes() as $route) {
            if (preg_match('#^(other-income|owner-money)#', $route->uri())) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    // 7
    public function test_income_total_ignores_void_rows_and_owner_money(): void
    {
        $this->income('100');
        $this->income('40', '2026-11-30');
        app(OtherIncomeService::class)->void($this->income('7'), 'x', $this->boss);
        $this->owner('capital', '5000');
        $this->owner('withdrawal', '900');
        $this->assertSame('100.00', app(IncomeQuery::class)->total('2026-12-01', '2026-12-31'));
    }

    // 8
    public function test_each_ledger_has_its_own_permission(): void
    {
        $incomeOnly = $this->userWith(['income.manage']);
        $ownerOnly = $this->userWith(['owner.manage']);
        $this->actingAs($incomeOnly)->get('/other-income')->assertOk()->assertSee('href="/other-income"', false)->assertDontSee('href="/owner-money"', false);
        $this->get('/owner-money')->assertForbidden();
        $this->actingAs($ownerOnly)->get('/owner-money')->assertOk()->assertDontSee('href="/other-income"', false);
        $this->get('/other-income')->assertForbidden();
        $this->throws(AuthorizationException::class, fn () => $this->owner(by: $incomeOnly));
        $this->throws(AuthorizationException::class, fn () => $this->income(by: $ownerOnly));

        $can = function (string $role, string $key): bool {
            $u = User::factory()->create();
            $u->roles()->attach(Role::where('name', $role)->sole());
            Permissions::flush();

            return Gate::forUser($u)->allows($key);
        };
        $this->assertSame([true, true, false, false], [$can('Accountant', 'income.manage'), $can('Accountant', 'owner.manage'), $can('Manager', 'income.manage'), $can('Manager', 'owner.manage')]);
    }

    // 9
    public function test_an_audit_failure_rolls_everything_back(): void
    {
        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('record')->andThrow(new RuntimeException('down'));
        $this->app->instance(AuditService::class, $audit);
        $this->throws(RuntimeException::class, fn () => $this->income());
        $this->throws(RuntimeException::class, fn () => $this->owner());
        $this->assertSame(0, OtherIncome::count() + OwnerTransaction::count());
        $this->app->forgetInstance(AuditService::class);
        $this->assertSame('INC-000001', $this->income()->income_no);
    }

    // 10
    public function test_the_same_token_creates_one_record(): void
    {
        $this->assertSame($this->income(token: 'a')->id, $this->income(token: 'a')->id);
        $this->assertSame($this->owner(token: 'b')->transaction->id, $this->owner(token: 'b')->transaction->id);
        $this->assertSame(2, OtherIncome::count() + OwnerTransaction::count());
    }

    public function test_cash_entries_carry_direction_and_void_state(): void
    {
        $this->income('10');
        $this->owner('capital', '20');
        app(OwnerMoneyService::class)->void($this->owner('withdrawal', '30')->transaction, 'x', $this->boss);
        $found = [];
        foreach (app(AccountBalanceSourceRegistry::class)->all() as $source) {
            foreach ($source->entries([$this->cash->id], today(), today()) as $e) {
                $found[] = [$e->sourceType, $e->in, $e->out, $e->isVoid];
            }
        }
        $this->assertSame([['other_income', '10.00', '0.00', false], ['owner_transaction', '20.00', '0.00', false], ['owner_transaction', '0.00', '30.00', true]], $found);
    }

    public function test_income_screen(): void
    {
        $page = Livewire::test(Income::class)->call('openAdd')->assertSet('accountId', (string) $this->cash->id)->call('save')->assertHasErrors(['title', 'amount'])
            ->set('title', 'Old cartons')->assertHasNoErrors('title')->set('amount', '১২৫.৫০')->set('date', '2026-10-01')->assertSee(__('other_money.warnings.old_date'))
            ->call('save')->assertHasNoErrors()->assertSee('INC-000001')->call('save');
        $this->assertSame('125.50', (string) OtherIncome::sole()->amount);
        $page->call('openVoid', 1)->call('confirmVoid')->assertHasErrors('reason')->set('reason', 'Wrong day')->call('confirmVoid')->assertSee('Wrong day');
        $page->set('status', 'active')->assertDontSee('INC-000001')->set('status', 'void')->assertSee('INC-000001');
    }

    public function test_owner_screen(): void
    {
        $page = Livewire::test(Owner::class)->call('openAdd')->set('amount', '1500')->assertDontSee(__('other_money.warnings.low_balance'))
            ->call('save')->assertHasErrors('type')->set('type', 'withdrawal')->assertSee(__('other_money.warnings.low_balance'))->call('save')->assertHasNoErrors()->assertSee('OWN-000001');
        $page->call('openAdd')->set('type', 'capital')->set('amount', '700')->assertDontSee(__('other_money.warnings.low_balance'))->call('save');
        $this->assertSame(['capital' => '700.00', 'withdrawal' => '1500.00'], app(OwnerMoneyService::class)->totals([], $this->boss));
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/other_money.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
