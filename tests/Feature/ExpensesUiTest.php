<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountService;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseService;
use App\Livewire\Expenses as Pages;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Money;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExpensesUiTest extends TestCase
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

    private function add(array $over = [], ?UploadedFile $receipt = null): Expense
    {
        return app(ExpenseService::class)->create(new ExpenseData(...$over + [
            'categoryId' => $this->rent->id, 'accountId' => $this->cash->id, 'amount' => '100', 'date' => today()->toDateString(),
        ]), $this->boss, $receipt)->expense;
    }

    private function form(string $amount = '100'): Testable
    {
        return Livewire::test(Pages\Form::class)
            ->set('categoryId', (string) $this->rent->id)
            ->set('accountId', (string) $this->cash->id)
            ->set('amount', $amount);
    }

    private function pdf(int $kb = 10, string $name = 'bill.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4'."\n".str_repeat('a', $kb * 1024));
    }

    public function test_form_saves_with_receipt_and_add_another_starts_a_new_entry(): void
    {
        $t = $this->form('১,০০.৫০')->set('note', '  March  ')->set('receipt', $this->pdf());
        $token = $t->get('token');

        $t->call('save')->assertHasNoErrors()
            ->assertSet('savedNo', 'EXP-000001')->assertSee('EXP-000001')
            ->assertDispatched('toast', type: 'ok', message: __('expenses.toast.created', ['no' => 'EXP-000001']));

        $e = Expense::sole();
        $this->assertSame(['100.50', 'March'], [$e->amount, $e->note]);
        Storage::disk('local')->assertExists($e->receipt_path);

        $t->call('addAnother')->assertSet('savedNo', '')->assertSet('amount', '')->assertSet('receipt', null);
        $this->assertNotSame($token, $t->get('token'));
    }

    public function test_form_shows_an_error_per_missing_or_bad_field_and_saves_nothing(): void
    {
        $t = Livewire::test(Pages\Form::class)->set('accountId', '')->set('amount', '-5')->call('save')
            ->assertHasErrors(['categoryId', 'accountId', 'amount']);

        // A corrected field drops its old error at once; the others keep theirs.
        $t->set('amount', '10')->assertHasNoErrors(['amount'])->assertHasErrors(['categoryId']);

        $t->set('categoryId', (string) $this->rent->id)->set('accountId', (string) $this->cash->id)->set('amount', '10')
            ->set('date', today()->addDay()->toDateString())->call('save')
            ->assertHasErrors(['date'])->assertSee(__('expenses.errors.date_future'));

        $this->assertSame(0, Expense::count());
    }

    public function test_form_warns_about_low_balance_and_old_date_before_and_after_saving(): void
    {
        $t = $this->form('1000')
            ->assertDontSee(__('expenses.warnings.low_balance'))
            ->assertDontSee(__('expenses.warnings.old_date'));

        $t->set('amount', '1001')->set('date', today()->subDays(31)->toDateString())
            ->assertSee(__('expenses.warnings.low_balance'))
            ->assertSee(__('expenses.warnings.old_date'));

        $t->call('save')->assertHasNoErrors()
            ->assertSee(__('expenses.warnings.low_balance_saved'))
            ->assertSee(__('expenses.warnings.old_date'));
        $this->assertSame(1, Expense::count());
    }

    /** @return array<string, array{string}> */
    public static function refusedUploads(): array
    {
        return ['gif' => ['gif'], 'html' => ['html'], 'over 2 MB' => ['big']];
    }

    #[DataProvider('refusedUploads')]
    public function test_form_drops_a_refused_upload_with_an_error(string $kind): void
    {
        $file = match ($kind) {
            'gif' => UploadedFile::fake()->image('x.gif'),
            'html' => UploadedFile::fake()->createWithContent('x.html', '<p>hi</p>'),
            'big' => $this->pdf(2049),
        };

        Livewire::test(Pages\Form::class)->set('receipt', $file)
            ->assertHasErrors(['receipt'])->assertSet('receipt', null);
    }

    public function test_form_previews_an_image_and_can_remove_it(): void
    {
        Livewire::test(Pages\Form::class)->set('receipt', UploadedFile::fake()->image('bill.jpg'))
            ->assertHasNoErrors()->assertSee(__('expenses.receipt.preview'))
            ->call('removeReceipt')->assertSet('receipt', null)->assertDontSee(__('expenses.receipt.preview'));
    }

    public function test_form_shows_the_service_refusal_of_a_disguised_file(): void
    {
        $this->form()->set('receipt', UploadedFile::fake()->createWithContent('x.pdf', '<?php echo 1;'))
            ->call('save')->assertHasErrors(['receipt'])->assertSet('savedNo', '');

        $this->assertSame(0, Expense::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_form_does_not_offer_an_inactive_category_and_search_narrows_the_list(): void
    {
        ExpenseCategory::where('name_en', 'Repairs')->update(['is_active' => false]);
        $ids = fn (Testable $t) => $t->viewData('categories')->pluck('name_en')->values()->all();

        $t = Livewire::test(Pages\Form::class);
        $this->assertNotContains('Repairs', $ids($t));
        $this->assertSame(['Electricity'], $ids($t->set('categorySearch', 'electr')));
    }

    public function test_saving_twice_creates_one_expense(): void
    {
        $t = $this->form()->call('save')->call('save')->assertHasNoErrors();
        $this->assertSame(1, Expense::count());

        // a retry that never saw the first answer: same token, done panel not shown yet
        $t->set('savedNo', '')->call('save')->assertSet('savedNo', 'EXP-000001');
        $this->assertSame(1, Expense::count());
    }

    public function test_void_dialog_needs_a_reason_then_shows_the_banner(): void
    {
        $e = $this->add();
        $t = Livewire::test(Pages\Show::class, ['expense' => $e->expense_no])
            ->assertDontSee(__('expenses.void_banner.title'))
            ->call('openVoid')->assertSet('voidOpen', true);

        $t->set('reason', '   ')->call('confirmVoid')->assertSet('dialogError', __('expenses.errors.reason_required'));
        $t->set('reason', str_repeat('a', 256))->call('confirmVoid')->assertSet('dialogError', __('expenses.errors.reason_too_long'));
        $this->assertSame('active', $e->fresh()->status);

        $t->set('reason', 'wrong entry')->call('confirmVoid')
            ->assertSet('voidOpen', false)
            ->assertSee(__('expenses.void_banner.title'))->assertSee('wrong entry')->assertSee($this->boss->name)
            ->assertDontSeeHtml('wire:click="openVoid"')
            ->assertDispatched('toast', type: 'ok', message: __('expenses.toast.voided'));
        $this->assertSame('void', $e->fresh()->status);

        $t->set('reason', 'again')->call('confirmVoid')->assertSet('dialogError', __('expenses.errors.already_void'));
    }

    public function test_detail_shows_the_receipt_and_404s_for_an_unknown_expense(): void
    {
        $e = $this->add([], $this->pdf());

        Livewire::test(Pages\Show::class, ['expense' => (string) $e->id])
            ->assertSee($e->expense_no)->assertSee('Shop rent')->assertSee(Money::format('100'))
            ->assertSeeHtml('/expenses/'.$e->expense_no.'/receipt');
        $this->get('/expenses/EXP-999999')->assertNotFound();
    }

    public function test_list_filters_rows_and_totals_only_the_active_ones(): void
    {
        $this->travelTo('2026-03-15');
        $power = ExpenseCategory::where('name_en', 'Electricity')->sole();
        $bank = app(AccountService::class)->create(
            ['name' => 'DBBL', 'type' => 'bank', 'opening_balance' => '0'],
            $this->userWith(['account.view', 'account.manage']),
        );
        $march = $this->add(['date' => '2026-03-10', 'amount' => '10']);
        $bill = $this->add(['date' => '2026-03-12', 'amount' => '20', 'categoryId' => $power->id, 'accountId' => $bank->id], $this->pdf());
        $old = $this->add(['date' => '2026-02-01', 'amount' => '40']);
        $void = $this->add(['date' => '2026-03-11', 'amount' => '80']);
        app(ExpenseService::class)->void($void, 'x', $this->boss);

        $check = function (array $filters, array $expected, string $total): void {
            $t = Livewire::test(Pages\Index::class);
            foreach ($filters as $name => $value) {
                $t->set($name, $value);
            }
            $this->assertEqualsCanonicalizing(
                array_map(fn (Expense $e) => $e->id, $expected),
                collect($t->viewData('expenses')->items())->pluck('id')->all(),
            );
            $t->assertSeeHtmlInOrder([__('expenses.fields.total'), Money::format($total)]);
        };

        $check([], [$march, $bill, $old, $void], '70');
        $check(['category' => (string) $power->id], [$bill], '20');
        $check(['accountFilter' => (string) $bank->id], [$bill], '20');
        $check(['dateFrom' => '2026-03-01', 'dateTo' => '2026-03-11'], [$march, $void], '10');
        $check(['status' => 'void'], [$void], '0');
        $check(['withReceipt' => true], [$bill], '20');

        Livewire::test(Pages\Index::class)->set('dateFrom', '2027-01-01')->assertSee(__('expenses.empty.filtered'));
    }

    public function test_list_and_detail_hide_buttons_without_the_permission(): void
    {
        $e = $this->add();
        $this->actingAs($this->userWith(['expense.view']));

        Livewire::test(Pages\Index::class)->assertSee($e->expense_no)
            ->assertDontSeeHtml('href="/expenses/create"')->assertDontSeeHtml('href="/expenses/categories"');
        Livewire::test(Pages\Show::class, ['expense' => $e->expense_no])
            ->assertDontSeeHtml('href="/expenses/create"')->assertDontSeeHtml('wire:click="openVoid"')
            ->call('openVoid')->assertForbidden();
        Livewire::test(Pages\Show::class, ['expense' => $e->expense_no])
            ->set('reason', 'x')->call('confirmVoid')->assertForbidden();
        $this->assertSame('active', $e->fresh()->status);

        $this->get('/account')->assertOk()->assertSee('href="/expenses"', false);
        $this->actingAs($this->boss);
        Livewire::test(Pages\Index::class)
            ->assertSeeHtml('href="/expenses/create"')->assertSeeHtml('href="/expenses/categories"');
    }

    /** @return array<string, array{class-string}> */
    public static function guardedPages(): array
    {
        return ['list' => [Pages\Index::class], 'form' => [Pages\Form::class], 'categories' => [Pages\Categories::class]];
    }

    #[DataProvider('guardedPages')]
    public function test_components_refuse_a_user_without_permission(string $page): void
    {
        $this->actingAs($this->userWith([]));

        Livewire::test($page)->assertForbidden();
    }

    public function test_a_permission_lost_after_the_page_opened_blocks_saving(): void
    {
        $t = $this->form();
        $this->boss->roles()->detach();
        Permissions::flush();

        $t->call('save')->assertForbidden();
        $this->assertSame(0, Expense::count());
    }

    public function test_categories_screen_adds_and_renames_and_rejects_bad_names(): void
    {
        $t = Livewire::test(Pages\Categories::class)->assertSee('Courier')->assertSee(__('expenses.status.system'));

        $t->call('open')->call('save')->assertHasErrors(['nameEn']);
        $t->set('nameEn', 'shop RENT')->call('save')->assertHasErrors(['nameEn'])
            ->assertSee(__('expenses.errors.name_taken', ['name' => 'shop RENT']));
        $t->set('nameEn', 'Internet')->set('nameBn', str_repeat('ক', 81))->call('save')->assertHasErrors(['nameBn']);
        $t->set('nameBn', '')->call('save')->assertHasNoErrors()->assertSet('editId', null)->assertSee('Internet');

        $c = ExpenseCategory::where('name_en', 'Internet')->sole();
        $t->call('open', $c->id)->assertSet('nameEn', 'Internet')->set('nameBn', 'ইন্টারনেট')->call('save')->assertHasNoErrors();
        $this->assertSame('ইন্টারনেট', $c->fresh()->name_bn);
        $this->assertSame(7, ExpenseCategory::count());
    }

    public function test_categories_screen_deactivates_reactivates_and_protects_the_system_one(): void
    {
        $this->add();
        $courier = ExpenseCategory::where('is_system', true)->sole();
        $t = Livewire::test(Pages\Categories::class)
            ->assertSeeHtml('setActive('.$this->rent->id.', false)')
            ->assertDontSeeHtml('setActive('.$courier->id.', false)');
        $this->assertSame(1, $t->viewData('categories')->firstWhere('id', $this->rent->id)->expenses_count);

        $t->call('setActive', $this->rent->id, false)->assertSeeHtml('setActive('.$this->rent->id.', true)');
        $this->assertFalse($this->rent->fresh()->is_active);
        $t->call('setActive', $this->rent->id, true);
        $this->assertTrue($this->rent->fresh()->is_active);

        $t->call('setActive', $courier->id, false)
            ->assertDispatched('toast', type: 'bad', message: __('expenses.errors.system_category'));
        $this->assertTrue($courier->fresh()->is_active);
    }
}
