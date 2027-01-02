<?php

namespace Tests\Feature;

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Stock\StockWriter;
use App\Livewire\Payments as P;
use App\Models\Account;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

// contract: 013-payment-collection v1 (plan rows 3, 4, 5, 10, 12, 13)
class PaymentsUiTest extends TestCase
{
    use DatabaseMigrations; // number allocator needs a real level-0 connection, as in PaymentsTest

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['payment.view', 'payment.create', 'payment.reverse', 'invoice.view', 'invoice.create', 'stock.view']);
        $this->actingAs($this->boss);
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

    private function retailer(string $opening = '1000', string $name = ''): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => $name ?: 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => '100000', 'opening_due' => $opening, 'is_active' => true]);
    }

    private function bank(): Account
    {
        return Account::create(['name' => 'Bank '.uniqid(), 'type' => 'bank', 'opening_balance' => '0', 'opening_date' => '2026-01-01', 'is_active' => true]);
    }

    private function pay(Retailer $r, string $amount, array $over = [], ?Invoice $inv = null): Payment
    {
        return app(PaymentService::class)->collect(new PaymentData(...array_merge(['retailerId' => $r->id, 'amount' => $amount], $over)), $this->boss, $inv);
    }

    private function invoice(Retailer $r): Invoice
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => 'Soap', 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '5']);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, '5'));

        return app(InvoiceService::class)->create(new InvoiceData(retailerId: $r->id, date: '2026-12-15', items: [
            ['product_unit_id' => $piece->id, 'quantity' => '2', 'unit_price' => '8', 'discount_amount' => '0'],
        ]), $this->boss);
    }

    private function form(?Retailer $r = null)
    {
        $c = Livewire::actingAs($this->boss)->test(P\Form::class);

        return $r ? $c->call('pickRetailer', $r->id) : $c;
    }

    // 13
    public function test_retailer_is_prefilled_from_query_and_all_due_fills_the_current_due(): void
    {
        $r = $this->retailer('1000', 'Prefill Store');
        Livewire::actingAs($this->boss)->withQueryParams(['retailer' => $r->id])->test(P\Form::class)
            ->assertSet('retailerId', (string) $r->id)
            ->assertSee('Prefill Store')
            ->assertSee(__('payments.actions.all_due'))
            ->call('fillDue')
            ->assertSet('amount', '1000.00');

        $this->form($r)->set('amount', '10')->call('fillDue')->assertSet('amount', '1000.00');
    }

    // 13
    public function test_all_due_button_is_hidden_and_does_nothing_when_there_is_no_due(): void
    {
        $r = $this->retailer('0');
        $this->form($r)->assertDontSee(__('payments.actions.all_due'))->call('fillDue')->assertSet('amount', '');
    }

    // 3, 4, 13
    public function test_preview_shows_due_after_and_advance_and_old_date_chips(): void
    {
        $r = $this->retailer('1000');
        $c = $this->form($r)->set('amount', '400');
        $c->assertSee(__('payments.fields.due_after'))
            ->assertDontSee(__('payments.warnings.advance'))
            ->assertDontSee(__('payments.warnings.old_date'));

        $c->set('amount', '1500')->assertSee(__('payments.warnings.advance'))->assertDontSee(__('payments.warnings.old_date'));
        $c->set('amount', '100')->set('date', '2026-10-01')->assertSee(__('payments.warnings.old_date'))->assertDontSee(__('payments.warnings.advance'));
        $c->set('date', '2026-12-10')->assertDontSee(__('payments.warnings.old_date'));
    }

    // 4
    public function test_an_old_date_only_warns_and_still_saves(): void
    {
        $r = $this->retailer('1000');
        $this->form($r)->set('amount', '100')->set('date', '2026-10-01')->call('save')->assertHasNoErrors()->assertSet('savedNo', 'PAY-000001');
        $this->assertSame('2026-10-01', Payment::first()->paid_on->toDateString());
    }

    // 3
    public function test_advance_needs_confirmation_then_saves_only_after_confirm(): void
    {
        $r = $this->retailer('1000');
        $c = $this->form($r)->set('amount', '1500')->call('save')
            ->assertSet('confirmOpen', true)->assertSet('savedNo', '')
            ->assertSee(__('payments.warnings.advance_text'));
        $this->assertSame(0, Payment::count());

        $c->call('closeConfirm')->assertSet('confirmOpen', false);
        $this->assertSame(0, Payment::count());

        $c->call('save')->assertSet('confirmOpen', true)->call('confirmAndSave')
            ->assertSet('confirmOpen', false)->assertSet('savedNo', 'PAY-000001');
        $this->assertSame(1, Payment::count());
        $this->assertSame('1500.00', Payment::first()->amount);
    }

    // 13
    public function test_empty_and_invalid_amount_and_missing_retailer_show_bn_errors_not_raw_keys(): void
    {
        $r = $this->retailer();
        $this->form()->set('amount', '10')->call('save')->assertHasErrors(['retailerId'])
            ->assertSee(__('payments.errors.retailer_missing'))->assertDontSee('payments.errors');

        foreach (['', '0', '-5', 'abc', '1.234'] as $bad) {
            $this->form($r)->set('amount', $bad)->call('save')->assertHasErrors(['amount'])
                ->assertSee(__('payments.errors.amount_invalid'))->assertDontSee('payments.errors');
        }
        $this->form($r)->set('amount', '10')->set('date', '2026-12-16')->call('save')->assertHasErrors(['date'])->assertSee(__('payments.errors.future_date'))->assertDontSee('payments.errors');
        $this->assertSame(0, Payment::count());
    }

    // 10
    public function test_double_save_with_the_same_token_creates_one_payment(): void
    {
        $r = $this->retailer('1000');
        $c = $this->form($r)->set('amount', '300');
        $c->call('save')->call('save');
        $this->assertSame(1, Payment::count());
        $c->assertSet('savedNo', 'PAY-000001')->assertSee('PAY-000001');

        // a new component re-using the same token (retry after a lost response) also creates nothing
        $token = $c->get('token');
        $this->form($r)->set('token', $token)->set('amount', '300')->call('save');
        $this->assertSame(1, Payment::count());

        // "new collection" renews the token and allows a second payment
        $c->call('newCollection')->assertSet('savedNo', '')->assertSet('retailerId', '')->assertNotSet('token', $token);
        $c->call('pickRetailer', $r->id)->set('amount', '50')->call('save')->assertSet('savedNo', 'PAY-000002');
        $this->assertSame(2, Payment::count());
    }

    // 13
    public function test_done_panel_has_new_collection_and_no_receipt_print_button(): void
    {
        $r = $this->retailer();
        $this->form($r)->set('amount', '100')->call('save')
            ->assertSee(__('payments.title.done'))
            ->assertSee(__('payments.actions.new_collection'))
            ->assertDontSee(__('payments.actions.print_receipt'))
            ->assertDontSeeHtml('/receipt');
    }

    // 13
    public function test_save_uses_the_chosen_account_and_the_list_shows_rows_with_invoice_link_or_collection(): void
    {
        $r = $this->retailer('1000', 'Alpha Mart');
        $bank = $this->bank();
        $this->form($r)->set('amount', '120')->set('accountId', (string) $bank->id)->call('save');
        $this->assertSame($bank->id, Payment::first()->account_id);

        $inv = $this->invoice($r);
        $this->pay($r, '77', [], $inv);

        $html = Livewire::actingAs($this->boss)->test(P\Index::class)
            ->assertSee('PAY-000001')->assertSee('PAY-000002')->assertSee('Alpha Mart')
            ->assertSee($bank->name)->assertSee(__('payments.fields.collection'))
            ->assertSeeHtml('href="/invoices/'.$inv->invoice_no.'"')
            ->assertSee(__('payments.status.active'))
            ->html();
        $this->assertSame(1, substr_count($html, 'href="/invoices/'));
    }

    // 13
    public function test_list_empty_states(): void
    {
        $c = Livewire::actingAs($this->boss)->test(P\Index::class)->assertSee(__('payments.empty.index'));
        $c->set('q', 'nothing')->assertSee(__('payments.empty.filtered'));
    }

    // 13
    public function test_list_filters_by_retailer_account_status_date_range_and_number(): void
    {
        $a = $this->retailer('1000', 'AAA Shop');
        $b = $this->retailer('1000', 'BBB Shop');
        $bank = $this->bank();
        $this->pay($a, '10', ['paidOn' => '2026-12-01']);                         // PAY-000001
        $this->pay($b, '20', ['paidOn' => '2026-12-10', 'accountId' => $bank->id]); // PAY-000002
        $this->pay($b, '30', ['paidOn' => '2026-12-14']);                         // PAY-000003
        app(PaymentService::class)->reverse(Payment::where('payment_no', 'PAY-000003')->first(), 'oops', $this->boss);

        $c = Livewire::actingAs($this->boss)->test(P\Index::class);
        $only = function (array $show) use ($c) {
            foreach (['PAY-000001', 'PAY-000002', 'PAY-000003'] as $no) {
                in_array($no, $show, true) ? $c->assertSee($no) : $c->assertDontSee($no);
            }
        };
        $only(['PAY-000001', 'PAY-000002', 'PAY-000003']);

        $c->set('retailer', (string) $b->id);
        $only(['PAY-000002', 'PAY-000003']);
        $c->set('retailer', '')->set('accountFilter', (string) $bank->id);
        $only(['PAY-000002']);
        $c->set('accountFilter', '')->set('status', 'reversed');
        $only(['PAY-000003']);
        $c->set('status', 'active');
        $only(['PAY-000001', 'PAY-000002']);
        $c->set('status', '')->set('dateFrom', '2026-12-10')->set('dateTo', '2026-12-10');
        $only(['PAY-000002']); // inclusive bounds
        $c->set('dateFrom', '2026-12-02')->set('dateTo', '');
        $only(['PAY-000002', 'PAY-000003']);
        $c->set('dateFrom', '')->set('q', '000001');
        $only(['PAY-000001']);
    }

    // 5
    public function test_reverse_dialog_requires_a_reason_then_marks_the_row_reversed(): void
    {
        $r = $this->retailer('1000');
        $p = $this->pay($r, '300');

        $c = Livewire::actingAs($this->boss)->test(P\Index::class)
            ->assertSee(__('payments.actions.reverse'))
            ->call('openReverse', $p->id)
            ->assertSee(__('payments.warnings.reverse_text'))
            ->set('reason', '   ')->call('confirmReverse')
            ->assertSet('dialogError', __('payments.errors.reason_required'))
            ->assertSee(__('payments.errors.reason_required'));
        $this->assertSame('active', $p->fresh()->status);

        $c->set('reason', str_repeat('x', 256))->call('confirmReverse')->assertSet('dialogError', __('payments.errors.reason_too_long'));
        $this->assertSame('active', $p->fresh()->status);

        $c->set('reason', 'wrong retailer')->call('confirmReverse')
            ->assertSet('reverseId', 0)->assertSet('dialogError', '')
            ->assertDispatched('toast')
            ->assertSee(__('payments.status.reversed'))->assertSee('wrong retailer')
            ->assertDontSeeHtml('wire:click="openReverse('.$p->id.')"');
        $f = $p->fresh();
        $this->assertSame(['reversed', 'wrong retailer', $this->boss->id], [$f->status, $f->reverse_reason, $f->reversed_by]);
    }

    // 5
    public function test_reversing_an_already_reversed_payment_shows_a_bn_error(): void
    {
        $r = $this->retailer('1000');
        $p = $this->pay($r, '300');
        $c = Livewire::actingAs($this->boss)->test(P\Index::class)->call('openReverse', $p->id);
        app(PaymentService::class)->reverse($p, 'first', $this->boss); // someone else reverses meanwhile
        $c->set('reason', 'second')->call('confirmReverse')
            ->assertSet('dialogError', __('payments.errors.already_reversed'))->assertDontSee('payments.errors');
    }

    // 12
    public function test_forbidden_without_view_create_reverse_and_nav_and_buttons_hidden(): void
    {
        $r = $this->retailer('1000');
        $p = $this->pay($r, '100');
        $none = $this->userWith(['product.view']);

        $this->actingAs($none)->get('/payments')->assertForbidden();
        $this->actingAs($none)->get('/payments/create')->assertForbidden();
        Livewire::actingAs($none)->test(P\Index::class)->assertForbidden();
        Livewire::actingAs($none)->test(P\Form::class)->assertForbidden();

        // view without create: form 403, list has no "collect" button
        $viewer = $this->userWith(['payment.view']);
        $this->actingAs($viewer)->get('/payments')->assertOk();
        $this->actingAs($viewer)->get('/payments/create')->assertForbidden();
        Livewire::actingAs($viewer)->test(P\Form::class)->assertForbidden();
        Livewire::actingAs($viewer)->test(P\Index::class)->assertSee('PAY-000001')
            ->assertDontSeeHtml('href="/payments/create"')
            ->assertDontSeeHtml('wire:click="openReverse(')
            ->call('openReverse', $p->id)->assertForbidden();
        Livewire::actingAs($viewer)->test(P\Index::class)->call('confirmReverse')->assertForbidden();
        $this->assertSame('active', $p->fresh()->status);

        // create without reverse: no reverse button; reverse without view: list 403
        $collector = $this->userWith(['payment.view', 'payment.create']);
        Livewire::actingAs($collector)->test(P\Index::class)->assertSeeHtml('href="/payments/create"')->assertDontSeeHtml('wire:click="openReverse(');
        $reverser = $this->userWith(['payment.reverse']);
        $this->actingAs($reverser)->get('/payments')->assertForbidden();

        // nav item follows payment.view
        $this->actingAs($none)->get('/account')->assertOk()->assertDontSee('href="/payments"', false);
        $this->actingAs($viewer)->get('/account')->assertOk()->assertSee('href="/payments"', false);
        Livewire::actingAs($this->boss)->test(P\Index::class)->assertSeeHtml('wire:click="openReverse('.$p->id.')"');
    }

    // 12
    public function test_form_service_calls_are_blocked_if_create_permission_is_lost_mid_session(): void
    {
        $r = $this->retailer('1000');
        $u = $this->userWith(['payment.view', 'payment.create']);
        $c = Livewire::actingAs($u)->test(P\Form::class)->call('pickRetailer', $r->id)->set('amount', '10');
        $u->roles()->detach();
        Permissions::flush();
        $c->call('save')->assertForbidden();
        $this->assertSame(0, Payment::count());
    }
}
