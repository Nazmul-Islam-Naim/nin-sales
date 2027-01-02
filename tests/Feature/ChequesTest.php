<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountService;
use App\Domain\Cheques\ChequeRuleException;
use App\Domain\Cheques\ChequeService;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentRuleException;
use App\Domain\Payments\PaymentService;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\SupplierPaymentService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerRuleException;
use App\Domain\Retailers\RetailerService;
use App\Domain\Suppliers\SupplierBalance;
use App\Livewire\Accounts\Form as AccountForm;
use App\Livewire\Accounts\Index as AccountIndex;
use App\Livewire\Cheques\Form;
use App\Livewire\Cheques\Index;
use App\Livewire\Payments\Form as PaymentForm;
use App\Livewire\Payments\Index as PaymentIndex;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Cheque;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 033-mobile-banking-and-cheques
class ChequesTest extends TestCase
{
    use RefreshDatabase;

    private const IN = ['payment.view', 'payment.create', 'payment.reverse'];

    private const OUT = ['supplier_payment.view', 'supplier_payment.create', 'supplier_payment.reverse'];

    private User $boss;

    private Retailer $karim;

    private Supplier $mill;

    private Account $bank;

    private Account $bkash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->boss = $this->userWith([...self::IN, ...self::OUT, 'account.view', 'account.manage', 'retailer.view', 'retailer.update', 'retailer.delete', 'supplier.view']);
        $this->actingAs($this->boss);
        $this->karim = Retailer::create(['code' => 'R-1', 'shop_name' => 'Karim Store', 'phone' => '01712345678', 'credit_limit' => '0', 'opening_due' => '10000', 'is_active' => true]);
        $this->mill = Supplier::create(['code' => 'S-1', 'name' => 'Rice Mill', 'opening_due' => '8000', 'is_active' => true]);
        $this->bank = Account::create(['name' => 'City Bank', 'type' => 'bank', 'opening_balance' => '5000', 'is_active' => true]);
        $this->bkash = Account::create(['name' => 'bKash', 'type' => 'mobile', 'opening_balance' => '0', 'is_active' => true]);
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

    private function svc(): ChequeService
    {
        return app(ChequeService::class);
    }

    private function received(array $with = []): Cheque
    {
        return $this->svc()->create($with + ['direction' => 'received', 'party_id' => $this->karim->id, 'amount' => '3000', 'cheque_no' => '100001', 'bank_name' => 'Sonali Bank', 'cheque_date' => '2027-01-01'], $this->boss);
    }

    private function issued(array $with = []): Cheque
    {
        return $this->svc()->create($with + ['direction' => 'issued', 'party_id' => $this->mill->id, 'amount' => '2000', 'cheque_no' => '900001', 'bank_name' => '', 'cheque_date' => '2027-01-02', 'account_id' => $this->bank->id], $this->boss);
    }

    private function due(): string
    {
        return app(RetailerBalance::class)->for([$this->karim->id])[$this->karim->id]['due'];
    }

    private function owed(): string
    {
        return app(SupplierBalance::class)->for([$this->mill->id])[$this->mill->id]['due'];
    }

    private function balance(Account $a): string
    {
        return app(AccountBalance::class)->for([$a->id])[$a->id]['balance'];
    }

    private function assertInvalid(string $field, callable $work): void
    {
        try {
            $work();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());

            return;
        }
        $this->fail("no error on $field");
    }

    public function test_mobile_account_is_created_filtered_and_keeps_its_type(): void
    {
        Livewire::test(AccountForm::class)->set('newType', 'mobile')->set('name', 'Nagad')->set('bankName', 'Nagad')->set('accountNo', '01700000000')->call('save')->assertHasNoErrors();
        $a = Account::where('name', 'Nagad')->firstOrFail();
        $this->assertSame('mobile', $a->type);
        app(AccountService::class)->update($a, ['type' => 'bank', 'name' => 'Nagad 2'], null, $this->boss);
        $this->assertSame('mobile', $a->fresh()->type);
        Livewire::test(AccountIndex::class)->set('type', 'mobile')->assertSee('Nagad 2')->assertDontSee('City Bank');
        $this->assertInvalid('type', fn () => app(AccountService::class)->create(['name' => 'X', 'type' => 'cash'], $this->boss));
        $this->get('/accounts/'.$a->id)->assertOk()->assertSee('Mobile banking');
    }

    public function test_transaction_number_is_saved_shown_searchable_and_used_once(): void
    {
        $pay = fn (string $ref, ?Account $a = null) => app(PaymentService::class)->collect(new PaymentData($this->karim->id, '100', ($a ?? $this->bkash)->id, reference: $ref), $this->boss);
        $p = $pay(' 9a b৭x ');
        $this->assertSame('9AB7X', $p->reference);
        $this->assertInvalid('reference', fn () => $pay('9ab7x'));
        $this->assertSame('9AB7X', $pay('9ab7x', $this->bank)->reference); // only wallets promise a unique number
        Livewire::test(PaymentIndex::class)->set('q', '9ab7')->assertSee($p->payment_no)->set('q', 'nothing')->assertDontSee($p->payment_no);
        app(PaymentService::class)->reverse($p, 'wrong shop', $this->boss);
        $this->assertSame('active', $pay('9AB7X')->status);
        $this->assertInvalid('reference', fn () => $pay(str_repeat('A', 41)));
        $this->assertNull($pay('')->reference);
        $pay('');
    }

    public function test_supplier_transaction_number(): void
    {
        $pay = fn () => app(SupplierPaymentService::class)->create($this->mill->id, '100', $this->bkash->id, '2027-01-02', null, null, $this->boss, 'trx1');
        $this->assertSame('TRX1', $pay()->reference);
        $this->assertInvalid('reference', $pay);
    }

    public function test_payment_form_shows_reference_error_and_cheque_link(): void
    {
        $fill = fn () => Livewire::test(PaymentForm::class)->call('pickRetailer', $this->karim->id)->set('amount', '50')->set('accountId', (string) $this->bkash->id)->set('reference', 'ABC')->call('save');
        $fill()->assertHasNoErrors();
        $fill()->assertHasErrors('reference')->assertSee(route('cheques.create', ['retailer' => $this->karim->id]));
        $this->assertSame(1, Payment::count());
    }

    public function test_recording_changes_nothing_and_clearing_moves_money_once(): void
    {
        $c = $this->received();
        $this->assertSame(['10000.00', '5000.00', 0], [$this->due(), $this->balance($this->bank), Payment::count()]);
        $this->svc()->clear($c->id, $this->bank->id, '2027-01-02', $this->boss);
        $this->assertSame(['7000.00', '8000.00'], [$this->due(), $this->balance($this->bank)]);
        $c->refresh();
        $this->assertSame(['cleared', '100001', '2027-01-02'], [$c->status, $c->payment->reference, $c->payment->paid_on->toDateString()]);
        $this->assertSame(1, AuditLog::where('action', 'cheque.cleared')->count());
        $this->expectException(ChequeRuleException::class);
        $this->svc()->clear($c->id, $this->bank->id, '2027-01-02', $this->boss);
    }

    public function test_issued_cheque_lowers_what_we_owe_even_for_an_inactive_supplier(): void
    {
        $c = $this->issued();
        $this->assertSame('City Bank', $c->bank_name);
        $this->assertSame('8000.00', $this->owed());
        $this->mill->update(['is_active' => false]);
        $this->svc()->clear($c->id, $this->bank->id, '2027-01-02', $this->boss);
        $this->assertSame(['6000.00', '3000.00'], [$this->owed(), $this->balance($this->bank)]);
        $this->svc()->bounce($c->id, 'no funds', $this->boss);
        $this->assertSame(['8000.00', '5000.00'], [$this->owed(), $this->balance($this->bank)]);
    }

    public function test_bounce_before_and_after_clearing_and_deposit_again(): void
    {
        $c = $this->received();
        $this->svc()->bounce($c->id, 'no funds', $this->boss);
        $this->assertSame(['10000.00', '5000.00'], [$this->due(), $this->balance($this->bank)]);
        $this->svc()->depositAgain($c->id, $this->boss);
        $this->svc()->clear($c->id, $this->bank->id, '2027-01-02', $this->boss);
        $this->svc()->bounce($c->id, 'bank took it back', $this->boss);
        $this->assertSame(['10000.00', '5000.00', 'bounced'], [$this->due(), $this->balance($this->bank), $c->fresh()->status]);
        $this->assertSame('reversed', Payment::sole()->status);
        $this->svc()->depositAgain($c->id, $this->boss);
        $this->svc()->clear($c->id, $this->bank->id, '2027-01-02', $this->boss);
        $this->assertSame(['7000.00', 2], [$this->due(), Payment::count()]);
        $this->assertInvalid('reason', fn () => $this->svc()->bounce($c->id, ' ', $this->boss));
    }

    public function test_cancelled_is_final(): void
    {
        $c = $this->received();
        $this->svc()->cancel($c->id, 'returned to shop', $this->boss);
        $this->expectException(ChequeRuleException::class);
        $this->svc()->depositAgain($c->id, $this->boss);
    }

    public function test_clear_refuses_wrong_dates_and_accounts(): void
    {
        $c = $this->received();
        $cash = Account::where('type', 'cash')->firstOrFail();
        foreach (['2026-12-31', '2027-01-03', '', '2027-02-30'] as $date) {
            $this->assertInvalid('date', fn () => $this->svc()->clear($c->id, $this->bank->id, $date, $this->boss));
        }
        foreach ([$cash->id, $this->bkash->id, 0, 999] as $account) {
            $this->assertInvalid('account_id', fn () => $this->svc()->clear($c->id, $account, '2027-01-02', $this->boss));
        }
        $this->assertSame(['pending', 0], [$c->fresh()->status, Payment::count()]);
    }

    public function test_create_validation_and_duplicates(): void
    {
        foreach ([['amount', '0'], ['amount', '-5'], ['amount', ''], ['amount', '1.234'], ['cheque_no', ''], ['bank_name', ' '], ['cheque_date', ''], ['cheque_date', '2072-01-01'], ['party_id', 0]] as [$field, $bad]) {
            $this->assertInvalid($field, fn () => $this->received([$field => $bad]));
        }
        $this->assertInvalid('account_id', fn () => $this->issued(['account_id' => $this->bkash->id]));
        $c = $this->received(['token' => 't1']);
        $this->assertSame($c->id, $this->received(['token' => 't1'])->id);
        $this->assertInvalid('cheque_no', fn () => $this->received(['cheque_no' => ' 100 001 ', 'bank_name' => 'SONALI bank']));
        $this->received(['bank_name' => 'Janata Bank']);
        $this->svc()->cancel($c->id, 'typo', $this->boss);
        $this->received();
        $this->assertSame(3, Cheque::count());
    }

    public function test_cheque_payment_is_reversed_only_from_the_register(): void
    {
        $in = $this->received();
        $out = $this->issued();
        $this->svc()->clear($in->id, $this->bank->id, '2027-01-02', $this->boss);
        $this->svc()->clear($out->id, $this->bank->id, '2027-01-02', $this->boss);
        try {
            app(PaymentService::class)->reverse(Payment::sole(), 'x', $this->boss);
            $this->fail('reversed');
        } catch (PaymentRuleException $e) {
            $this->assertSame('cheques.errors.use_register', $e->getMessage());
        }
        $this->get('/payments')->assertOk()->assertSee('state=all&amp;q=100001', false);
        $this->get('/supplier-payments')->assertOk()->assertSee('state=all&amp;q=900001', false);
        $this->expectException(PurchaseRuleException::class);
        app(SupplierPaymentService::class)->reverse(SupplierPayment::sole(), 'x', $this->boss);
    }

    public function test_menu_count_and_lists_follow_dates_and_permissions(): void
    {
        $this->received();
        $this->received(['cheque_no' => '100002', 'cheque_date' => '2027-02-01']);
        $this->issued();
        $this->assertSame(2, ChequeService::dueCount());
        $this->get('/cheques')->assertOk()->assertSee('data-waiting="cheques"', false)->assertSee('100002')->assertDontSee('900001');
        Livewire::test(Index::class)->call('show', 'received', 'due')->assertSee('100001')->assertDontSee('100002')
            ->call('show', 'issued', 'pending')->assertSee('900001')->assertDontSee('100001')->set('q', 'Mill')->assertSee('900001')->set('q', 'zzz')->assertDontSee('900001');

        $in = $this->userWith(['payment.view']);
        $this->actingAs($in);
        $this->assertSame(1, ChequeService::dueCount());
        $this->get('/cheques?direction=issued')->assertOk()->assertSee('100001')->assertDontSee('900001');
        Livewire::test(Index::class)->set('direction', 'issued')->assertForbidden();
        $this->get('/cheques/create')->assertForbidden();
        $this->actingAs($this->userWith(['stock.view']));
        $this->get('/cheques')->assertForbidden();
        $this->actingAs($this->userWith(['supplier_payment.view']));
        $this->get('/cheques')->assertOk()->assertSee('900001')->assertDontSee('100001');
    }

    public function test_each_direction_needs_its_own_keys(): void
    {
        $in = $this->received();
        $out = $this->issued();
        $clerk = $this->userWith(['payment.view', 'payment.create']);
        $this->svc()->clear($in->id, $this->bank->id, '2027-01-02', $clerk);
        $tries = [
            fn () => $this->svc()->clear($out->id, $this->bank->id, '2027-01-02', $clerk),
            fn () => $this->svc()->bounce($in->id, 'x', $clerk), // cleared: needs the reverse key
            fn () => $this->svc()->create(['direction' => 'issued', 'party_id' => $this->mill->id, 'amount' => '1', 'cheque_no' => '5', 'bank_name' => '', 'cheque_date' => '2027-01-02'], $clerk),
        ];
        foreach ($tries as $t) {
            try {
                $t();
                $this->fail('allowed');
            } catch (AuthorizationException) {
                $this->assertSame(['cleared', 'pending'], [$in->fresh()->status, $out->fresh()->status]);
            }
        }
    }

    public function test_screens_record_clear_and_bounce(): void
    {
        $this->get('/cheques/create?retailer='.$this->karim->id)->assertOk()->assertSee('Karim Store (R-1)');
        Livewire::test(Form::class)->call('save')->assertHasErrors(['partyId']);
        Livewire::test(Form::class)->call('pick', $this->karim->id)->set('amount', '১,৫০০')->set('chequeNo', '৭৭১')->set('bankName', 'Sonali')->call('save')->assertHasNoErrors()->assertRedirect();
        $c = Cheque::sole();
        $this->assertSame(['1500.00', '771'], [$c->amount, $c->cheque_no]);
        $this->get('/retailers/'.$this->karim->id)->assertOk()->assertSee('Pending cheques');

        $page = Livewire::test(Index::class)->call('open', 'clear', $c->id)->set('accountId', '')->call('confirm')->assertHasErrors('accountId')
            ->set('accountId', (string) $this->bank->id)->call('confirm')->assertHasNoErrors()->assertSet('dialog', '');
        $this->assertSame('8500.00', $this->due());
        $page->call('show', 'received', 'cleared')->assertSee('PAY-000001')->call('open', 'bounce', $c->id)->call('confirm')->assertHasErrors('reason')->set('reason', 'no funds')->call('confirm')->assertHasNoErrors();
        $this->assertSame('10000.00', $this->due());
        $page->call('depositAgain', $c->id)->call('depositAgain', $c->id)->assertHasErrors('form');
    }

    public function test_recorder_without_the_view_key_stays_on_the_form(): void
    {
        $this->actingAs($this->userWith(['payment.create']));
        $this->get('/cheques/create')->assertOk()->assertDontSee(route('cheques.index').'"', false);
        $page = Livewire::test(Form::class);
        foreach (['1', '2'] as $no) {
            $page->call('pick', $this->karim->id)->set('amount', '10')->set('chequeNo', $no)->set('bankName', 'Sonali')->call('save')->assertHasNoErrors()->assertNoRedirect()->assertDispatched('toast')->assertSet('chequeNo', '');
        }
        $this->assertSame(2, Cheque::count());
    }

    public function test_shop_with_a_pending_cheque_cannot_be_deleted(): void
    {
        $new = Retailer::create(['code' => 'R-2', 'shop_name' => 'New', 'phone' => '01712345679', 'credit_limit' => '0', 'opening_due' => '0', 'is_active' => true]);
        $this->received(['party_id' => $new->id]);
        $this->actingAs($admin = User::factory()->create(['is_super_admin' => true]));
        $this->expectException(RetailerRuleException::class);
        app(RetailerService::class)->delete($new, $admin);
    }

    public function test_languages_have_the_same_keys(): void
    {
        $flat = fn (string $l) => array_keys(\Arr::dot(require lang_path("$l/cheques.php")));
        $this->assertSame($flat('en'), $flat('bn'));
    }
}
