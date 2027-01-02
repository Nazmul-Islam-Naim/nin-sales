<?php

namespace Tests\Feature;

use App\Domain\Credit\CreditApprovalNeeded;
use App\Domain\Credit\CreditApprovalService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NeedsConfirmation;
use App\Domain\Quotations\QuotationService;
use App\Domain\Settings\SettingService;
use App\Domain\Shop\RequestInbox;
use App\Domain\Stock\StockWriter;
use App\Livewire\CreditApprovals\Index as Approvals;
use App\Livewire\Invoices\Form as OrderForm;
use App\Livewire\Pos\Index as Pos;
use App\Livewire\Settings\Credit as CreditSettings;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CreditApproval;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Quotation;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 031-credit-approval
class CreditApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private User $boss;

    private ProductUnit $soap;

    private Retailer $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->sales = $this->userWith(['pos.use', 'invoice.view', 'invoice.create', 'quotation.view', 'quotation.create', 'inbox.manage', 'payment.create']);
        $this->boss = $this->userWith(['pos.use', 'invoice.view', 'invoice.create', 'credit.approve']);
        $this->actingAs($this->sales);
        $p = Product::create(['sku' => 'S-1', 'name_en' => 'Soap', 'category_id' => Category::create(['name_en' => 'Cat'])->id]);
        $this->soap = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 12, 'wholesale_price' => 10]);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '1000', null, 'opening', null, '5'));
        $this->shop = $this->retailer('R-1', '100');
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

    private function retailer(string $code, string $limit): Retailer
    {
        return Retailer::create(['code' => $code, 'shop_name' => 'Shop '.$code, 'phone' => '0171'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT), 'credit_limit' => $limit, 'opening_due' => '0', 'is_active' => true]);
    }

    private function mode(string $mode): void
    {
        app(SettingService::class)->set('credit_limit_mode', $mode, $this->boss);
    }

    private function data(string $qty, array $with = []): InvoiceData
    {
        return new InvoiceData(...$with + ['retailerId' => $this->shop->id, 'date' => today()->toDateString(), 'items' => [
            ['product_unit_id' => $this->soap->id, 'quantity' => $qty, 'unit_price' => '10', 'discount_amount' => '0'],
        ]]);
    }

    private function save(string $qty, array $with = [], ?User $by = null): Invoice
    {
        return app(InvoiceService::class)->create($this->data($qty, $with), $by ?? $this->sales);
    }

    private function ask(string $qty = '15', ?string $note = null, ?User $by = null): CreditApproval
    {
        $by ??= $this->sales;

        return app(CreditApprovalService::class)->request($this->shop->id, app(InvoiceService::class)->preview($this->data($qty), $by), $note, $by);
    }

    private function approve(CreditApproval $a): void
    {
        app(CreditApprovalService::class)->approve($a->id, $this->boss);
    }

    /** Call a component method and give back what the browser would receive. */
    private function rpc(Testable $c, string $method, mixed ...$args): mixed
    {
        $c->call($method, ...$args)->assertOk();

        return $c->effects['returns'][0];
    }

    private function assertNeedsApproval(callable $sale): void
    {
        $before = Invoice::count();
        try {
            $sale();
            $this->fail('Saved without an approval');
        } catch (CreditApprovalNeeded) {
            $this->assertSame($before, Invoice::count());
        }
    }

    public function test_the_default_only_warns(): void
    {
        $this->assertSame('confirm', app(InvoiceService::class)->preview($this->data('15'), $this->sales)->creditRule);
        $this->assertSame('none', app(InvoiceService::class)->preview($this->data('5'), $this->sales)->creditRule);
        try {
            $this->save('15');
            $this->fail('No warning');
        } catch (NeedsConfirmation) {
        }
        $this->assertSame('150.00', $this->save('15', ['confirmedOverLimit' => true])->total);
    }

    public function test_approval_mode_stops_staff_even_with_a_forged_confirmation(): void
    {
        $this->mode('approval');
        $this->assertNeedsApproval(fn () => $this->save('15'));
        $this->assertNeedsApproval(fn () => $this->save('15', ['confirmedOverLimit' => true]));
        $this->assertSame('100.00', $this->save('10')->total); // exactly at the limit
        $a = $this->ask('15', ' Regular buyer ');
        $this->assertSame(['150.00', '150.00', '100.00', '100.00', '250.00', 'Regular buyer', 'pending'],
            [$a->total, $a->credit_amount, $a->due_before, $a->credit_limit, $a->due_after, $a->note, $a->status]);
    }

    public function test_asking_twice_keeps_one_request_and_new_figures_replace_it(): void
    {
        $this->mode('approval');
        $a = $this->ask();
        $this->assertSame($a->id, $this->ask()->id);
        $b = $this->ask('20');
        $this->assertNotSame($a->id, $b->id);
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->expectException(InvoiceRuleException::class);
        $this->approve($a);
    }

    public function test_an_approval_serves_one_sale(): void
    {
        $this->mode('approval');
        $a = $this->ask();
        $this->assertNeedsApproval(fn () => $this->save('15')); // not yet decided
        $this->approve($a);
        $this->assertSame('approved', app(InvoiceService::class)->preview($this->data('15'), $this->sales)->creditRule);
        $inv = $this->save('15', ['token' => 'tok']);
        $this->assertSame($inv->id, $this->save('15', ['token' => 'tok'])->id); // the other click
        $this->assertSame(['used', $inv->id], [$a->fresh()->status, $a->fresh()->invoice_id]);
        $this->assertNeedsApproval(fn () => $this->save('1'));
        $this->get('/invoices/'.$inv->invoice_no)->assertOk()->assertSee(__('credit.approved_by', ['name' => $this->boss->name]));
    }

    public function test_an_approval_does_not_fit_a_bigger_sale_another_shop_person_or_day(): void
    {
        $this->mode('approval');
        $this->approve($a = $this->ask());
        $this->assertNeedsApproval(fn () => $this->save('16'));
        $other = $this->retailer('R-2', '100');
        $this->assertNeedsApproval(fn () => $this->save('15', ['retailerId' => $other->id]));
        $colleague = $this->userWith(['invoice.create']);
        $this->assertNeedsApproval(fn () => $this->save('15', [], $colleague));
        $this->save('5'); // the due grew since the approval
        $this->assertNeedsApproval(fn () => $this->save('15'));
        $this->save('5', ['paidAmount' => '50', 'accountId' => 1]);
        Carbon::setTestNow('2027-01-03 00:00:01');
        $this->assertNeedsApproval(fn () => $this->save('12'));
        $this->assertSame('expired', $a->fresh()->state());
    }

    public function test_an_approver_saves_after_confirming(): void
    {
        $this->mode('approval');
        try {
            $this->save('15', [], $this->boss);
            $this->fail('No warning');
        } catch (NeedsConfirmation) {
        }
        $this->assertSame('150.00', $this->save('15', ['confirmedOverLimit' => true], $this->boss)->total);
        $this->expectException(InvoiceRuleException::class);
        $this->ask('15', null, $this->boss);
    }

    public function test_block_refuses_everyone_and_full_payment_passes(): void
    {
        $this->mode('approval');
        $this->approve($this->ask());
        $this->mode('block');
        foreach ([$this->sales, $this->boss] as $u) {
            try {
                $this->save('15', ['confirmedOverLimit' => true], $u);
                $this->fail('Saved in block mode');
            } catch (InvoiceRuleException $e) {
                $this->assertSame('credit.errors.blocked', $e->getMessage());
            }
        }
        $zero = $this->retailer('R-0', '0');
        foreach (['block', 'approval'] as $m) {
            $this->mode($m);
            $this->assertSame('0.00', bcsub($this->save('15', ['retailerId' => $zero->id, 'paidAmount' => '150', 'accountId' => 1, 'confirmedOverLimit' => true])->total, '150', 2));
        }
    }

    public function test_quotations_and_website_requests_follow_the_rule(): void
    {
        $this->mode('approval');
        $q = app(QuotationService::class)->create($this->data('15'), today()->addDays(7)->toDateString(), null, $this->sales);
        $r = WebsiteRequest::create(['reference' => 'W-AAAA1111', 'type' => 'order', 'name' => 'K', 'phone' => '01712345678', 'submit_token' => (string) Str::uuid()]);
        $this->assertNeedsApproval(fn () => app(QuotationService::class)->toOrder($q->id, $this->data('15'), $this->sales));
        $this->assertNeedsApproval(fn () => app(RequestInbox::class)->toOrder($r->id, $this->data('15'), $this->sales));
        $this->approve($this->ask());
        $inv = app(QuotationService::class)->toOrder($q->id, $this->data('15'), $this->sales);
        $this->assertSame($inv->id, CreditApproval::sole()->invoice_id);
        $this->assertSame(1, Quotation::count());
    }

    public function test_only_an_approver_decides_once_and_rejecting_needs_a_reason(): void
    {
        $svc = app(CreditApprovalService::class);
        $this->mode('approval');
        $a = $this->ask();
        foreach ([fn () => $svc->approve($a->id, $this->sales), fn () => $svc->reject($a->id, 'x', $this->sales)] as $try) {
            try {
                $try();
                $this->fail('Decided without permission');
            } catch (AuthorizationException) {
            }
        }
        try {
            $svc->reject($a->id, '  ', $this->boss);
            $this->fail('Rejected without a reason');
        } catch (ValidationException) {
        }
        $this->actingAs($this->boss);
        $svc->reject($a->id, 'Pay first', $this->boss);
        try {
            $svc->approve($a->id, $this->boss);
            $this->fail('Decided twice');
        } catch (InvoiceRuleException) {
        }
        $this->approve($b = $this->ask('16'));
        $this->assertSame(['credit.rejected', 'credit.approved'], AuditLog::where('action', 'like', 'credit.%')->orderBy('id')->pluck('action')->all());
        $this->assertSame('approved', $b->fresh()->status);
    }

    public function test_page_shows_own_requests_to_staff_and_all_to_approvers(): void
    {
        $this->mode('approval');
        $this->ask('15', 'mine');
        $colleague = $this->userWith(['invoice.create']);
        $this->ask('17', 'theirs', $colleague);
        Livewire::test(Approvals::class)->assertSee('mine')->assertDontSee('theirs')->assertDontSee('wire:click="approve(', false);
        $id = CreditApproval::where('note', 'theirs')->value('id');
        Livewire::test(Approvals::class)->call('openReject', $id)->assertForbidden();

        $this->actingAs($this->boss);
        Livewire::test(Approvals::class)->assertSee('mine')->assertSee('theirs')
            ->call('approve', $id)->assertDontSee('theirs')->call('show', 'approved')->assertSee('theirs')
            ->call('show', 'pending')->call('openReject', CreditApproval::where('note', 'mine')->value('id'))->call('reject')->assertHasErrors('reason')
            ->set('reason', 'No')->call('reject')->assertHasNoErrors()->assertSee(__('credit.empty'));

        $this->actingAs($this->userWith(['product.view']));
        $this->get('/credit-approvals')->assertForbidden();
    }

    public function test_menu_follows_mode_and_permission(): void
    {
        $this->mode('approval');
        $this->ask();
        $this->get('/credit-approvals')->assertOk()->assertDontSee('data-waiting="credit"', false);
        $this->actingAs($this->boss)->get('/credit-approvals')->assertOk()->assertSee('data-waiting="credit"', false);
        $this->mode('warn');
        $this->get('/credit-approvals')->assertOk()->assertDontSee('data-waiting="credit"', false);
    }

    public function test_order_form_asks_waits_and_saves(): void
    {
        $this->mode('approval');
        $form = Livewire::test(OrderForm::class)->call('pickRetailer', $this->shop->id)->call('addProduct', $this->soap->id);
        $form->set('rows.0.quantity', '15')->assertSee(__('credit.hint.approval'))
            ->call('save')->assertSet('approvalOpen', true)->assertSee(__('credit.needed'))
            ->set('approvalNote', str_repeat('x', 256))->call('askApproval')->assertHasErrors('approvalNote')
            ->set('approvalNote', 'Eid')->call('askApproval')->assertSet('approvalOpen', false)->assertSee(__('credit.waiting'));
        $a = CreditApproval::sole();
        $this->assertSame(['150.00', 'Eid'], [$a->credit_amount, $a->note]);
        app(CreditApprovalService::class)->reject($a->id, 'Pay first', $this->boss);
        $form->call('$refresh')->assertSee('Pay first')->call('save')->assertSet('approvalOpen', true)->call('askApproval');
        $this->approve(CreditApproval::latest('id')->first());
        $form->call('$refresh')->assertSee(__('credit.ready'))->call('save')->assertHasNoErrors();
        $this->assertSame(1, Invoice::count());
    }

    public function test_pos_asks_waits_and_saves(): void
    {
        $this->mode('approval');
        $cart = ['retailer_id' => $this->shop->id, 'token' => (string) Str::uuid(), 'items' => [['unit_id' => $this->soap->id, 'quantity' => '15', 'unit_price' => '10', 'discount' => '0']],
            'discount_type' => 'fixed', 'discount_value' => '0', 'received' => '0', 'confirmed' => true];
        $pos = Livewire::test(Pos::class);
        $this->assertSame('approval', $this->rpc($pos, 'save', $cart)['status']);
        $res = $this->rpc($pos, 'askApproval', $cart, 'Eid');
        $this->assertSame(['ok', 'pending'], [$res['status'], $res['approval']['state']]);
        $this->approve(CreditApproval::sole());
        $this->assertSame('approved', $this->rpc($pos, 'approvalStatus', $res['approval']['id'])['state']);
        $this->assertSame('ok', $this->rpc($pos, 'save', $cart)['status']);
        $this->assertSame(1, Invoice::count());
        $this->actingAs($this->boss);
        $this->assertNull($this->rpc(Livewire::test(Pos::class), 'approvalStatus', $res['approval']['id']));
    }

    public function test_settings_page_saves_only_known_rules(): void
    {
        $this->get('/settings/credit')->assertForbidden();
        $this->actingAs($this->userWith(['settings.manage']));
        $this->get('/settings/credit')->assertOk();
        Livewire::test(CreditSettings::class)->assertSet('mode', 'warn')->set('mode', 'nonsense')->call('save')->assertHasErrors()
            ->set('mode', 'block')->call('save')->assertHasNoErrors();
        $this->assertSame('block', app(SettingService::class)->string('credit_limit_mode'));
    }

    public function test_an_installed_shops_manager_gets_the_permission(): void
    {
        $manager = Role::where('name', 'Manager')->sole();
        $manager->permissions()->detach(Permission::where('key', 'credit.approve')->value('id'));
        $file = database_path('migrations/2027_01_07_000001_create_credit_approvals_table.php');
        (require $file)->down();
        (require $file)->up();
        $this->assertTrue($manager->permissions()->where('key', 'credit.approve')->exists());
        $this->assertFalse(Role::where('name', 'Sales')->sole()->permissions()->where('key', 'credit.approve')->exists());
    }
}
