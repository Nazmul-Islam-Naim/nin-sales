<?php

namespace Tests\Feature;

use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\StockWriter;
use App\Livewire\CreditNotes as C;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Damage;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\User;
use App\Support\Money;
use App\Support\Numeric;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

// contract: 014-retailer-return-credit-note v1 (plan rows 2, 7, 10, 12, 13)
class CreditNotesUiTest extends TestCase
{
    use DatabaseMigrations; // number allocator needs a real level-0 connection, as in CreditNotesTest

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['credit_note.view', 'credit_note.create', 'credit_note.void', 'invoice.view', 'invoice.create', 'invoice.void', 'product.view_cost', 'stock.view']);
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

    private function retailer(string $name = ''): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => $name ?: 'Shop '.uniqid(), 'phone' => '01'.random_int(100000000, 999999999), 'credit_limit' => '1000000', 'opening_due' => '0', 'is_active' => true]);
    }

    /** @return array{0: Product, 1: ProductUnit, 2: StockLot} piece (price 8), one lot of 100 at cost 5 */
    private function product(string $name = 'Soap'): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => $name, 'category_id' => $cat->id, 'is_active' => true]);
        $piece = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => '5']);
        $lot = DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, '5'));

        return [$p, $piece, $lot];
    }

    private function invoice(Retailer $r, ProductUnit $u, string $qty = '10', array $over = []): Invoice
    {
        return app(InvoiceService::class)->create(new InvoiceData(...array_merge(['retailerId' => $r->id, 'date' => '2026-12-15', 'items' => [
            ['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_price' => '8', 'discount_amount' => '0'],
        ]], $over)), $this->boss);
    }

    private function item(Invoice $inv): InvoiceItem
    {
        return InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->firstOrFail();
    }

    private function ret(Invoice $inv, string $qty, string $mode = 'restock', array $over = []): CreditNote
    {
        return app(CreditNoteService::class)->create(new CreditNoteData(...array_merge(['invoiceId' => $inv->id, 'items' => [
            ['invoice_item_id' => $this->item($inv)->id, 'quantity' => $qty, 'restock' => $mode],
        ]], $over)), $this->boss);
    }

    private function due(Retailer $r): string
    {
        return app(RetailerBalance::class)->for([$r->id])[$r->id]['due'];
    }

    private function form(?Invoice $inv = null, ?User $as = null)
    {
        $c = Livewire::actingAs($as ?? $this->boss);
        if ($inv) {
            $c = $c->withQueryParams(['invoice' => $inv->id]);
        }

        return $c->test(C\Form::class);
    }

    private function show(CreditNote $cn, ?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->boss)->test(C\Show::class, ['credit_note' => $cn->credit_note_no]);
    }

    // 13
    public function test_invoice_is_prefilled_from_query_and_items_table_shows_sold_returned_remaining(): void
    {
        [, $piece] = $this->product('Prefill Soap');
        $inv = $this->invoice($this->retailer('Prefill Store'), $piece, '10');
        $this->ret($inv, '4');

        $c = $this->form($inv)->assertSet('invoiceId', $inv->id)->assertSet('invoiceNo', $inv->invoice_no)
            ->assertSee('Prefill Soap')->assertSee('Prefill Store')
            ->assertSee(__('credit_notes.fields.sold'))->assertSee(__('credit_notes.fields.returned'))->assertSee(__('credit_notes.fields.remaining'));
        $html = $c->html();
        // sold 10, returned 4, remaining 6 are all shown in the row
        $row = $this->rowOf($html, 'Prefill Soap');
        foreach (['10', '4', '6'] as $n) {
            $this->assertStringContainsString(Numeric::format($n), $row, "missing $n");
        }
    }

    private function rowOf(string $html, string $needle): string
    {
        $this->assertSame(1, preg_match('#<tr[^>]*>(?:(?!</tr>).)*'.preg_quote($needle, '#').'.*?</tr>#s', $html, $m), "row $needle");

        return $m[0];
    }

    // 13
    public function test_lookup_by_invoice_number_and_bn_errors_for_unknown_void_and_empty(): void
    {
        [, $piece] = $this->product();
        $r = $this->retailer();
        $ok = $this->invoice($r, $piece, '2');
        $gone = $this->invoice($r, $piece, '2');
        app(InvoiceService::class)->void($gone, 'oops', $this->boss);

        $c = $this->form()->assertSet('invoiceId', 0)->assertSee(__('credit_notes.empty.pick_invoice'));
        $c->call('findInvoice')->assertHasErrors('invoiceNo')->assertSee(__('credit_notes.errors.invoice_missing'));
        $c->set('invoiceNo', 'INV-999999')->call('findInvoice')->assertSet('invoiceId', 0)->assertSee(__('credit_notes.errors.invoice_not_found'));
        $c->set('invoiceNo', $gone->invoice_no)->call('findInvoice')->assertSet('invoiceId', 0)->assertSee(__('credit_notes.errors.invoice_void'));
        $c->set('invoiceNo', strtolower($ok->invoice_no))->call('findInvoice')->assertHasNoErrors()->assertSet('invoiceId', $ok->id);

        // the ?invoice= prefill of a void invoice gives the same error and no table
        $this->form($gone)->assertSet('invoiceId', 0)->assertSee(__('credit_notes.errors.invoice_void'));
        $this->form($ok)->assertSet('invoiceId', $ok->id)->call('changeInvoice')->assertSet('invoiceId', 0);
    }

    // 13
    public function test_preview_shows_total_and_due_after_and_the_advance_note_only_when_due_drops_below_zero(): void
    {
        [, $piece] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, $piece, '10'); // due 80
        $id = $this->item($inv)->id;

        $c = $this->form($inv)->assertDontSee(__('credit_notes.fields.due_after'));
        $c->set("qty.$id", '3')
            ->assertSee(__('credit_notes.fields.due_after'))->assertSee(Money::format('24.00'))->assertSee(Money::format('56.00'))
            ->assertDontSee(__('credit_notes.warnings.advance'));
        $c->set("qty.$id", '10')->assertSee(Money::format('80.00'))->assertDontSee(__('credit_notes.warnings.advance'));

        $paid = $this->invoice($this->retailer(), $piece, '10', ['paidAmount' => '80']); // due 0: any credit is an advance
        $this->form($paid)->set('qty.'.$this->item($paid)->id, '10')->assertSee(__('credit_notes.warnings.advance'));
    }

    // 2
    public function test_quantity_above_remaining_gives_a_bn_error_with_item_and_remaining_filled_in(): void
    {
        [, $piece, $lot] = $this->product('Limit Soap');
        $r = $this->retailer();
        $inv = $this->invoice($r, $piece, '10');
        $this->ret($inv, '8');
        $id = $this->item($inv)->id;

        $c = $this->form($inv)->set("qty.$id", '3')->call('save');
        $msg = __('credit_notes.errors.exceeds_returnable', ['item' => 'Limit Soap', 'remaining' => '2']);
        $c->assertSet('savedNo', '')->assertSee($msg);
        $html = $c->html();
        $this->assertStringNotContainsString(':item', $html);
        $this->assertStringNotContainsString(':remaining', $html);
        $this->assertStringContainsString('Limit Soap', $msg);
        $this->assertStringContainsString('at most 2.', $msg);
        $this->assertSame(1, CreditNote::count());
        $this->assertSame('98.000', (string) $lot->fresh()->quantity);

        // the table keeps the true remaining, and exactly the rest saves
        $c->set("qty.$id", '2')->call('save')->assertHasNoErrors()->assertSet('savedNo', 'CN-000002');
    }

    // 13
    public function test_bad_and_empty_quantities_are_rejected_with_bn_messages(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $id = $this->item($inv)->id;

        $this->form($inv)->call('save')->assertSee(__('credit_notes.errors.no_items'))->assertSet('savedNo', '');
        $this->form($inv)->set("qty.$id", '0')->call('save')->assertSee(__('credit_notes.errors.no_items'));
        $this->form($inv)->set("qty.$id", '1.2345')->call('save')->assertSee(__('credit_notes.errors.quantity_invalid'));
        $this->form($inv)->set("qty.$id", 'abc')->call('save')->assertSee(__('credit_notes.errors.quantity_invalid'));
        $this->assertSame(0, CreditNote::count());
    }

    // 13
    public function test_restock_and_damage_switch_is_saved_on_the_items(): void
    {
        [, $piece, $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, $piece, '10');
        $id = $this->item($inv)->id;

        $this->form($inv)->set("qty.$id", '3')->set("mode.$id", 'damage')->call('save')->assertHasNoErrors()->assertSet('savedNo', 'CN-000001');
        $this->assertSame('damage', CreditNote::sole()->items->sole()->restock);
        $this->assertSame(1, Damage::count());
        $this->assertSame('90.000', (string) $lot->fresh()->quantity); // damage: stock untouched

        $this->form($inv)->set("qty.$id", '2')->call('save')->assertSet('savedNo', 'CN-000002'); // default restock
        $this->assertSame('restock', CreditNote::orderByDesc('id')->first()->items->sole()->restock);
        $this->assertSame('92.000', (string) $lot->fresh()->quantity);
    }

    // 10, 13
    public function test_saving_creates_one_note_and_a_double_call_with_the_same_token_creates_one(): void
    {
        [, $piece, $lot] = $this->product();
        $r = $this->retailer();
        $inv = $this->invoice($r, $piece, '10');
        $id = $this->item($inv)->id;

        $c = $this->form($inv)->set("qty.$id", '3')->set('reason', ' wrong size ');
        $token = $c->get('token');
        $this->assertNotSame('', $token);
        $c->call('save')->call('save') // double click
            ->assertHasNoErrors()->assertSet('savedNo', 'CN-000001')
            ->assertSee('CN-000001')->assertSee(__('credit_notes.actions.new_return'))->assertSeeHtml('href="/credit-notes/CN-000001"');
        $this->assertSame(1, CreditNote::count());
        $this->assertSame('wrong size', CreditNote::sole()->reason);
        $this->assertSame('56.00', $this->due($r));
        $this->assertSame('93.000', (string) $lot->fresh()->quantity);

        // a second browser tab replaying the same token also returns the first note
        $this->form($inv)->set('token', $token)->set("qty.$id", '3')->call('save')->assertSet('savedNo', 'CN-000001');
        $this->assertSame(1, CreditNote::count());
        $this->assertSame('93.000', (string) $lot->fresh()->quantity);

        // "new return" renews the token and clears the form
        $c->call('newReturn')->assertSet('savedNo', '')->assertSet('invoiceId', 0)->assertNotSet('token', $token);
    }

    // 13
    public function test_list_rows_filters_search_and_empty_states(): void
    {
        $empty = Livewire::actingAs($this->boss)->test(C\Index::class)->assertSee(__('credit_notes.empty.index'))->assertSeeHtml('href="/credit-notes/create"');

        [, $piece] = $this->product();
        $a = $this->retailer('Alpha Traders');
        $b = $this->retailer('Beta Traders');
        $ia = $this->invoice($a, $piece, '10');
        $ib = $this->invoice($b, $piece, '10');
        $n1 = $this->ret($ia, '1', 'restock', ['date' => '2026-12-01']);
        $n2 = $this->ret($ib, '1', 'restock', ['date' => '2026-12-10']);
        $n3 = $this->ret($ia, '1', 'restock', ['date' => '2026-12-15']);
        app(CreditNoteService::class)->void($n3, 'x', $this->boss);

        $c = Livewire::actingAs($this->boss)->test(C\Index::class)
            ->assertSee('CN-000001')->assertSee('CN-000002')->assertSee('CN-000003')
            ->assertSee('Alpha Traders')->assertSee('Beta Traders')->assertSee($ia->invoice_no)->assertSee(Money::format('8.00'))
            ->assertSee(__('credit_notes.status.void'))->assertSee(__('credit_notes.status.active'))
            ->assertSeeHtml('href="/credit-notes/CN-000002"');

        $c->set('retailer', (string) $b->id)->assertSee('CN-000002')->assertDontSee('CN-000001')->assertDontSee('CN-000003')
            ->set('retailer', '')->set('status', 'void')->assertSee('CN-000003')->assertDontSee('CN-000001')->assertDontSee('CN-000002')
            ->set('status', 'active')->assertDontSee('CN-000003')->assertSee('CN-000001')->assertSee('CN-000002')
            ->set('status', '')->set('dateFrom', '2026-12-10')->set('dateTo', '2026-12-15')->assertSee('CN-000002')->assertSee('CN-000003')->assertDontSee('CN-000001')
            ->set('dateFrom', '')->set('dateTo', '2026-12-10')->assertSee('CN-000001')->assertSee('CN-000002')->assertDontSee('CN-000003')
            ->set('dateTo', '')->set('q', 'CN-000002')->assertSee('CN-000002')->assertDontSee('CN-000001')->assertDontSee('CN-000003')
            ->set('q', 'CN-777777')->assertSee(__('credit_notes.empty.filtered'))->assertDontSee(__('credit_notes.empty.index'));
    }

    // 7, 13
    public function test_show_page_details_then_void_dialog_requires_a_reason_and_the_due_rises_again(): void
    {
        [, $piece, $lot] = $this->product('Show Soap');
        $r = $this->retailer('Show Store');
        $inv = $this->invoice($r, $piece, '10');
        $cn = $this->ret($inv, '3', 'restock', ['reason' => 'torn bags']);
        $this->assertSame('56.00', $this->due($r));

        $c = $this->show($cn)->assertSee('CN-000001')->assertSee('Show Store')->assertSee('Show Soap')->assertSee($inv->invoice_no)
            ->assertSee('torn bags')->assertSee(Money::format('24.00'))->assertSee(__('credit_notes.fields.restock'))
            ->assertSee(__('credit_notes.status.active'))->assertDontSee(__('credit_notes.warnings.voided_banner'))
            ->assertSeeHtml('wire:click="openVoid"');

        $c->call('openVoid')->assertSet('voidOpen', true)->assertSee(__('credit_notes.warnings.void_text'));
        $c->call('confirmVoid')->assertSee(__('credit_notes.errors.reason_required'))->assertSet('voidOpen', true);
        $c->set('voidReason', str_repeat('x', 256))->call('confirmVoid')->assertSee(__('credit_notes.errors.reason_too_long'));
        $this->assertSame('active', $cn->fresh()->status);
        $this->assertSame('56.00', $this->due($r));

        $c->set('voidReason', 'entered by mistake')->call('confirmVoid')->assertSet('voidOpen', false)->assertDispatched('toast')
            ->assertSee(__('credit_notes.warnings.voided_banner'))->assertSee('entered by mistake')->assertSee(__('credit_notes.status.void'))
            ->assertDontSeeHtml('wire:click="openVoid"');

        $f = $cn->fresh();
        $this->assertSame(['void', 'entered by mistake', $this->boss->id], [$f->status, $f->void_reason, $f->voided_by]);
        $this->assertSame('80.00', $this->due($r)); // due is back
        $this->assertSame('90.000', (string) $lot->fresh()->quantity); // stock taken back

        // a second void attempt through a stale dialog is refused with the bn message
        $c->call('openVoid')->set('voidReason', 'again')->call('confirmVoid')->assertSee(__('credit_notes.errors.already_void'));
    }

    // 7
    public function test_void_refused_when_returned_stock_is_gone_shows_the_bn_message(): void
    {
        [, $piece, $lot] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $cn = $this->ret($inv, '3');
        DB::table('stock_lots')->where('id', $lot->id)->update(['quantity' => '1.000']);

        $this->show($cn)->call('openVoid')->set('voidReason', 'x')->call('confirmVoid')
            ->assertSee(__('credit_notes.errors.stock_taken'))->assertSet('voidOpen', true);
        $this->assertSame('active', $cn->fresh()->status);
    }

    // 7
    public function test_voided_note_shows_the_banner_and_no_void_button_on_load(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $cn = $this->ret($inv, '3');
        app(CreditNoteService::class)->void($cn, 'gone wrong', $this->boss);

        $this->show($cn)->assertSee(__('credit_notes.warnings.voided_banner'))->assertSee('gone wrong')->assertDontSeeHtml('wire:click="openVoid"')
            ->call('openVoid')->set('voidReason', 'x')->call('confirmVoid')->assertSee(__('credit_notes.errors.already_void')); // authorised user, still refused
    }

    // 12
    public function test_forbidden_without_permission_and_no_nav_entry_or_buttons(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $cn = $this->ret($inv, '3');
        $none = $this->userWith(['product.view']);

        foreach (['/credit-notes', '/credit-notes/create', '/credit-notes/'.$cn->credit_note_no] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        Livewire::actingAs($none)->test(C\Index::class)->assertForbidden();
        Livewire::actingAs($none)->test(C\Form::class)->assertForbidden();
        Livewire::actingAs($none)->test(C\Show::class, ['credit_note' => $cn->credit_note_no])->assertForbidden();

        // view without create: list ok, form 403, no "new" button
        $viewer = $this->userWith(['credit_note.view']);
        Livewire::actingAs($viewer)->test(C\Form::class)->assertForbidden();
        Livewire::actingAs($viewer)->test(C\Index::class)->assertOk()->assertDontSeeHtml('/credit-notes/create');
        Livewire::actingAs($this->boss)->test(C\Index::class)->assertSeeHtml('/credit-notes/create');

        // create without view: no list, no detail
        $creator = $this->userWith(['credit_note.create', 'invoice.view']);
        Livewire::actingAs($creator)->test(C\Index::class)->assertForbidden();
        Livewire::actingAs($creator)->test(C\Show::class, ['credit_note' => $cn->credit_note_no])->assertForbidden();
        Livewire::actingAs($creator)->test(C\Form::class)->assertOk();

        // void button only with credit_note.void, and calling it anyway is 403
        $this->show($cn, $viewer)->assertOk()->assertDontSeeHtml('wire:click="openVoid"')->call('openVoid')->assertForbidden();
        $this->show($cn, $this->boss)->assertSeeHtml('wire:click="openVoid"');
        $this->assertSame('active', $cn->fresh()->status);
        Livewire::actingAs($viewer)->test(C\Show::class, ['credit_note' => $cn->credit_note_no])->set('voidReason', 'x')->call('confirmVoid')->assertForbidden();
        $this->assertSame('active', $cn->fresh()->status);

        // no save without create
        Livewire::actingAs($viewer)->test(C\Form::class)->assertForbidden();

        // nav
        $this->actingAs($none)->get('/account')->assertOk()->assertDontSee('href="/credit-notes"', false);
        $this->actingAs($viewer)->get('/account')->assertOk()->assertSee('href="/credit-notes"', false);
        $this->actingAs($this->boss)->get('/account')->assertOk()->assertSee('href="/credit-notes"', false);
    }

    // 12
    public function test_cost_is_hidden_in_html_and_state_without_view_cost_and_shown_with_it(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $cn = $this->ret($inv, '3', 'damage'); // cost 5.0000 x 3 = 15.00
        $viewer = $this->userWith(['credit_note.view', 'credit_note.create', 'invoice.view']);

        $show = $this->show($cn, $viewer)->assertOk();
        $form = $this->form($inv, $viewer)->set('qty.'.$this->item($inv)->id, '2');
        $index = Livewire::actingAs($viewer)->test(C\Index::class);
        foreach (['show' => $show, 'form' => $form, 'index' => $index] as $name => $c) {
            $blobs = [$c->html(), json_encode($c->instance()->all()).json_encode($c->snapshot)];
            foreach ($blobs as $blob) {
                foreach (['cost_at_sale', 'cost_total', 'avg_cost', 'unit_cost', '5.0000', '15.00'] as $needle) {
                    $this->assertStringNotContainsString($needle, $blob, "$name leaks $needle");
                }
            }
        }
        $show->assertDontSee(__('credit_notes.fields.cost'))->assertDontSee(Money::format('15.00'));

        // control: a cost user sees the column and the value
        $this->show($cn)->assertSee(__('credit_notes.fields.cost'))->assertSee(Money::format('15.00'));
    }

    // 12 (spec 015 owns printing)
    public function test_no_print_button_renders(): void
    {
        [, $piece] = $this->product();
        $inv = $this->invoice($this->retailer(), $piece, '10');
        $cn = $this->ret($inv, '3');

        $html = $this->show($cn)->html();
        $this->assertStringNotContainsString('/print', $html);
        $this->assertStringNotContainsString('wire:click="print', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*(Print|প্রিন্ট)/u', $html);
    }
}
