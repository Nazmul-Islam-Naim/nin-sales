<?php

namespace Tests\Feature;

use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Stock\StockWriter;
use App\Livewire\CreditNotes as C;
use App\Livewire\Invoices as I;
use App\Livewire\Payments as P;
use App\Livewire\Settings\Hub;
use App\Livewire\Settings\Printer;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\PrinterProfile;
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

// contract: 015-print-and-printer-profiles v1 (plan rows 2, 6, 8, 10, 11)
class PrintingUiTest extends TestCase
{
    use DatabaseMigrations;

    private const COST = '7.3131';

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['settings.view', 'settings.printer', 'invoice.print', 'invoice.view', 'invoice.create', 'payment.view', 'payment.create', 'credit_note.view', 'credit_note.create', 'product.view_cost', 'stock.view']);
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

    private function svc(): PrinterProfileService
    {
        return app(PrinterProfileService::class);
    }

    private function profile(array $over = []): PrinterProfile
    {
        return $this->svc()->create(array_merge(['name' => 'P'.uniqid(), 'paper' => 'mm80', 'font_size_pt' => '10', 'margin_mm' => '2', 'show_logo' => true, 'copies' => 1, 'visible_fields' => ['mrp', 'previous_due', 'notes'], 'is_default' => false], $over), $this->boss);
    }

    private function default(): PrinterProfile
    {
        return $this->svc()->default();
    }

    private function page(?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->boss)->test(Printer::class);
    }

    private function retailer(): Retailer
    {
        return Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop One', 'phone' => '017'.random_int(10000000, 99999999), 'credit_limit' => '1000000', 'opening_due' => '100', 'is_active' => true]);
    }

    private function invoice(): Invoice
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => 'Soap', 'category_id' => $cat->id, 'is_active' => true]);
        $unit = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => self::COST]);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, self::COST));

        return app(InvoiceService::class)->create(new InvoiceData(retailerId: $this->retailer()->id, date: '2026-12-15', items: [['product_unit_id' => $unit->id, 'quantity' => '10', 'unit_price' => '8', 'discount_amount' => '0']]), $this->boss);
    }

    private function creditNote(Invoice $inv): CreditNote
    {
        $it = InvoiceItem::where('invoice_id', $inv->id)->first();

        return app(CreditNoteService::class)->create(new CreditNoteData(invoiceId: $inv->id, items: [['invoice_item_id' => $it->id, 'quantity' => '3', 'restock' => 'restock']]), $this->boss);
    }

    private function payment(): Payment
    {
        return app(PaymentService::class)->collect(new PaymentData(retailerId: $this->retailer()->id, amount: '50'), $this->boss);
    }

    /** The preview card only (so the form's own switch labels do not count). */
    private function previewHtml($c): string
    {
        $html = $c->html();
        $from = strpos($html, __('printing.preview.note'));
        $to = strpos($html, __('printing.guidance.title'));
        $this->assertNotFalse($from);

        return substr($html, $from, $to - $from);
    }

    private function noRawKeys($c): void
    {
        $c->assertDontSee('printing.errors')->assertDontSee('printing.');
    }

    // 11: list with default badge
    public function test_list_shows_profiles_with_one_default_badge(): void
    {
        $other = $this->profile(['name' => 'Office A4', 'paper' => 'a4']);
        $c = $this->page()->assertSee('Counter 80mm')->assertSee('Office A4');
        $this->assertSame(1, substr_count($c->html(), '>'.__('printing.default_badge').'<') + substr_count($c->html(), '> '.__('printing.default_badge').' <') + substr_count($c->html(), __('printing.default_badge').'</'), 'one badge');
        $this->assertFalse((bool) $other->fresh()->is_default);
    }

    // 11: create valid
    public function test_create_a_valid_profile_saves_it_and_closes_the_form(): void
    {
        $this->page()->call('create')->assertSet('formOpen', true)
            ->set('name', 'Van 58')->set('paper', 'mm58')->set('font_size_pt', '9')->set('margin_mm', '1')->set('copies', '2')->set('footer_text', 'Thanks')
            ->call('save')->assertHasNoErrors()->assertSet('formOpen', false)->assertSee('Van 58');
        $p = PrinterProfile::where('name', 'Van 58')->firstOrFail();
        $this->assertSame('mm58', $p->paper);
        $this->assertSame(2, (int) $p->copies);
        $this->assertSame('Thanks', $p->footer_text);
        $this->assertFalse((bool) $p->is_default);
    }

    // 11: each validation error is a bn message
    public function test_each_validation_error_shows_a_bn_message_not_a_raw_key(): void
    {
        $this->profile(['name' => 'Taken']);
        $cases = [
            'name_required' => [['name' => ''], 'name'],
            'name_taken' => [['name' => 'Taken'], 'name'],
            'width_required' => [['name' => 'X', 'paper' => 'custom', 'width_mm' => ''], 'width_mm'],
            'width_range' => [['name' => 'X', 'paper' => 'custom', 'width_mm' => '20'], 'width_mm'],
            'font_range' => [['name' => 'X', 'font_size_pt' => '5'], 'font_size_pt'],
            'margin_range' => [['name' => 'X', 'margin_mm' => '21'], 'margin_mm'],
            'copies_range' => [['name' => 'X', 'copies' => '6'], 'copies'],
            'footer_too_long' => [['name' => 'X', 'footer_text' => str_repeat('a', 256)], 'footer_text'],
        ];
        foreach ($cases as $key => [$set, $field]) {
            $c = $this->page()->call('create');
            foreach ($set as $k => $v) {
                $c->set($k, $v);
            }
            $c->call('save')->assertHasErrors([$field])->assertSee(__('printing.errors.'.$key));
            $this->noRawKeys($c);
        }
        $this->assertSame(0, PrinterProfile::where('name', 'X')->count());
    }

    public function test_invalid_visible_fields_show_the_bn_message(): void
    {
        $c = $this->page()->call('create')->set('name', 'F')->set('fields', ['bogus'])->call('save')->assertHasErrors(['fields'])->assertSee(__('printing.errors.fields_invalid'));
        $this->noRawKeys($c);
        $this->assertSame(0, PrinterProfile::where('name', 'F')->count());
    }

    // 11: edit
    public function test_edit_loads_the_profile_and_saves_changes(): void
    {
        $p = $this->profile(['name' => 'Old', 'paper' => 'custom', 'width_mm' => 100, 'font_size_pt' => '9.5']);
        $this->page()->call('edit', $p->id)->assertSet('editingId', $p->id)->assertSet('name', 'Old')->assertSet('paper', 'custom')->assertSet('width_mm', '100')->assertSet('font_size_pt', '9.5')
            ->set('name', 'New')->set('width_mm', '120')->call('save')->assertHasNoErrors()->assertSet('formOpen', false);
        $p->refresh();
        $this->assertSame('New', $p->name);
        $this->assertSame(120, (int) $p->width_mm);
        $this->assertSame(1, PrinterProfile::where('name', 'New')->count());
    }

    // 2/11: default moves
    public function test_making_another_profile_default_moves_the_badge(): void
    {
        $a = $this->default();
        $b = $this->profile(['name' => 'Second']);
        $c = $this->page()->call('makeDefault', $b->id)->assertHasNoErrors();
        $this->assertFalse((bool) $a->fresh()->is_default);
        $this->assertTrue((bool) $b->fresh()->is_default);
        $this->assertSame(1, PrinterProfile::where('is_default', true)->count());
        // default is listed first, with the badge in its row
        $html = $c->html();
        $this->assertLessThan(strpos($html, 'Counter 80mm'), strpos($html, 'Second'));
        $row = substr($html, strpos($html, 'Second'), 400);
        $this->assertStringContainsString(__('printing.default_badge'), $row);
    }

    // 2/11: delete default / last profile refused
    public function test_deleting_the_default_profile_is_refused_with_a_bn_error_and_keeps_data(): void
    {
        $this->profile(['name' => 'Second']);
        $d = $this->default();
        $c = $this->page()->call('askDelete', $d->id)->call('confirmDelete')->assertSee(__('printing.errors.delete_default'));
        $this->noRawKeys($c);
        $this->assertSame(2, PrinterProfile::count());
        $this->assertTrue((bool) $d->fresh()->is_default);
    }

    public function test_deleting_the_last_profile_is_refused_with_a_bn_error_and_keeps_data(): void
    {
        $this->assertSame(1, PrinterProfile::count());
        $c = $this->page()->call('askDelete', $this->default()->id)->call('confirmDelete');
        $html = $c->html();
        $this->assertTrue(str_contains($html, __('printing.errors.last_profile')) || str_contains($html, __('printing.errors.delete_default')), 'bn delete error shown');
        $this->noRawKeys($c);
        $this->assertSame(1, PrinterProfile::count());
    }

    // 11: delete non-default after confirmation
    public function test_deleting_a_non_default_profile_needs_confirmation(): void
    {
        $b = $this->profile(['name' => 'Spare']);
        $c = $this->page()->call('askDelete', $b->id)->assertSee(__('printing.warnings.delete_title'))->assertSee(__('printing.buttons.confirm_delete'));
        $this->assertTrue(PrinterProfile::whereKey($b->id)->exists(), 'not deleted before confirming');
        $c->call('closeDialog')->assertDontSee(__('printing.warnings.delete_title'));
        $this->assertTrue(PrinterProfile::whereKey($b->id)->exists());
        $c->call('askDelete', $b->id)->call('confirmDelete')->assertHasNoErrors()->assertDontSee('Spare');
        $this->assertFalse(PrinterProfile::whereKey($b->id)->exists());
        $this->assertSame(1, PrinterProfile::count());
    }

    // 6/11: switches saved to visible_fields
    public function test_field_switches_are_saved_to_visible_fields(): void
    {
        $this->page()->call('create')->set('name', 'Sw')->set('fields', ['notes'])->call('save')->assertHasNoErrors();
        $this->assertSame(['notes'], array_values(PrinterProfile::where('name', 'Sw')->first()->visible_fields));

        $this->page()->call('create')->set('name', 'Sw2')->set('fields', [])->call('save')->assertHasNoErrors();
        $this->assertSame([], array_values(PrinterProfile::where('name', 'Sw2')->first()->visible_fields ?? []));

        $this->page()->call('create')->set('name', 'Sw3')->set('fields', ['mrp', 'previous_due', 'notes'])->call('save')->assertHasNoErrors();
        $this->assertEqualsCanonicalizing(['mrp', 'previous_due', 'notes'], PrinterProfile::where('name', 'Sw3')->first()->visible_fields);
    }

    // 11: preview at the chosen width
    public function test_preview_renders_the_sample_at_the_chosen_width(): void
    {
        $c = $this->page();
        $this->assertStringContainsString('width:80mm', $this->previewHtml($c));
        $this->assertStringContainsString('Sample Biscuit Family Pack', $this->previewHtml($c));

        $c->call('create')->set('paper', 'mm58');
        $this->assertStringContainsString('width:58mm', $this->previewHtml($c));
        $c->set('paper', 'a4');
        $this->assertStringContainsString('width:210mm', $this->previewHtml($c));
        $c->set('paper', 'custom')->set('width_mm', '120');
        $this->assertStringContainsString('width:120mm', $this->previewHtml($c));
        $c->set('margin_mm', '5')->set('font_size_pt', '12');
        $this->assertStringContainsString('padding:5mm;font-size:12pt', $this->previewHtml($c));
        // half-typed input never breaks the sample
        $c->set('width_mm', '')->set('font_size_pt', 'abc');
        $this->assertStringContainsString('Sample Biscuit', $this->previewHtml($c));
    }

    // 6/11: preview respects the switches
    public function test_preview_respects_the_field_switches(): void
    {
        $c = $this->page()->call('create');
        $p = $this->previewHtml($c);
        $this->assertStringContainsString(__('printing.print.mrp'), $p);
        $this->assertStringContainsString(__('printing.totals.previous_due'), $p);
        $this->assertStringContainsString('Sample note', $p);

        $c->set('fields', []);
        $p = $this->previewHtml($c);
        $this->assertStringNotContainsString(__('printing.print.mrp'), $p);
        $this->assertStringNotContainsString(__('printing.totals.previous_due'), $p);
        $this->assertStringNotContainsString('Sample note', $p);

        $c->set('fields', ['previous_due']);
        $p = $this->previewHtml($c);
        $this->assertStringContainsString(__('printing.totals.previous_due'), $p);
        $this->assertStringNotContainsString(__('printing.print.mrp'), $p);
    }

    // 11: test print link + guidance
    public function test_test_print_link_opens_in_a_new_tab_and_guidance_is_shown(): void
    {
        $d = $this->default();
        $this->page()->assertSeeHtml('href="'.route('settings.printer.test', ['profile' => $d->id]).'"')->assertSeeHtml('target="_blank"')
            ->assertSee(__('printing.guidance.margins'))->assertSee(__('printing.guidance.scale'));
    }

    // 5: K4 page has no cost keys
    public function test_k4_page_has_no_cost_keys(): void
    {
        $html = $this->page()->html();
        foreach (['cost_at_sale', 'avg_cost', 'unit_cost', 'profit', 'lot_cost', 'purchase_price'] as $k) {
            $this->assertStringNotContainsStringIgnoringCase($k, $html, $k);
        }
    }

    // 10: hub card
    public function test_hub_card_links_to_the_printer_page_only_with_settings_printer(): void
    {
        Livewire::actingAs($this->boss)->test(Hub::class)->assertSeeHtml('href="/settings/printer"')->assertSee(__('printing.hub_status', ['name' => 'Counter 80mm']));
        $u = $this->userWith(['settings.view']);
        Livewire::actingAs($u)->test(Hub::class)->assertDontSeeHtml('/settings/printer')->assertDontSee('Counter 80mm');
    }

    // 10: 403
    public function test_printer_page_is_forbidden_without_settings_printer(): void
    {
        $u = $this->userWith(['settings.view', 'invoice.print']);
        $this->actingAs($u)->get('/settings/printer')->assertForbidden();
        Livewire::actingAs($u)->test(Printer::class)->assertForbidden();
        $this->actingAs($this->boss)->get('/settings/printer')->assertOk();
    }

    // 8: invoice detail button
    public function test_invoice_detail_shows_the_print_button_only_with_invoice_print(): void
    {
        $inv = $this->invoice();
        $url = route('invoices.print', $inv->id);
        Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->id])->assertSeeHtml('href="'.$url.'"')->assertSee(__('printing.buttons.print'));

        $u = $this->userWith(['invoice.view']);
        Livewire::actingAs($u)->test(I\Show::class, ['invoice' => $inv->id])->assertOk()->assertDontSeeHtml('/print')->assertDontSee(__('printing.buttons.print'));
    }

    // 8: picker only with more than one profile
    public function test_profile_picker_appears_only_with_more_than_one_profile(): void
    {
        $inv = $this->invoice();
        $picker = 'aria-label="'.__('printing.fields.profile').'"';
        $show = fn () => Livewire::actingAs($this->boss)->test(I\Show::class, ['invoice' => $inv->id]);

        request()->attributes->remove('printing.profiles');
        $show()->assertDontSeeHtml($picker);

        $b = $this->profile(['name' => 'Second Printer']);
        request()->attributes->remove('printing.profiles');
        $show()->assertSeeHtml($picker)->assertSee('Second Printer')->assertSee('Counter 80mm')->assertSeeHtml('value="'.$b->id.'"');
    }

    // 8: payment saved panel
    public function test_payment_saved_panel_links_to_the_receipt_by_pay_number(): void
    {
        $r = $this->retailer();
        $c = Livewire::actingAs($this->boss)->test(P\Form::class)->call('pickRetailer', $r->id)->set('amount', '100')->call('save')->assertSet('savedNo', 'PAY-000001');
        $c->assertSeeHtml('href="'.route('payments.receipt', 'PAY-000001').'"')->assertSee(__('payments.actions.print_receipt'));

        $u = $this->userWith(['payment.create', 'payment.view']);
        Livewire::actingAs($u)->test(P\Form::class)->call('pickRetailer', $r->id)->set('amount', '10')->call('save')
            ->assertDontSeeHtml('/receipt')->assertDontSee(__('payments.actions.print_receipt'));
    }

    // 8: payment list rows
    public function test_payment_list_rows_link_to_the_receipt_only_with_invoice_print(): void
    {
        $pay = $this->payment();
        Livewire::actingAs($this->boss)->test(P\Index::class)->assertSee($pay->payment_no)->assertSeeHtml('href="'.route('payments.receipt', $pay->payment_no).'"');

        $u = $this->userWith(['payment.view']);
        Livewire::actingAs($u)->test(P\Index::class)->assertSee($pay->payment_no)->assertDontSeeHtml('/receipt');
    }

    // 8: credit note detail
    public function test_credit_note_detail_shows_the_print_button_only_with_invoice_print(): void
    {
        $cn = $this->creditNote($this->invoice());
        Livewire::actingAs($this->boss)->test(C\Show::class, ['credit_note' => $cn->credit_note_no])->assertSeeHtml('href="'.route('credit-notes.print', $cn->credit_note_no).'"');

        $u = $this->userWith(['credit_note.view']);
        Livewire::actingAs($u)->test(C\Show::class, ['credit_note' => $cn->credit_note_no])->assertOk()->assertDontSeeHtml('/print')->assertDontSee(__('printing.buttons.print'));
    }

    // 5: button HTML has no cost keys
    public function test_print_button_html_has_no_cost_keys(): void
    {
        $inv = $this->invoice();
        $html = (string) view('components.print-button', ['route' => 'invoices.print', 'param' => $inv->id])->render();
        $this->assertStringContainsString(route('invoices.print', $inv->id), $html);
        foreach (['cost', 'profit', self::COST] as $k) {
            $this->assertStringNotContainsStringIgnoringCase($k, $html, $k);
        }
    }
}
