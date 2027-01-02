<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Expenses\ExpenseCategoryService;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseLink;
use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Expenses\ExpenseResult;
use App\Domain\Expenses\ExpenseRuleException;
use App\Domain\Expenses\ExpenseService;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\RecurringExpense;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ExpensesTest extends TestCase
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
        $this->boss = $this->userWith(['expense.view', 'expense.create', 'expense.void', 'expense.manage']);
        $this->actingAs($this->boss);
        $this->cash = Account::where('type', 'cash')->firstOrFail();
        $this->cash->update(['opening_balance' => '1000']);
        $this->rent = ExpenseCategory::where('name_en', 'Shop rent')->firstOrFail();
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

    private function data(array $over = []): ExpenseData
    {
        return new ExpenseData(...$over + [
            'categoryId' => $this->rent->id, 'accountId' => $this->cash->id, 'amount' => '100', 'date' => today()->toDateString(),
        ]);
    }

    private function add(array $over = [], ?UploadedFile $receipt = null, ?ExpenseLink $link = null): ExpenseResult
    {
        return app(ExpenseService::class)->create($this->data($over), $this->boss, $receipt, $link);
    }

    private function balance(): string
    {
        return app(AccountBalance::class)->for([$this->cash->id])[$this->cash->id]['balance'];
    }

    private function pdf(int $kb = 10, string $name = 'bill.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4'."\n".str_repeat('a', $kb * 1024));
    }

    private function assertInvalid(string $field, callable $do): void
    {
        try {
            $do();
            $this->fail("no validation error on $field");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function assertRefused(string $key, callable $do): void
    {
        try {
            $do();
            $this->fail("not refused: $key");
        } catch (ExpenseRuleException $e) {
            $this->assertSame("expenses.errors.$key", $e->getMessage());
        }
    }

    public function test_create_numbers_without_gaps_lowers_balance_and_audits(): void
    {
        $first = $this->add()->expense;
        $this->assertInvalid('amount', fn () => $this->add(['amount' => '0']));
        $second = $this->add(['amount' => '50.50'])->expense;

        $this->assertSame(['EXP-000001', 'EXP-000002'], [$first->expense_no, $second->expense_no]);
        $this->assertSame('849.50', $this->balance());
        $this->assertSame(2, AuditLog::where('action', 'expense.created')->where('entity_type', 'expense')->count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badInput(): array
    {
        return [
            'zero' => [['amount' => '0'], 'amount'],
            'negative' => [['amount' => '-5'], 'amount'],
            'three decimals' => [['amount' => '1.005'], 'amount'],
            'not a date' => [['date' => '2026-02-30'], 'date'],
            'long note' => [['note' => str_repeat('a', 256)], 'note'],
        ];
    }

    #[DataProvider('badInput')]
    public function test_bad_input_is_rejected(array $over, string $field): void
    {
        $this->assertInvalid($field, fn () => $this->add($over));
        $this->assertSame(0, Expense::count());
    }

    public function test_future_date_and_inactive_category_or_account_are_rejected(): void
    {
        $this->assertInvalid('date', fn () => $this->add(['date' => today()->addDay()->toDateString()]));
        $this->rent->update(['is_active' => false]);
        $this->assertInvalid('categoryId', fn () => $this->add());
        $this->cash->update(['is_active' => false]);
        $this->assertInvalid('accountId', fn () => $this->add());
    }

    public function test_old_date_warns_only_past_the_threshold_and_saves(): void
    {
        $this->assertFalse($this->add(['date' => today()->subDays(30)->toDateString()])->oldDate);
        $this->assertTrue($this->add(['date' => today()->subDays(31)->toDateString()])->oldDate);
        $this->assertSame(2, Expense::count());
    }

    public function test_amount_over_balance_warns_and_saves(): void
    {
        $this->assertFalse($this->add(['amount' => '1000'])->lowBalance);
        $this->assertTrue($this->add(['amount' => '1'])->lowBalance);
        $this->assertSame('-1.00', $this->balance());

        $w = app(ExpenseService::class)->warnings($this->cash->id, 'abc', 'xx');
        $this->assertSame(['low_balance' => false, 'old_date' => false, 'balance' => '-1.00'], $w);
        $this->assertNull(app(ExpenseService::class)->warnings(null, '', '')['balance']);
    }

    /** @return array<string, array{string}> */
    public static function imageTypes(): array
    {
        return ['jpg' => ['jpg'], 'png' => ['png'], 'webp' => ['webp']];
    }

    #[DataProvider('imageTypes')]
    public function test_image_receipt_is_resized_and_stored_under_a_random_private_name(string $ext): void
    {
        $path = $this->add([], UploadedFile::fake()->image("my-bill.$ext", 2000, 1000))->expense->receipt_path;

        $this->assertMatchesRegularExpression('#^receipts/\d{4}/\d{2}/[A-Za-z0-9]{40}\.'.$ext.'$#', $path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([1600, 800], [$w, $h]);
        Storage::disk('public')->assertMissing($path);
        auth()->logout();
        $this->get("/storage/$path")->assertForbidden(); // the local disk only serves signed URLs
    }

    public function test_pdf_receipt_is_kept_as_is_and_other_files_are_refused(): void
    {
        $this->assertNotNull($this->add([], $this->pdf(2000))->expense->receipt_path);

        $this->assertInvalid('receipt', fn () => $this->add([], $this->pdf(2049)));
        $this->assertInvalid('receipt', fn () => $this->add([], UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;')));
        $this->assertInvalid('receipt', fn () => $this->add([], $this->pdf(1, 'x.html')));
        $this->assertInvalid('receipt', fn () => $this->add([], UploadedFile::fake()->image('x.gif')));
        $this->assertSame(1, Expense::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_receipt_download_needs_permission_and_a_receipt(): void
    {
        $with = $this->add([], $this->pdf())->expense;
        $without = $this->add()->expense;

        $this->get("/expenses/{$with->expense_no}/receipt")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=EXP-000001.pdf');
        $this->get("/expenses/{$with->id}/receipt")->assertOk();
        $this->get("/expenses/{$without->id}/receipt")->assertNotFound();
        $this->get('/expenses/999/receipt')->assertNotFound();
        $this->get('/expenses/abc/receipt')->assertNotFound();

        $this->actingAs($this->userWith(['expense.create']))->get("/expenses/{$with->id}/receipt")->assertForbidden();
        auth()->logout();
        $this->get("/expenses/{$with->id}/receipt")->assertRedirect('/login');
    }

    public function test_void_restores_balance_once_keeps_the_file_and_audits(): void
    {
        $e = $this->add([], $this->pdf())->expense;
        $service = app(ExpenseService::class);

        $this->assertInvalid('reason', fn () => $service->void($e, '  ', $this->boss));
        $this->assertInvalid('reason', fn () => $service->void($e, str_repeat('a', 256), $this->boss));
        $service->void($e, 'wrong entry', $this->boss);

        $this->assertSame(['void', 'wrong entry', $this->boss->id], [$e->status, $e->void_reason, $e->voided_by]);
        $this->assertNotNull($e->voided_at);
        $this->assertSame('1000.00', $this->balance());
        $this->assertSame('wrong entry', AuditLog::where('action', 'expense.voided')->value('reason'));
        Storage::disk('local')->assertExists($e->receipt_path);
        $this->assertRefused('already_void', fn () => $service->void($e, 'again', $this->boss));
    }

    public function test_there_is_no_way_to_edit_or_delete_an_expense(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'expenses')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $route->uri());
                $this->assertDoesNotMatchRegularExpression('/edit|delete/', $route->uri());
            }
        }
        $methods = array_column((new ReflectionClass(ExpenseService::class))->getMethods(ReflectionMethod::IS_PUBLIC), 'name');
        $this->assertSame([], preg_grep('/update|edit|delete|destroy/i', $methods));
    }

    public function test_six_categories_are_seeded_once_and_rules_protect_them(): void
    {
        $this->seed(ExpenseCategorySeeder::class);
        $this->assertSame(6, ExpenseCategory::count());
        $service = app(ExpenseCategoryService::class);
        $courier = ExpenseCategory::where('is_system', true)->sole();
        $this->assertSame('Courier', $courier->name_en);
        $this->assertRefused('system_category', fn () => $service->delete($courier, $this->boss));
        $this->assertRefused('system_category', fn () => $service->deactivate($courier, $this->boss));

        $this->add();
        $this->assertRefused('category_has_expenses', fn () => $service->delete($this->rent, $this->boss));
        $service->deactivate($this->rent, $this->boss);
        $this->assertNotContains($this->rent->id, $service->active()->pluck('id'));
        $this->assertSame(1, $service->all()->firstWhere('id', $this->rent->id)->expenses_count);
        $service->reactivate($this->rent, $this->boss);
        $this->assertContains($this->rent->id, $service->active()->pluck('id'));
    }

    public function test_categories_can_be_added_renamed_and_deleted_with_audit(): void
    {
        $service = app(ExpenseCategoryService::class);
        $c = $service->create(['name_en' => ' Internet ', 'name_bn' => ''], $this->boss);
        $this->assertSame(['Internet', null], [$c->name_en, $c->name_bn]);

        $this->assertInvalid('name_en', fn () => $service->create(['name_en' => 'INTERNET'], $this->boss));
        $this->assertInvalid('name_en', fn () => $service->update($c, ['name_en' => ''], $this->boss));
        $this->assertInvalid('name_bn', fn () => $service->update($c, ['name_bn' => str_repeat('ক', 81)], $this->boss));
        $service->update($c, ['name_bn' => 'ইন্টারনেট'], $this->boss);
        $service->delete($c, $this->boss);

        $this->assertNull(ExpenseCategory::find($c->id));
        $this->assertSame(2, AuditLog::where('action', 'expense_category.saved')->count());
        $this->assertSame(1, AuditLog::where('action', 'expense_category.deleted')->count());
    }

    public function test_a_delivery_is_charged_once(): void
    {
        $this->add([], null, new ExpenseLink(deliveryId: 7));

        $this->assertRefused('delivery_linked', fn () => $this->add([], null, new ExpenseLink(deliveryId: 7)));
        $this->assertSame(1, Expense::count());
    }

    public function test_a_recurring_item_is_paid_once_a_month(): void
    {
        $this->travelTo('2026-03-15');
        $link = new ExpenseLink(recurringExpenseId: RecurringExpense::create(['title' => 'Rent', 'expense_category_id' => $this->rent->id, 'account_id' => $this->cash->id, 'amount' => '100', 'day_of_month' => 1])->id);
        $first = $this->add(['date' => '2026-03-01'], null, $link)->expense;

        $this->assertRefused('recurring_paid_this_month', fn () => $this->add(['date' => '2026-03-15'], null, $link));
        $this->add(['date' => '2026-02-28'], null, $link);
        app(ExpenseService::class)->void($first, 'redo', $this->boss);
        $this->add(['date' => '2026-03-15'], null, $link);
        $this->assertSame(3, Expense::count());
    }

    public function test_totals_by_category_and_filters_exclude_void_rows(): void
    {
        $this->travelTo('2026-03-15');
        $power = ExpenseCategory::where('name_en', 'Electricity')->sole();
        $this->add(['date' => '2026-03-01', 'amount' => '10.25']);
        $this->add(['date' => '2026-03-02', 'amount' => '20.50']);
        $this->add(['date' => '2026-03-03', 'amount' => '5', 'categoryId' => $power->id], $this->pdf());
        $this->add(['date' => '2026-02-01', 'amount' => '999']);
        app(ExpenseService::class)->void($this->add(['date' => '2026-03-04'])->expense, 'x', $this->boss);
        $query = app(ExpenseQuery::class);

        $rows = $query->byCategory('2026-03-01', '2026-03-31');
        $this->assertSame([[$this->rent->id, '30.75'], [$power->id, '5.00']], $rows->map(fn ($r) => [$r->category_id, $r->total])->all());
        $this->assertSame('35.75', $query->total('2026-03-01', '2026-03-31'));
        $this->assertSame('5.00', $query->total('2026-03-01', '2026-03-31', $power->id, $this->cash->id));
        $this->assertSame('5.00', $query->filteredTotal(['with_receipt' => true]));
        $this->assertSame('0.00', $query->filteredTotal(['status' => 'void']));
        $this->assertSame(1, app(ExpenseService::class)->search(['status' => 'void'])->total());
        $this->assertSame(4, app(ExpenseService::class)->search(['from' => '2026-03-01', 'category_id' => ''])->total());
    }

    public function test_a_failed_audit_leaves_no_row_file_or_used_number(): void
    {
        $this->app->instance(AuditService::class, new class extends AuditService
        {
            public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
            {
                throw new \RuntimeException('audit down');
            }
        });
        try {
            $this->add([], $this->pdf());
            $this->fail('no exception');
        } catch (\RuntimeException $e) {
            $this->assertSame('audit down', $e->getMessage());
        }

        $this->assertSame(0, Expense::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->app->forgetInstance(AuditService::class);
        $this->assertSame('EXP-000001', $this->add()->expense->expense_no);
    }

    public function test_a_failed_file_write_leaves_no_row(): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        Storage::set('local', $disk);

        $this->assertInvalid('receipt', fn () => $this->add([], $this->pdf()));
        $this->assertSame(0, Expense::count());
        $this->assertSame(0, AuditLog::where('action', 'expense.created')->count());
    }

    public function test_a_repeated_submit_creates_one_expense_and_one_file(): void
    {
        $a = $this->add(['token' => 'abc'], $this->pdf());
        $b = $this->add(['token' => 'abc'], $this->pdf());

        $this->assertSame($a->expense->id, $b->expense->id);
        $this->assertSame(1, Expense::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_users_without_permission_are_refused_and_see_no_menu_entry(): void
    {
        $e = $this->add([], $this->pdf())->expense;
        $none = $this->userWith([]);
        $this->actingAs($none);

        foreach (['/expenses', '/expenses/create', '/expenses/categories', "/expenses/{$e->id}", "/expenses/{$e->id}/receipt"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/')->assertOk()->assertDontSee(__('nav.expense'));

        $categories = app(ExpenseCategoryService::class);
        $service = app(ExpenseService::class);
        foreach ([
            fn () => $service->create($this->data(), $none),
            fn () => $service->void($e, 'x', $none),
            fn () => $service->find($e->id, $none),
            fn () => $categories->create(['name_en' => 'x'], $none),
            fn () => $categories->update($this->rent, ['name_en' => 'x'], $none),
            fn () => $categories->deactivate($this->rent, $none),
            fn () => $categories->reactivate($this->rent, $none),
            fn () => $categories->delete($this->rent, $none),
        ] as $call) {
            try {
                $call();
                $this->fail('not refused');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Expense::count());
    }
}
