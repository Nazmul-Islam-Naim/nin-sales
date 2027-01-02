<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountService;
use App\Domain\Accounts\TransferService;
use App\Livewire\Accounts as Pages;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountsUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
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
        return $this->userWith(['account.view', 'account.manage', 'account.transfer']);
    }

    private function cash(): Account
    {
        return Account::where('type', 'cash')->firstOrFail();
    }

    private function bank(string $name = 'DBBL', string $opening = '0'): Account
    {
        return app(AccountService::class)->create(['name' => $name, 'type' => 'bank', 'opening_balance' => $opening], $this->boss());
    }

    private function transfer(Account $from, Account $to, string $amount, User $by): AccountTransfer
    {
        return app(TransferService::class)->create(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $amount, 'transfer_date' => '2026-03-01'], $by)['transfer'];
    }

    public function test_all_pages_render_with_rows(): void
    {
        $u = $this->boss();
        $b = $this->bank('City Bank', '500');
        $t = $this->transfer($this->cash(), $b, '20', $u);

        Livewire::actingAs($u)->test(Pages\Index::class)->assertSee('City Bank')->assertSee($this->cash()->name);
        Livewire::actingAs($u)->test(Pages\Show::class, ['account' => $b->id])->set('from', '2026-01-01')->assertSee('City Bank')->assertSee($t->transfer_no);
        Livewire::actingAs($u)->test(Pages\Form::class)->assertOk();
        Livewire::actingAs($u)->test(Pages\Form::class, ['account' => $b->id])->assertSet('name', 'City Bank');
        Livewire::actingAs($u)->test(Pages\Transfers::class)->assertSee($t->transfer_no)->assertSee('City Bank');
    }

    public function test_form_create_saves_bank_account(): void
    {
        $u = $this->boss();
        Livewire::actingAs($u)->test(Pages\Form::class)
            ->set('name', 'Islami Bank')->set('openingBalance', '1,200.50')->call('save')->assertHasNoErrors();
        $a = Account::where('name', 'Islami Bank')->firstOrFail();
        $this->assertSame('bank', $a->type);
        $this->assertSame('1200.50', $a->opening_balance);
    }

    public function test_negative_origin_chip_shows_and_transfer_still_saves(): void
    {
        $u = $this->boss();
        $b = $this->bank();
        $t = Livewire::actingAs($u)->test(Pages\Transfers::class)
            ->set('fromId', (string) $this->cash()->id)->set('toId', (string) $b->id)->set('amount', '50');
        $t->assertSeeHtml('role="status"')->assertSee(__('accounts.would_negative', ['name' => $this->cash()->name]));

        $t->call('save')->assertHasNoErrors()->assertSet('savedWarning', 'accounts.warnings.negative_balance')
            ->assertSee(__('accounts.warnings.negative_balance'));
        $this->assertSame(1, AccountTransfer::where('status', 'active')->count());
        $t->assertSee('TRF-000001');
    }

    public function test_voided_row_shows_reason_without_actions_and_dialog_needs_reason(): void
    {
        $u = $this->boss();
        $b = $this->bank();
        $gone = $this->transfer($this->cash(), $b, '10', $u);
        app(TransferService::class)->void($gone, 'wrong account', $u);
        $live = $this->transfer($this->cash(), $b, '5', $u);

        $c = Livewire::actingAs($u)->test(Pages\Transfers::class);
        $c->assertSee('wrong account')->assertSeeHtml('openVoid('.$live->id.')')->assertDontSeeHtml('openVoid('.$gone->id.')');
        $c->assertDontSeeHtml('wire:click="edit')->assertDontSeeHtml('wire:click="delete');

        $c->call('openVoid', $live->id)->assertSee(__('accounts.void_title', ['no' => $live->transfer_no]))
            ->call('confirmVoid')->assertSet('dialogError', __('accounts.errors.void_reason_required'));
        $this->assertSame('active', $live->fresh()->status);

        $c->set('voidReason', 'duplicate')->call('confirmVoid')->assertSet('voidId', 0);
        $this->assertSame('void', $live->fresh()->status);
        $this->assertSame(2, AuditLog::where('action', AuditAction::TRANSFER_VOIDED)->count());
    }

    public function test_opening_change_with_activity_requires_reason_in_form(): void
    {
        $u = $this->boss();
        $b = $this->bank('B', '100');
        $this->transfer($this->cash(), $b, '10', $u);

        $t = Livewire::actingAs($u)->test(Pages\Form::class, ['account' => $b->id])
            ->assertSet('hasActivity', true)
            ->set('openingBalance', '999')->call('save')->assertHasErrors(['reason']);
        $this->assertSame('100.00', $b->fresh()->opening_balance);

        $t->set('reason', 'bank statement')->call('save')->assertHasNoErrors();
        $this->assertSame('999.00', $b->fresh()->opening_balance);
        $this->assertSame(1, AuditLog::where('action', AuditAction::ACCOUNT_UPDATED)->where('reason', 'bank statement')->count());
    }

    public function test_negative_balance_has_icon_and_text_in_index_and_show(): void
    {
        $u = $this->boss();
        $this->transfer($this->cash(), $this->bank(), '75', $u); // cash goes to -75

        $neg = __('accounts.negative');
        Livewire::actingAs($u)->test(Pages\Index::class)
            ->assertSeeHtml($neg)->assertSeeHtml('<use href="#alert"/>');
        Livewire::actingAs($u)->test(Pages\Show::class, ['account' => $this->cash()->id])
            ->assertSeeHtml($neg)->assertSeeHtml('<use href="#alert"/>');
    }

    public function test_nav_entry_only_with_account_view_and_my_account_still_there(): void
    {
        $this->actingAs($this->userWith(['product.view']))->get('/account')->assertOk()
            ->assertDontSee('href="/accounts"', false)->assertSee('href="/account"', false);
        $this->actingAs($this->userWith(['account.view']))->get('/account')->assertOk()
            ->assertSee('href="/accounts"', false)->assertSee('href="/account"', false);
        $this->actingAs($this->userWith([]))->get('/account')->assertOk();
    }
}
