<?php

namespace Tests\Feature;

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Quotations\QuotationRuleException;
use App\Domain\Quotations\QuotationService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Shop\RequestInbox;
use App\Domain\Stock\StockWriter;
use App\Livewire\Inbox;
use App\Livewire\Invoices\Form as OrderForm;
use App\Livewire\Quotations;
use App\Livewire\Retailers\Form as RetailerForm;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Quotation;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

// spec: 030-inbox-and-quotation
class InboxAndQuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    private ProductUnit $soap;

    private ProductUnit $tea;

    private Retailer $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->sales = $this->userWith(['inbox.manage', 'quotation.view', 'quotation.create', 'invoice.view', 'invoice.create', 'invoice.change_price', 'invoice.print', 'retailer.view', 'retailer.update']);
        $this->actingAs($this->sales);
        $this->soap = $this->product('Soap');
        $this->tea = $this->product('Tea');
        $this->shop = Retailer::create(['code' => 'R-1', 'shop_name' => 'Karim Store', 'phone' => '01712345678', 'credit_limit' => '100000', 'opening_due' => '0', 'is_active' => true]);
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

    private function product(string $name): ProductUnit
    {
        $p = Product::create(['sku' => 'S-'.$name, 'name_en' => $name, 'category_id' => Category::firstOrCreate(['name_en' => 'Cat'])->id]);
        $unit = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, '3.77'));

        return $unit;
    }

    private function request(array $with = [], ?array $units = null): WebsiteRequest
    {
        $r = WebsiteRequest::create($with + ['reference' => 'W-'.Str::upper(Str::random(8)), 'type' => 'order', 'name' => 'Karim', 'phone' => '01712345678', 'submit_token' => (string) Str::uuid()]);
        if (isset($with['status'])) {
            $r->forceFill(['status' => $with['status']])->save();
        }
        foreach ($units ?? [$this->soap, $this->tea] as $u) {
            $r->items()->create(['product_id' => $u->product_id, 'product_unit_id' => $u->id, 'product_name' => $u->product->name_en, 'unit_name' => 'Piece', 'qty' => '12', 'mrp' => '10']);
        }

        return $r->fresh();
    }

    private function data(string $price = '8', array $with = []): InvoiceData
    {
        return new InvoiceData(...$with + ['retailerId' => $this->shop->id, 'date' => '2027-01-02', 'items' => [
            ['product_unit_id' => $this->soap->id, 'quantity' => '10', 'unit_price' => $price, 'discount_amount' => '2'],
        ]]);
    }

    private function quote(string $price = '8', array $with = [], ?int $requestId = null): Quotation
    {
        return app(QuotationService::class)->create($this->data($price, $with), '2027-01-09', $requestId, $this->sales);
    }

    private function due(): string
    {
        return app(RetailerBalance::class)->for([$this->shop->id])[$this->shop->id]['due'];
    }

    private function assertRule(string $key, callable $f): void
    {
        try {
            $f();
            $this->fail("expected $key");
        } catch (QuotationRuleException $e) {
            $this->assertSame($key, $e->getMessage());
        }
    }

    public function test_pages_and_menu_need_their_permissions(): void
    {
        $r = $this->request();
        $q = $this->quote();
        $urls = ['/inbox', "/inbox/{$r->id}", '/quotations', '/quotations/create', "/quotations/{$q->id}", "/quotations/{$q->id}/print"];
        foreach ($urls as $u) {
            $this->get($u)->assertOk();
        }
        $this->get('/inbox')->assertSee('href="/quotations"', false)->assertSee('data-waiting="inbox"', false);

        $this->actingAs($this->userWith(['invoice.view', 'invoice.create', 'invoice.print']));
        foreach ($urls as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->get('/invoices')->assertOk()->assertDontSee('href="/inbox"', false)->assertDontSee('href="/quotations"', false)->assertDontSee('data-waiting="inbox"', false);
        $this->get("/orders/create?request={$r->id}")->assertForbidden();
        $this->get("/orders/create?quotation={$q->id}")->assertForbidden();
        $this->actingAs($this->userWith(['quotation.view']))->get('/quotations/create')->assertForbidden();
    }

    public function test_inbox_filters_by_state_type_and_search(): void
    {
        $a = $this->request(['name' => 'Alpha', 'reference' => 'W-AB9CDEFG']);
        $b = $this->request(['name' => 'Beta', 'type' => 'quotation', 'status' => 'contacted', 'phone' => '01999999999']);
        $c = Livewire::test(Inbox\Index::class)->assertSee('Alpha')->assertSee('Beta');
        $c->set('status', 'contacted')->assertDontSee('Alpha')->assertSee('Beta');
        $c->set('status', '')->set('type', 'order')->assertSee('Alpha')->assertDontSee('Beta');
        $c->set('type', '')->set('search', '0199999')->assertDontSee('Alpha')->assertSee('Beta');
        $c->set('search', $a->reference)->assertSee('Alpha')->assertDontSee('Beta');
        $this->assertSame(1, RequestInbox::newCount());
    }

    public function test_state_and_note_change_is_audited_and_an_invoiced_request_keeps_its_state(): void
    {
        $r = $this->request();
        Livewire::test(Inbox\Show::class, ['request' => $r->id])->set('status', 'contacted')->set('staffNote', 'Will call back')->call('save')->assertHasNoErrors();
        $this->assertSame(['contacted', 'Will call back', $this->sales->id], array_values($r->fresh()->only(['status', 'staff_note', 'handled_by'])));
        $this->assertSame(1, AuditLog::where('action', 'website_request.updated')->count());
        Livewire::test(Inbox\Show::class, ['request' => $r->id])->set('status', 'hacked')->call('save')->assertHasErrors('status');
        Livewire::test(Inbox\Show::class, ['request' => $r->id])->set('staffNote', str_repeat('x', 1001))->call('save')->assertHasErrors('staff_note');

        app(RequestInbox::class)->toOrder($r->id, $this->data(), $this->sales);
        Livewire::test(Inbox\Show::class, ['request' => $r->id])->set('status', 'new')->call('save')->assertHasErrors('status');
        $this->assertSame('done', $r->fresh()->status);
    }

    public function test_retailer_is_matched_picked_or_created_from_the_request(): void
    {
        Livewire::test(Inbox\Show::class, ['request' => $this->request()->id])->assertSee('Karim Store')->assertSee(__('inbox.matched'));

        $r = $this->request(['phone' => '01888888888', 'shop_name' => 'New Shop', 'address' => 'Road 1']);
        Livewire::test(Inbox\Show::class, ['request' => $r->id])->assertSee(__('inbox.no_retailer'))->set('picking', true)->set('retailerSearch', 'Karim')->call('pickRetailer', $this->shop->id);
        $this->assertSame($this->shop->id, $r->fresh()->retailer_id);

        $r->update(['retailer_id' => null]);
        $form = Livewire::withQueryParams(['request' => (string) $r->id])->test(RetailerForm::class)
            ->assertSet('shopName', 'New Shop')->assertSet('ownerName', 'Karim')->assertSet('phone', '01888888888')->assertSet('address', 'Road 1');
        $form->call('save')->assertHasNoErrors()->assertRedirect("/inbox/{$r->id}");
        $this->assertSame('New Shop', $r->fresh()->retailer->shop_name);
    }

    public function test_request_fills_both_forms_and_names_unavailable_products(): void
    {
        $this->tea->product->update(['is_active' => false]);
        $r = $this->request();
        foreach ([OrderForm::class, Quotations\Form::class] as $form) {
            $c = Livewire::withQueryParams(['request' => (string) $r->id])->test($form)->assertSet('retailerId', (string) $this->shop->id)->assertSee('Tea (Piece)');
            $this->assertSame([[(string) $this->soap->id, '12']], array_map(fn ($x) => [$x['unit_id'], $x['quantity']], $c->get('rows')));
        }
        $r->update(['status' => 'cancelled']);
        $this->get("/orders/create?request={$r->id}")->assertNotFound();
    }

    public function test_quotation_matches_invoice_totals_and_moves_no_stock_or_due(): void
    {
        $moves = StockMovement::count();
        $r = $this->request(['type' => 'quotation']);
        $c = Livewire::withQueryParams(['request' => (string) $r->id])->test(Quotations\Form::class)->assertSet('validUntil', '2027-01-09')
            ->set('rows.0.quantity', '500')->set('rows.0.unit_price', '7.35')->set('discountType', 'percent')->set('discountValue', '5')->call('save')->assertHasNoErrors();
        $q = Quotation::sole();
        $c->assertRedirect("/quotations/{$q->id}");
        $this->assertSame('QT-000001', $q->quotation_no);
        $this->assertSame('3582.45', $q->total); // (500 x 7.35 + 12 x 8) less 5%; 500 is more than the stock, which an offer may be
        $this->assertSame([$moves, '0.00', 0, 'contacted'], [StockMovement::count(), $this->due(), Invoice::count(), $r->fresh()->status]);

        $pair = fn ($d) => $d->only(['subtotal', 'discount_total', 'vat_total', 'total']);
        $this->assertEquals($pair($this->quote('7.77')), $pair(app(InvoiceService::class)->create($this->data('7.77'), $this->sales)));
    }

    public function test_valid_until_cannot_be_before_the_date(): void
    {
        foreach (['2027-01-01', '', 'soon', '2027-02-31'] as $bad) {
            try {
                app(QuotationService::class)->create($this->data(), $bad, null, $this->sales);
                $this->fail("accepted [$bad]");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('valid_until', $e->errors());
            }
        }
        Livewire::withQueryParams(['request' => (string) $this->request()->id])->test(Quotations\Form::class)->set('validUntil', '2026-12-01')->call('save')->assertHasErrors('validUntil');
        $this->assertSame(0, Quotation::count());
    }

    public function test_changed_price_needs_permission_even_when_forged(): void
    {
        $u = $this->userWith(['quotation.view', 'quotation.create', 'invoice.create', 'inbox.manage']);
        $ask = $this->request();
        $this->actingAs($u);
        Livewire::withQueryParams(['request' => (string) $ask->id])->test(Quotations\Form::class)->set('rows.0.unit_price', '1')->call('save');
        $this->assertSame(0, Quotation::where('total', '<', 100)->count());
        try {
            app(QuotationService::class)->create($this->data('1'), '2027-01-09', null, $u);
            $this->fail('forged price accepted');
        } catch (AuthorizationException|ValidationException) {
            $this->assertSame(0, Quotation::where('subtotal', '10.00')->count());
        }
        $q = $this->quote('5'); // offered by someone who may change prices
        Livewire::withQueryParams(['quotation' => (string) $q->id])->test(OrderForm::class)->assertSet('rows.0.unit_price', '8.00')->assertCount('sourceNotes', 1);
    }

    public function test_order_from_quotation_links_everything_once_and_again_after_void(): void
    {
        $r = $this->request(['type' => 'quotation']);
        $q = $this->quote('7', [], $r->id);
        Livewire::withQueryParams(['quotation' => (string) $q->id])->test(OrderForm::class)->assertSet('rows.0.unit_price', '7.00')->assertSet('rows.0.discount', '2.00')->assertCount('sourceNotes', 0)->call('save')->assertHasNoErrors();
        $inv = Invoice::sole();
        $this->assertSame(['ordered', $inv->id, 'done', $inv->id], [$q->fresh()->status, $q->fresh()->invoice_id, $r->fresh()->status, $r->fresh()->invoice_id]);
        $this->assertSame($q->total, $inv->total);

        $svc = app(QuotationService::class);
        $this->assertRule('quotations.errors.already_ordered', fn () => $svc->toOrder($q->id, $this->data('7'), $this->sales));
        $this->assertRule('inbox.errors.already_done', fn () => app(RequestInbox::class)->toOrder($r->id, $this->data(), $this->sales));
        $this->get("/orders/create?quotation={$q->id}")->assertNotFound();

        app(InvoiceService::class)->void($inv, 'mistake', User::factory()->create(['is_super_admin' => true]));
        $again = $svc->toOrder($q->id, $this->data('7'), $this->sales);
        $this->assertSame([$again->id, $again->id, 2], [$q->fresh()->invoice_id, $r->fresh()->invoice_id, Invoice::count()]);
    }

    public function test_double_submit_makes_one_document(): void
    {
        $token = ['token' => (string) Str::uuid()];
        $q = $this->quote('8', $token);
        $this->assertSame($q->id, $this->quote('8', $token)->id);
        $t2 = ['token' => (string) Str::uuid()];
        $svc = app(QuotationService::class);
        $this->assertSame($svc->toOrder($q->id, $this->data('8', $t2), $this->sales)->id, $svc->toOrder($q->id, $this->data('8', $t2), $this->sales)->id);
        $r = $this->request();
        $t3 = ['token' => (string) Str::uuid()];
        $box = app(RequestInbox::class);
        $this->assertSame($box->toOrder($r->id, $this->data('8', $t3), $this->sales)->id, $box->toOrder($r->id, $this->data('8', $t3), $this->sales)->id);
        $this->assertSame([1, 2], [Quotation::count(), Invoice::count()]);
    }

    public function test_order_must_be_for_the_quoted_retailer_and_a_failed_order_leaves_it_open(): void
    {
        $q = $this->quote();
        $other = Retailer::create(['code' => 'R-2', 'shop_name' => 'Other', 'phone' => '01711111111', 'credit_limit' => '1000', 'opening_due' => '0', 'is_active' => true]);
        $this->assertRule('quotations.errors.other_retailer', fn () => app(QuotationService::class)->toOrder($q->id, $this->data('8', ['retailerId' => $other->id]), $this->sales));
        Livewire::withQueryParams(['quotation' => (string) $q->id])->test(OrderForm::class)->set('rows.0.quantity', '101')->call('save')->assertHasErrors('form');
        $this->assertSame(['open', 0], [$q->fresh()->status, Invoice::count()]);
    }

    public function test_moved_prices_are_shown_and_an_expired_quotation_uses_today(): void
    {
        $q = $this->quote('7');
        $this->soap->update(['wholesale_price' => '9']);
        $form = fn () => Livewire::withQueryParams(['quotation' => (string) $q->id])->test(OrderForm::class);
        $form()->assertSet('rows.0.unit_price', '7.00')->assertCount('sourceNotes', 1);
        Carbon::setTestNow('2027-01-09 23:00:00');
        $this->assertSame('open', $q->fresh()->state());
        Carbon::setTestNow('2027-01-10 00:01:00');
        $this->assertSame('expired', $q->fresh()->state());
        $form()->assertSet('rows.0.unit_price', '9.00')->assertCount('sourceNotes', 2)->assertSee(__('quotations.notes.expired'));
        Livewire::test(Quotations\Index::class)->set('state', 'open')->assertDontSee('QT-000001')->set('state', 'expired')->assertSee('QT-000001');
    }

    public function test_cancel_only_while_open_and_copy_fills_a_new_form(): void
    {
        $q = $this->quote('7');
        Livewire::test(Quotations\Show::class, ['quotation' => $q->id])->call('openCancel')->call('cancel')->assertHasNoErrors();
        $this->assertSame('cancelled', $q->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'quotation.cancelled')->count());
        Livewire::test(Quotations\Show::class, ['quotation' => $q->id])->call('cancel')->assertHasErrors('form');
        $this->assertRule('quotations.errors.not_open', fn () => app(QuotationService::class)->toOrder($q->id, $this->data(), $this->sales));
        Livewire::withQueryParams(['from' => (string) $q->id])->test(Quotations\Form::class)->assertSet('rows.0.unit_price', '7.00')->assertSet('validUntil', '2027-01-09')->call('save')->assertHasNoErrors();
        $this->assertSame(['cancelled', 'open'], Quotation::orderBy('id')->pluck('status')->all());
    }

    public function test_print_and_pages_show_the_offer_without_cost(): void
    {
        $q = $this->quote('7.25', [], $this->request()->id);
        $this->get("/quotations/{$q->id}/print")->assertOk()->assertSee('QT-000001')->assertSee('7.25')->assertSee(__('printing.print.valid_until'))->assertDontSee('3.77');
        $this->get("/quotations/{$q->id}")->assertOk()->assertSee('7.25')->assertDontSee('3.77');
    }

    public function test_migration_gives_an_installed_shop_the_new_keys(): void
    {
        $keys = ['inbox.manage', 'quotation.view', 'quotation.create'];
        $ids = Permission::whereIn('key', $keys)->pluck('id');
        DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        $migration = require database_path('migrations/2027_01_06_000001_create_quotations_and_request_handling.php');
        $migration->down();
        $migration->up();
        foreach (['Manager' => 3, 'Sales' => 3, 'Accountant' => 0] as $role => $n) {
            $this->assertSame($n, Role::where('name', $role)->sole()->permissions()->whereIn('key', $keys)->count(), $role);
        }
    }

    public function test_bangla_and_english_texts_have_the_same_keys_and_no_raw_keys_show(): void
    {
        foreach (['inbox', 'quotations'] as $f) {
            $this->assertSame(array_keys(Arr::dot(require lang_path("bn/$f.php"))), array_keys(Arr::dot(require lang_path("en/$f.php"))));
        }
        $r = $this->request();
        $q = $this->quote('7', [], $r->id);
        foreach (['bn', 'en'] as $l) {
            $this->sales->forceFill(['language' => $l])->save();
            foreach (['/inbox', "/inbox/{$r->id}", '/quotations', "/quotations/{$q->id}", "/quotations/create?from={$q->id}", "/orders/create?quotation={$q->id}"] as $u) {
                $this->assertDoesNotMatchRegularExpression('/>\s*(inbox|quotations|invoices|common|nav)\.[a-z_.]+\s*</', $this->get($u)->assertOk()->getContent(), $u);
            }
        }
    }
}
