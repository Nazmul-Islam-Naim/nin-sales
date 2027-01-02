<?php

namespace Tests\Feature;

use App\Domain\Expenses\ExpenseRuleException;
use App\Domain\Expenses\ExpenseService;
use App\Domain\Expenses\RecurringExpenseData;
use App\Domain\Expenses\RecurringExpenseQuery;
use App\Domain\Expenses\RecurringExpenseService;
use App\Livewire\Expenses\Recurring;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\RecurringExpense;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

// spec: 020-recurring-expense
class RecurringExpensesTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private Account $cash;

    private ExpenseCategory $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Storage::fake('local');
        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->boss = $this->userWith(['expense.view', 'expense.create', 'expense.void', 'expense.manage']);
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        $this->rent = ExpenseCategory::where('name_en', 'Shop rent')->firstOrFail();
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

    private function svc(): RecurringExpenseService
    {
        return app(RecurringExpenseService::class);
    }

    private function data(string $title = 'Shop rent', int $day = 5, string $amount = '15000', ?int $category = null, ?int $account = null): RecurringExpenseData
    {
        return new RecurringExpenseData($title, $category ?? $this->rent->id, $account ?? $this->cash->id, $amount, $day);
    }

    private function item(string $title = 'Shop rent', int $day = 5): RecurringExpense
    {
        return $this->svc()->create($this->data($title, $day), $this->boss);
    }

    /** @return array<string, int> title => days overdue */
    private function dueOn(string $date): array
    {
        return app(RecurringExpenseQuery::class)->due(Carbon::parse($date))->mapWithKeys(fn ($d) => [$d->item->title => $d->daysOverdue])->all();
    }

    private function refused(string $key, callable $work): void
    {
        try {
            $work();
        } catch (ExpenseRuleException $e) {
            $this->assertSame($key, $e->getMessage());

            return;
        }
        $this->fail("$key expected");
    }

    // 1, 2, 11
    public function test_due_follows_the_day_and_the_current_month_only(): void
    {
        $this->item('Rent', 5);
        $this->item('Power', 28);
        $this->assertSame([], $this->dueOn('2026-12-04'));
        $this->assertSame(['Rent' => 0], $this->dueOn('2026-12-05 23:59:59'));
        $this->assertSame(['Rent' => 26, 'Power' => 3], $this->dueOn('2026-12-31'));
        $this->assertSame(['Rent' => 24, 'Power' => 1], $this->dueOn('2028-02-29'));
        $this->assertSame(['Rent' => 23, 'Power' => 0], $this->dueOn('2027-02-28'));

        $this->svc()->pay(RecurringExpense::firstWhere('title', 'Rent'), $this->boss);
        $this->assertSame(['Power' => 3], $this->dueOn('2026-12-31'));
        $this->assertSame([], $this->dueOn('2027-01-01'));
        $this->assertSame(['Rent' => 0], $this->dueOn('2027-01-05'));
    }

    // 3, 4, 6
    public function test_pay_creates_one_linked_expense_and_leaves_the_defaults_alone(): void
    {
        $item = $this->item();
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'opening_balance' => '0', 'is_active' => true]);
        $expense = $this->svc()->pay($item, $this->boss, '15500.50', '2026-12-03', $bank->id)->expense;
        $this->assertSame([$item->id, '15500.50', '2026-12-03', $bank->id, 'Shop rent'], [$expense->recurring_expense_id, (string) $expense->amount, $expense->expense_date->toDateString(), $expense->account_id, $expense->note]);
        $item->refresh();
        $this->assertSame(['2026-12', '15000.00', $this->cash->id], [$item->last_paid_month, (string) $item->amount, $item->account_id]);

        $this->refused('expenses.errors.recurring_paid_this_month', fn () => $this->svc()->pay($item, $this->boss));
        $this->assertSame(1, Expense::count());

        // a late entry for November must not make December due again, and November is then closed too
        $this->svc()->pay($item, $this->boss, null, '2026-11-20');
        $this->assertSame('2026-12', $item->fresh()->last_paid_month);
        $this->refused('expenses.errors.recurring_paid_this_month', fn () => $this->svc()->pay($item, $this->boss, null, '2026-11-25'));
    }

    // 5
    public function test_voiding_the_expense_makes_the_month_due_again(): void
    {
        $item = $this->item();
        $this->svc()->pay($item, $this->boss, null, '2026-11-20');
        $december = $this->svc()->pay($item, $this->boss)->expense;
        app(ExpenseService::class)->void($december, 'wrong', $this->boss);
        $this->assertSame('2026-11', $item->fresh()->last_paid_month);
        $this->assertSame(['Shop rent' => 0], $this->dueOn('2026-12-05'));
        app(ExpenseService::class)->void(Expense::where('status', 'active')->sole(), 'wrong', $this->boss);
        $this->assertNull($item->fresh()->last_paid_month);
        $this->svc()->pay($item, $this->boss);
        $this->assertSame('2026-12', $item->fresh()->last_paid_month);
    }

    // 7, 12
    public function test_permissions(): void
    {
        $item = $this->item();
        $payer = $this->userWith(['expense.view', 'expense.create']);
        $works = [
            fn () => $this->svc()->create($this->data(), $payer), fn () => $this->svc()->update($item, $this->data('X'), $payer),
            fn () => $this->svc()->deactivate($item, $payer), fn () => $this->svc()->reactivate($item, $payer),
            fn () => $this->svc()->pay($item, $this->userWith(['expense.view', 'expense.manage'])),
        ];
        foreach ($works as $work) {
            try {
                $work();
                $this->fail('403 expected');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame('Shop rent', $item->fresh()->title);

        $page = Livewire::actingAs($payer)->test(Recurring::class)->assertSee('openPay', false)->assertDontSee('openEdit', false)->assertDontSee('setActive', false);
        $page->call('openEdit', $item->id)->assertForbidden();
        Livewire::actingAs($payer)->test(Recurring::class)->call('setActive', $item->id, false)->assertForbidden();
        Livewire::actingAs($payer)->test(Recurring::class)->call('openPay', $item->id)->call('pay')->assertHasNoErrors()->assertSee('EXP-000001');

        $this->actingAs($this->userWith(['expense.view']))->get('/expenses/recurring')->assertOk()->assertDontSee('openPay', false);
        $this->actingAs($this->userWith(['invoice.view']))->get('/expenses/recurring')->assertForbidden();
        $this->get('/')->assertDontSee('href="/expenses', false);
    }

    // 8
    public function test_create_and_update_are_audited_in_the_same_transaction(): void
    {
        $item = $this->item();
        $this->svc()->update($item, $this->data('Shop rent', 7), $this->boss);
        $log = AuditLog::where('action', AuditAction::RECURRING_EXPENSE_UPDATED)->sole();
        $this->assertSame([5, 7], [$log->old_values['day_of_month'], $log->new_values['day_of_month']]);
        $this->assertSame(1, AuditLog::where('action', AuditAction::RECURRING_EXPENSE_CREATED)->count());

        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('record')->andThrow(new RuntimeException('down'));
        $this->app->instance(AuditService::class, $audit);
        foreach ([fn () => $this->svc()->create($this->data('New'), $this->boss), fn () => $this->svc()->update($item, $this->data('Changed'), $this->boss)] as $work) {
            try {
                $work();
                $this->fail('audit failure expected');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(['Shop rent'], RecurringExpense::pluck('title')->all());
    }

    // 9
    public function test_inactive_items_are_not_due_and_cannot_be_paid_or_deleted(): void
    {
        $item = $this->item();
        $this->svc()->deactivate($item, $this->boss);
        $this->assertSame([], $this->dueOn('2026-12-31'));
        $this->refused('recurring.errors.inactive', fn () => $this->svc()->pay($item, $this->boss));
        $this->assertFalse(method_exists(RecurringExpenseService::class, 'delete'));
        $this->svc()->reactivate($item, $this->boss);
        $this->assertSame(['Shop rent' => 26], $this->dueOn('2026-12-31'));
    }

    // 10
    #[DataProvider('badData')]
    public function test_bad_values_are_rejected(string $field, array $with): void
    {
        $this->rent->update(['is_active' => $field !== 'categoryId']);
        $this->cash->update(['is_active' => $field !== 'accountId']);
        try {
            $this->svc()->create($this->data(...$with), $this->boss);
            $this->fail('validation error expected');
        } catch (ValidationException $e) {
            $this->assertSame([$field], array_keys($e->errors()));
        }
        $this->assertSame(0, RecurringExpense::count());
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function badData(): array
    {
        return [
            'day 0' => ['day', ['day' => 0]], 'day 29' => ['day', ['day' => 29]], 'zero amount' => ['amount', ['amount' => '0']],
            'bad amount' => ['amount', ['amount' => '1e5']], 'no title' => ['title', ['title' => ' ']], 'long title' => ['title', ['title' => str_repeat('ক', 101)]],
            'inactive category' => ['categoryId', []], 'inactive account' => ['accountId', []],
        ];
    }

    public function test_screen_adds_edits_pays_and_shows_this_months_state(): void
    {
        $page = Livewire::test(Recurring::class)->call('openEdit')->set('title', 'Electricity')->set('day', '৩০')->call('save')->assertHasErrors(['day', 'categoryId', 'amount'])
            ->set('categoryId', (string) $this->rent->id)->set('amount', '২৫০০')->set('day', '৩')->call('save')->assertHasNoErrors()->assertSet('dialog', '');
        $item = RecurringExpense::sole();
        $this->assertSame([3, '2500.00'], [$item->day_of_month, (string) $item->amount]);
        $page->assertSee(__('recurring.actions.pay'))->call('openPay', $item->id)->assertSet('amount', '2500.00')
            ->set('amount', '2710')->set('receipt', UploadedFile::fake()->image('bill.jpg'))->call('pay')->assertHasNoErrors()->assertSee('/expenses/EXP-000001');
        $page->call('pay'); // second click
        $this->assertSame(1, Expense::count());
        Storage::disk('local')->assertExists(Expense::sole()->receipt_path);
        $page->call('openPay', $item->id)->call('pay')->assertHasErrors('form')->call('closeDialog');
        $page->call('setActive', $item->id, false)->set('state', 'active')->assertDontSee('Electricity')->set('state', 'inactive')->assertSee('Electricity');
    }

    public function test_both_languages_have_the_same_keys(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require lang_path("$l/recurring.php")));
        $this->assertSame($keys('en'), $keys('bn'));
    }
}
