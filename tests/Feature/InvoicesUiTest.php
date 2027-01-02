<?php

namespace Tests\Feature;

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceDeliveryCheck;
use App\Domain\Invoices\InvoiceReturnCheck;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NoInvoiceReturnCheck;
use App\Domain\Invoices\NoPaymentRecorder;
use App\Domain\Invoices\PaymentRecorder;
use App\Domain\Retailers\BalanceSourceRegistry;
use App\Domain\Stock\StockWriter;
use App\Livewire\Invoices as I;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\User;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

require_once __DIR__.'/InvoicesTest.php'; // FakePaymentRecorder, FakePaidSource live there

class InvoicesUiTest extends TestCase
{
    use DatabaseMigrations; // same reason as InvoicesTest: real level-0 connection for numbers and stock

    private FakePaymentRecorder $pay;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->pay = new FakePaymentRecorder;
        $this->app->instance(PaymentRecorder::class, $this->pay);
        app(BalanceSourceRegistry::class)->register(new FakePaidSource($this->pay));
        $this->boss = $this->userWith(['invoice.view', 'invoice.create', 'invoice.void', 'invoice.change_price', 'product.view_cost', 'stock.view']);
        $this->actingAs($this->boss); // StockWriter needs an authenticated user for lot setup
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

    /** @return array{0: Product, 1: ProductUnit} product and its piece unit (list 8) */
    private function product(string $sku = 'P1', string $avg = '5'): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => $sku, 'name_en' => $sku, 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => $avg]);

        return [$p, $piece];
    }

    private function lot(Product $p, string $qty): StockLot
    {
        return DB::transaction(fn () => app(StockWriter::class)->receive($p, $qty, null, 'opening', null, '5'));
    }

    private function retailer(string $limit = '100000', string $opening = '0'): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => $limit, 'opening_due' => $opening, 'is_active' => true]);
    }

    private function make(Retailer $r, ProductUnit $u, string $qty = '2', string $cost = '5.5'): Invoice
    {
        DB::table('products')->where('id', $u->product_id)->update(['avg_cost' => $cost]);

        return app(InvoiceService::class)->create(new InvoiceData(retailerId: $r->id, date: '2026-12-15', items: [
            ['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_price' => '8', 'discount_amount' => '0'],
        ]), $this->boss);
    }

    private function form(?User $u = null, ?Retailer $r = null, ?ProductUnit $unit = null)
    {
        $c = Livewire::actingAs($u ?? $this->boss)->test(I\Form::class);
        if ($r) {
            $c->call('pickRetailer', $r->id);
        }
        if ($unit) {
            $c->call('addProduct', $unit->id);
        }

        return $c;
    }

    public function test_all_pages_render_with_rows_badges_and_over_limit_flag(): void
    {
        [$p, $piece] = $this->product('SOAP');
        $this->lot($p, '100');
        $r = $this->retailer('10', '0');
        $inv = app(InvoiceService::class)->create(new InvoiceData($r->id, '2026-12-15', [
            ['product_unit_id' => $piece->id, 'quantity' => '5', 'unit_price' => '8', 'discount_amount' => '0'],
        ], confirmedOverLimit: true), $this->boss);

        Livewire::actingAs($this->boss)->test(I\Index::class)->assertOk()->assertSee($inv->invoice_no)->assertSee($r->shop_name)
            ->assertSee(__('invoices.status.active'))->assertSee(__('invoices.status.over_limit'));
        $this->form()->assertOk();
        Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])->assertOk()
            ->assertSee($inv->invoice_no)->assertSee('SOAP')->assertSee(__('invoices.status.over_limit'));
    }

    public function test_short_stock_shows_a_bangla_message_naming_product_and_available_quantity(): void
    {
        app()->setLocale('bn');
        [$p, $piece] = $this->product('SOAP');
        $this->lot($p, '5');
        $r = $this->retailer();

        $c = $this->form($this->boss, $r, $piece)->set('rows.0.quantity', '10')->call('save');
        $html = $c->html();

        $this->assertSame(0, Invoice::count());
        $this->assertStringContainsString('স্টক যথেষ্ট নয়', $html);
        $this->assertStringContainsString('SOAP', $html);
        $this->assertStringContainsString('5', $html);
        $this->assertStringNotContainsString('invoices.errors', $html);
    }

    public function test_price_field_cannot_be_changed_without_change_price_permission(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '50');
        $r = $this->retailer();
        $clerk = $this->userWith(['invoice.create', 'invoice.view']);

        $c = $this->form($clerk, $r, $piece)->assertDontSeeHtml('name="price-0"');
        $c->set('rows.0.unit_price', '1')->set('rows.0.quantity', '2')->call('save');

        $item = InvoiceItem::sole();
        $this->assertSame('8.00', (string) $item->unit_price, 'forged price ignored, list price used');
        $this->assertSame('default', $item->price_source);

        $this->form($this->boss, $r, $piece)->assertSeeHtml('name="price-0"');
    }

    public function test_over_limit_opens_dialog_and_confirm_saves_with_over_limit_flag(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '500');
        $r = $this->retailer('100', '50');

        $c = $this->form($this->boss, $r, $piece)->set('rows.0.quantity', '10')->call('save')
            ->assertSet('confirmOpen', true)->assertSee(__('invoices.actions.confirm_save'));
        $this->assertSame(0, Invoice::count());

        $c->call('confirmAndSave')->assertRedirect();
        $inv = Invoice::sole();
        $this->assertTrue($inv->over_limit);
        $this->assertSame('130.00', bcadd((string) $inv->due_before, (string) $inv->total, 2));
    }

    public function test_below_cost_warning_only_for_users_who_can_see_cost(): void
    {
        [$p, $piece] = $this->product('P1', '5');
        $r = $this->retailer();
        $warn = __('invoices.warnings.below_cost', ['products' => 'P1']);

        $this->form($this->boss, $r, $piece)->set('rows.0.unit_price', '4')->assertSee($warn);
        $seller = $this->userWith(['invoice.create', 'invoice.view', 'invoice.change_price']);
        $html = $this->form($seller, $r, $piece)->set('rows.0.unit_price', '4')->assertDontSee($warn)->html();
        $this->assertStringNotContainsString(__('invoices.warnings.below_cost', ['products' => '']), $html);
    }

    public function test_cost_is_absent_from_html_and_livewire_state_without_view_cost(): void
    {
        [$p, $piece] = $this->product('P1');
        $this->lot($p, '50');
        $r = $this->retailer();
        $inv = $this->make($r, $piece, '2', '5.5000');
        $viewer = $this->userWith(['invoice.view']);

        $show = Livewire::actingAs($viewer)->test(I\Show::class, ['invoice' => $inv->invoice_no])->assertOk();
        $form = $this->form($this->userWith(['invoice.create']), $r, $piece)->set('rows.0.quantity', '2');
        $index = Livewire::actingAs($viewer)->test(I\Index::class);

        foreach (['show' => $show, 'form' => $form, 'index' => $index] as $name => $c) {
            $html = $c->html();
            $state = json_encode($c->instance()->all()).json_encode($c->snapshot);
            foreach ([$html, $state] as $where => $blob) {
                foreach (['cost_at_sale', 'avg_cost', 'unit_cost', '5.5000'] as $needle) {
                    $this->assertStringNotContainsString($needle, $blob, "$name leaks $needle (".($where ? 'state' : 'html').')');
                }
            }
        }
        $show->assertDontSee(__('invoices.fields.profit'));

        // control: a cost user does see the cost columns
        Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])->assertSee(__('invoices.fields.profit'));
    }

    public function test_double_save_with_the_same_token_makes_one_invoice(): void
    {
        [$p, $piece] = $this->product();
        $lot = $this->lot($p, '10');
        $r = $this->retailer();

        $c = $this->form($this->boss, $r, $piece)->set('rows.0.quantity', '3');
        $c->call('save')->assertHasNoErrors();
        $c->call('save')->assertHasNoErrors();

        $this->assertSame(1, Invoice::count());
        $this->assertSame('7.000', (string) $lot->fresh()->quantity);
    }

    public function test_void_dialog_empty_reason_shows_bangla_then_reason_succeeds(): void
    {
        app()->setLocale('bn');
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $inv = $this->make($this->retailer(), $piece);

        $c = Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])
            ->call('openVoid')->assertSet('voidOpen', true)->call('confirmVoid')
            ->assertSet('dialogError', 'কারণ লিখতে হবে।')->assertSee('কারণ লিখতে হবে।');
        $this->assertSame('active', $inv->fresh()->status);

        $c->set('voidReason', 'wrong entry')->call('confirmVoid')->assertSet('voidOpen', false)->assertSet('dialogError', '');
        $this->assertSame('void', $inv->fresh()->status);
    }

    public function test_void_errors_credit_note_and_delivery_show_bangla_text(): void
    {
        app()->setLocale('bn');
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $inv = $this->make($this->retailer(), $piece);

        $this->app->bind(InvoiceReturnCheck::class, fn () => new class implements InvoiceReturnCheck
        {
            public function hasActiveCreditNote(Invoice $i): bool
            {
                return true;
            }
        });
        $html = Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])
            ->call('openVoid')->set('voidReason', 'x')->call('confirmVoid')->html();
        $this->assertStringContainsString('সক্রিয় ক্রেডিট নোট আছে', $html);
        $this->assertStringNotContainsString('invoices.errors', $html);
        $this->app->bind(InvoiceReturnCheck::class, NoInvoiceReturnCheck::class);

        foreach (['cancel_first' => 'ডেলিভারি বাতিল করুন', 'delivered' => 'ক্রেডিট নোট ব্যবহার করুন'] as $blocker => $text) {
            $this->app->bind(InvoiceDeliveryCheck::class, fn () => new class($blocker) implements InvoiceDeliveryCheck
            {
                public function __construct(private string $b) {}

                public function blocker(Invoice $i): ?string
                {
                    return $this->b;
                }
            });
            $html = Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])
                ->call('openVoid')->set('voidReason', 'x')->call('confirmVoid')->html();
            $this->assertStringContainsString($text, $html);
            $this->assertStringNotContainsString('invoices.errors', $html);
            $this->assertSame('active', $inv->fresh()->status);
        }
    }

    public function test_forbidden_without_permission_and_no_nav_entry_or_buttons(): void
    {
        [$p, $piece] = $this->product();
        $this->lot($p, '10');
        $inv = $this->make($this->retailer(), $piece);
        $none = $this->userWith(['product.view']);

        foreach (['/invoices', '/orders/create', '/invoices/'.$inv->invoice_no] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        Livewire::actingAs($none)->test(I\Index::class)->assertForbidden();
        Livewire::actingAs($none)->test(I\Form::class)->assertForbidden();
        Livewire::actingAs($none)->test(I\Show::class, ['invoice' => $inv->invoice_no])->assertForbidden();

        $this->actingAs($none)->get('/account')->assertOk()->assertDontSee('href="/invoices"', false)->assertDontSee('href="/orders/create"', false);
        $this->actingAs($this->boss)->get('/account')->assertOk()->assertSee('href="/invoices"', false)->assertSee('href="/orders/create"', false);

        // Void button only with invoice.void; New order button only with invoice.create
        $viewer = $this->userWith(['invoice.view']);
        Livewire::actingAs($viewer)->test(I\Show::class, ['invoice' => $inv->invoice_no])
            ->assertDontSeeHtml('wire:click="openVoid"')->call('openVoid')->assertForbidden();
        Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])->assertSeeHtml('wire:click="openVoid"');
        Livewire::actingAs($viewer)->test(I\Index::class)->assertDontSeeHtml('/orders/create');
        Livewire::actingAs($this->boss)->test(I\Index::class)->assertSeeHtml('/orders/create');
    }

    public function test_paid_now_field_follows_payment_recorder_availability(): void
    {
        [$p, $piece] = $this->product();
        $r = $this->retailer();

        $this->form($this->boss, $r, $piece)->assertSeeHtml('name="paidNow"')->assertSee(__('invoices.fields.paid_now'));

        $this->app->forgetInstance(PaymentRecorder::class);
        $this->app->bind(PaymentRecorder::class, NoPaymentRecorder::class);
        $this->assertFalse(app(PaymentRecorder::class)->isAvailable());
        $this->form($this->boss, $r, $piece)->assertDontSeeHtml('name="paidNow"')->assertDontSee(__('invoices.fields.paid_now'));
    }

    public function test_retailer_query_param_preselects_the_retailer(): void
    {
        $r = $this->retailer();
        $this->retailer();

        $this->form()->assertSet('retailerId', '');
        Livewire::withQueryParams(['retailer' => $r->id])->actingAs($this->boss)->test(I\Form::class)
            ->assertSet('retailerId', (string) $r->id)->assertSee($r->shop_name);
    }

    public function test_no_raw_invoice_keys_in_bn_and_en(): void
    {
        [$p, $piece] = $this->product('SOAP');
        $this->lot($p, '5');
        $r = $this->retailer('10', '0');
        $inv = $this->make($r, $piece, '1');
        $this->app->forgetInstance(InvoiceService::class);
        $raw = '/invoices\.(title|subtitle|fields|actions|status|warnings|errors|empty|toast)\./';

        foreach (['en', 'bn'] as $loc) {
            app()->setLocale($loc);
            $blobs = [
                Livewire::actingAs($this->boss)->test(I\Index::class)->html(),
                Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->invoice_no])->call('openVoid')->call('confirmVoid')->html(),
                $this->form($this->boss, $r, $piece)->html(),
                $this->form($this->boss, $r, $piece)->set('rows.0.quantity', '50')->call('save')->html(), // short stock
                $this->form($this->boss, $r, $piece)->set('rows.0.quantity', 'abc')->call('save')->html(), // invalid
                $this->form($this->boss)->call('save')->html(), // nothing picked
                $this->form($this->boss, $r, $piece)->set('rows.0.quantity', '4')->call('save')->html(), // over limit dialog
            ];
            foreach ($blobs as $i => $html) {
                $this->assertDoesNotMatchRegularExpression($raw, $html, "raw key in blob $i ($loc)");
            }
        }
    }
}
