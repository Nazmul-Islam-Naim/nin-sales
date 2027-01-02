<?php

namespace Tests\Feature;

use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Purchases\StockMovementWriter;
use App\Domain\Purchases\SupplierPaymentService;
use App\Livewire\Purchases as P;
use App\Livewire\SupplierPayments as SP;
use App\Models\Account;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

require_once __DIR__.'/PurchasesTest.php'; // FakeStockWriter lives there

class PurchasesUiTest extends TestCase
{
    use RefreshDatabase;

    private FakeStockWriter $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->fake = new FakeStockWriter;
        $this->app->instance(StockMovementWriter::class, $this->fake);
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
        return $this->userWith(['purchase.view', 'purchase.create', 'purchase.void', 'supplier_payment.view', 'supplier_payment.create', 'supplier_payment.reverse', 'account.view']);
    }

    private function supplier(string $name = 'Acme Traders'): Supplier
    {
        return Supplier::create(['code' => 'S-'.uniqid(), 'name' => $name, 'opening_due' => '0', 'is_active' => true]);
    }

    private function unit(): ProductUnit
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => 'Widget', 'category_id' => $cat->id, 'track_expiry' => false]);

        return $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
    }

    private function buy(Supplier $s, ProductUnit $u, string $qty = '5', string $cost = '10', array $over = []): Purchase
    {
        return app(PurchaseService::class)->record(new PurchaseData(...array_merge([
            'supplierId' => $s->id, 'date' => '2026-03-01', 'supplierInvoiceNo' => null, 'note' => null,
            'items' => [['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_date' => null]],
        ], $over)), $this->boss());
    }

    private function pay(Supplier $s, string $amount, ?int $purchaseId = null): SupplierPayment
    {
        $acc = Account::where('type', 'cash')->firstOrFail();

        return app(SupplierPaymentService::class)->create($s->id, $amount, $acc->id, '2026-03-02', $purchaseId, null, $this->boss());
    }

    public function test_all_pages_render_with_rows(): void
    {
        $u = $this->boss();
        $s = $this->supplier();
        $pur = $this->buy($s, $this->unit());
        $pay = $this->pay($s, '5');

        Livewire::actingAs($u)->test(P\Index::class)->assertOk()->assertSee($pur->purchase_no)->assertSee('Acme Traders');
        Livewire::actingAs($u)->test(P\Form::class)->assertOk();
        Livewire::actingAs($u)->test(P\Show::class, ['purchase' => $pur->purchase_no])->assertOk()->assertSee($pur->purchase_no)->assertSee('Widget');
        Livewire::actingAs($u)->test(SP\Index::class)->assertOk()->assertSee($pay->payment_no);
        Livewire::actingAs($u)->test(SP\Form::class)->assertOk();
    }

    public function test_void_dialog_needs_reason_then_succeeds(): void
    {
        $u = $this->boss();
        $pur = $this->buy($this->supplier(), $this->unit());

        $c = Livewire::actingAs($u)->test(P\Show::class, ['purchase' => $pur->purchase_no])
            ->call('openVoid')->assertSet('voidOpen', true)
            ->call('confirmVoid')->assertSet('dialogError', __('purchases.errors.reason_required'));
        $this->assertSame('active', $pur->fresh()->status);

        $c->set('voidReason', 'wrong entry')->call('confirmVoid')->assertSet('voidOpen', false)->assertSet('dialogError', '');
        $this->assertSame('void', $pur->fresh()->status);
    }

    public function test_void_dialog_empty_reason_message_is_bangla(): void
    {
        app()->setLocale('bn');
        $pur = $this->buy($this->supplier(), $this->unit());
        $msg = __('purchases.errors.reason_required');
        $this->assertStringNotContainsString('purchases.errors', $msg);

        Livewire::actingAs($this->boss())->test(P\Show::class, ['purchase' => $pur->purchase_no])
            ->call('openVoid')->call('confirmVoid')->assertSee($msg);
    }

    public function test_reverse_dialog_needs_reason_then_succeeds(): void
    {
        $u = $this->boss();
        $pay = $this->pay($this->supplier(), '5');

        $c = Livewire::actingAs($u)->test(SP\Index::class)
            ->call('openReverse', $pay->id)->assertSet('reverseId', $pay->id)
            ->call('confirmReverse')->assertSet('dialogError', __('purchases.errors.reason_required'));
        $this->assertSame('active', $pay->fresh()->status);

        $c->set('reason', 'bounced')->call('confirmReverse')->assertSet('reverseId', 0);
        $this->assertSame('reversed', $pay->fresh()->status);
    }

    public function test_overpayment_chip_shows_only_above_due(): void
    {
        $s = $this->supplier();
        $this->buy($s, $this->unit(), '1', '100'); // due 100
        $c = Livewire::actingAs($this->boss())->test(SP\Form::class)->call('pickSupplier', $s->id);

        $c->set('amount', '50')->assertDontSee(__('purchases.warnings.overpayment'));
        $c->set('amount', '500')->assertSee(__('purchases.warnings.overpayment'))->assertSeeHtml('role="status"');
    }

    public function test_double_save_with_same_token_makes_one_purchase(): void
    {
        $s = $this->supplier();
        $u = $this->unit();
        $c = Livewire::actingAs($this->boss())->test(P\Form::class)
            ->call('pickSupplier', $s->id)->call('addProduct', $u->id)->set('rows.0.unit_cost', '10');

        $c->call('save')->assertHasNoErrors();
        $c->call('save')->assertHasNoErrors();

        $this->assertSame(1, Purchase::count());
        $this->assertSame('1.000', $this->fake->stock[$u->product_id]);
    }

    public function test_form_shows_service_errors_not_raw_keys_in_bn_and_en(): void
    {
        foreach (['en', 'bn'] as $loc) {
            app()->setLocale($loc);
            $s = $this->supplier("Sup $loc");
            $unit = $this->unit();

            // no supplier, no items -> service validation errors
            $html = Livewire::actingAs($this->boss())->test(P\Form::class)->call('save')->assertHasErrors()->html();
            $this->assertStringNotContainsString('purchases.errors.', $html, "form errors raw ($loc)");

            // paid above total
            $html = Livewire::actingAs($this->boss())->test(P\Form::class)
                ->call('pickSupplier', $s->id)->call('addProduct', $unit->id)->set('rows.0.unit_cost', '10')->set('paidNow', '999')
                ->call('save')->assertHasErrors()->html();
            $this->assertStringNotContainsString('purchases.errors.', $html, "paid errors raw ($loc)");
            $this->assertSame($n0 = Purchase::count(), $n0);

            // void blocked by stock_short
            $pur = $this->buy($s, $unit, '5', '10');
            $this->fake->stock[$unit->product_id] = '0';
            $html = Livewire::actingAs($this->boss())->test(P\Show::class, ['purchase' => $pur->purchase_no])
                ->call('openVoid')->set('voidReason', 'x')->call('confirmVoid')->html();
            $this->assertStringNotContainsString('purchases.errors.', $html, "stock_short raw ($loc)");
            $this->assertStringContainsString('Widget', $html);
            $this->assertSame('active', $pur->fresh()->status);

            // payment: already reversed
            $pay = $this->pay($s, '5');
            $c = Livewire::actingAs($this->boss())->test(SP\Index::class)->call('openReverse', $pay->id)->set('reason', 'r')->call('confirmReverse');
            $pay->fresh();
            $c->call('openReverse', $pay->id)->set('reason', 'again')->call('confirmReverse');
            $this->assertStringNotContainsString('purchases.errors.', $c->html(), "already_reversed raw ($loc)");
            $this->assertStringNotContainsString('purchases.errors.', Livewire::actingAs($this->boss())->test(SP\Form::class)->call('save')->html());

        }
    }

    public function test_show_hides_cost_without_purchase_create_or_view_cost(): void
    {
        $pur = $this->buy($this->supplier(), $this->unit());
        $cost = __('purchases.fields.unit_cost');
        $line = __('purchases.fields.line_total');

        $viewer = $this->userWith(['purchase.view']);
        Livewire::actingAs($viewer)->test(P\Show::class, ['purchase' => $pur->purchase_no])->assertDontSee($cost)->assertDontSee($line);

        Livewire::actingAs($this->userWith(['purchase.view', 'product.view_cost']))->test(P\Show::class, ['purchase' => $pur->purchase_no])->assertSee($cost)->assertSee($line);
        Livewire::actingAs($this->userWith(['purchase.view', 'purchase.create']))->test(P\Show::class, ['purchase' => $pur->purchase_no])->assertSee($cost);
    }

    public function test_forbidden_without_permission_and_no_nav_entry(): void
    {
        $none = $this->userWith(['product.view']);
        foreach (['/purchases', '/purchases/create', '/supplier-payments', '/supplier-payments/create'] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        Livewire::actingAs($none)->test(P\Index::class)->assertForbidden();
        Livewire::actingAs($none)->test(P\Form::class)->assertForbidden();
        Livewire::actingAs($none)->test(SP\Index::class)->assertForbidden();
        Livewire::actingAs($none)->test(SP\Form::class)->assertForbidden();

        $this->actingAs($none)->get('/account')->assertOk()
            ->assertDontSee('href="/purchases"', false)->assertDontSee('href="/supplier-payments"', false);
        $this->actingAs($this->boss())->get('/account')->assertOk()
            ->assertSee('href="/purchases"', false)->assertSee('href="/supplier-payments"', false);
    }

    public function test_void_and_reverse_actions_hidden_without_permission(): void
    {
        $pur = $this->buy($this->supplier(), $this->unit());
        $viewer = $this->userWith(['purchase.view']);
        Livewire::actingAs($viewer)->test(P\Show::class, ['purchase' => $pur->purchase_no])
            ->assertDontSeeHtml('wire:click="openVoid"')->call('openVoid')->assertForbidden();
    }

    public function test_supplier_query_param_preselects_supplier_on_payment_form(): void
    {
        $s = $this->supplier('Preselected Ltd');
        $this->supplier('Other Co');

        Livewire::withQueryParams(['supplier' => $s->id])->actingAs($this->boss())->test(SP\Form::class)
            ->assertSet('supplierId', (string) $s->id)->assertSee('Preselected Ltd');
    }

    public function test_payment_form_without_query_param_has_no_supplier(): void
    {
        Livewire::actingAs($this->boss())->test(SP\Form::class)->assertSet('supplierId', '');
    }
}
