<?php

namespace Tests\Feature;

use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Printing\PrintService;
use App\Domain\Stock\StockWriter;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\PrinterProfile;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PrintingTest extends TestCase
{
    use DatabaseMigrations;

    private const COST = '7.3131';

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = $this->userWith(['settings.printer', 'invoice.print', 'invoice.view', 'invoice.create', 'invoice.void', 'payment.view', 'payment.create', 'credit_note.view', 'credit_note.create', 'product.view_cost', 'stock.view']);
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

    private function profiles(): PrinterProfileService
    {
        return app(PrinterProfileService::class);
    }

    private function prints(): PrintService
    {
        return app(PrintService::class);
    }

    private function profileData(array $over = []): array
    {
        return array_merge(['name' => 'P'.uniqid(), 'paper' => 'mm80', 'font_size_pt' => '10', 'margin_mm' => '2', 'show_logo' => true, 'copies' => 1, 'visible_fields' => ['mrp', 'previous_due', 'notes'], 'is_default' => false], $over);
    }

    private function profile(array $over = []): PrinterProfile
    {
        return $this->profiles()->create($this->profileData($over), $this->boss);
    }

    private function errors(callable $f): array
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('ValidationException expected');
    }

    /** @return array{0: ProductUnit, 1: Retailer} a product sold at 8 (mrp 10) with a lot costing self::COST */
    private function sale(): array
    {
        $cat = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => 'Soap', 'name_bn' => 'সাবান', 'category_id' => $cat->id, 'is_active' => true]);
        $unit = $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 10, 'wholesale_price' => 8]);
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => self::COST]);
        DB::transaction(fn () => app(StockWriter::class)->receive($p, '100', null, 'opening', null, self::COST));
        $r = Retailer::create(['code' => 'R-'.uniqid(), 'shop_name' => 'Shop One', 'phone' => '017'.random_int(10000000, 99999999), 'credit_limit' => '1000000', 'opening_due' => '100', 'is_active' => true]);

        return [$unit, $r];
    }

    private function invoice(string $paid = '0', ?string $note = 'handle with care'): Invoice
    {
        [$unit, $r] = $this->sale();
        $items = [['product_unit_id' => $unit->id, 'quantity' => '10', 'unit_price' => '8', 'discount_amount' => '0']];

        return app(InvoiceService::class)->create(new InvoiceData(retailerId: $r->id, date: '2026-12-15', items: $items, paidAmount: $paid, note: $note), $this->boss);
    }

    private function payment(): Payment
    {
        [, $r] = $this->sale();

        return app(PaymentService::class)->collect(new PaymentData(retailerId: $r->id, amount: '50', note: 'cash in hand'), $this->boss);
    }

    private function creditNote(Invoice $inv): CreditNote
    {
        $it = InvoiceItem::where('invoice_id', $inv->id)->first();

        return app(CreditNoteService::class)->create(new CreditNoteData(invoiceId: $inv->id, items: [['invoice_item_id' => $it->id, 'quantity' => '3', 'restock' => 'restock']]), $this->boss);
    }

    private function printed(string $type, int $id): array
    {
        return AuditLog::where('action', AuditAction::INVOICE_PRINTED)->where('entity_type', $type)->where('entity_id', $id)->orderBy('id')->get()->map(fn ($a) => $a->new_values)->all();
    }

    // 2: exactly one default
    public function test_a_fresh_install_has_one_default_profile(): void
    {
        $all = $this->profiles()->all();
        $this->assertSame(['Counter 80mm'], $all->pluck('name')->all());
        $this->assertSame('mm80', $all[0]->paper);
        $this->assertSame($all[0]->id, $this->profiles()->default()->id);
    }

    public function test_exactly_one_default_through_create_update_and_make_default(): void
    {
        $a = $this->profile(['name' => 'A', 'is_default' => true]);
        $this->assertSame(1, PrinterProfile::where('is_default', true)->count());
        $this->assertSame($a->id, $this->profiles()->default()->id);
        $this->assertSame('A', $this->profiles()->all()->first()->name); // default first

        $b = $this->profile(['name' => 'B']);
        $this->assertFalse($b->is_default);
        $this->profiles()->makeDefault($b, $this->boss);
        $this->assertSame([$b->id], PrinterProfile::where('is_default', true)->pluck('id')->all());

        $this->profiles()->update($a, ['is_default' => true], $this->boss);
        $this->assertSame([$a->id], PrinterProfile::where('is_default', true)->pluck('id')->all());

        $this->assertArrayHasKey('is_default', $this->errors(fn () => $this->profiles()->update($a, ['is_default' => false], $this->boss)));
        $this->assertSame(1, PrinterProfile::where('is_default', true)->count());
    }

    public function test_the_first_profile_ever_becomes_default_and_delete_refusals(): void
    {
        $seed = PrinterProfile::sole();
        $this->assertArrayHasKey('profile', $this->errors(fn () => $this->profiles()->delete($seed, $this->boss))); // last profile
        $this->assertSame(1, PrinterProfile::count());

        $b = $this->profile(['name' => 'B']);
        $e = $this->errors(fn () => $this->profiles()->delete($seed, $this->boss)); // default
        $this->assertSame(__('printing.errors.delete_default'), $e['profile'][0]);

        $this->profiles()->makeDefault($b, $this->boss);
        $this->profiles()->delete($seed, $this->boss);
        $this->assertSame([$b->id], PrinterProfile::pluck('id')->all());
        $this->assertTrue($b->fresh()->is_default);
        $this->assertSame(1, AuditLog::where('action', AuditAction::PRINTER_PROFILE_DELETED)->count());
        $this->assertGreaterThanOrEqual(2, AuditLog::where('action', AuditAction::PRINTER_PROFILE_SAVED)->count());
    }

    // validation
    public function test_validation_rules(): void
    {
        $bad = [
            'name' => ['', str_repeat('x', 61)], 'paper' => ['legal'], 'font_size_pt' => ['5.9', '16.1', 'abc', null], 'margin_mm' => ['-1', '20.5', 'abc'],
            'copies' => ['0', '6', '1.5'], 'footer_text' => [str_repeat('x', 256)], 'visible_fields' => [['mrp', 'cost'], 'mrp'],
        ];
        foreach ($bad as $field => $values) {
            foreach ($values as $v) {
                $this->assertArrayHasKey($field, $this->errors(fn () => $this->profile([$field => $v])), "$field=".json_encode($v));
            }
        }
        $this->assertArrayHasKey('name', $this->errors(fn () => $this->profile(['name' => 'Counter 80mm']))); // unique
        foreach (['', null, '39', '301', 'x'] as $w) {
            $this->assertArrayHasKey('width_mm', $this->errors(fn () => $this->profile(['paper' => 'custom', 'width_mm' => $w])));
        }
        $ok = $this->profile(['paper' => 'custom', 'width_mm' => '72', 'font_size_pt' => '6', 'margin_mm' => '0', 'copies' => '5', 'visible_fields' => ['mrp', 'vat_lines', 'mrp']]);
        $this->assertSame([72, '6.0', '0.0', 5, ['mrp', 'vat_lines']], [$ok->width_mm, (string) $ok->font_size_pt, (string) $ok->margin_mm, $ok->copies, $ok->visible_fields]);
        $this->assertNull($this->profile(['paper' => 'a4', 'width_mm' => '100', 'name' => 'A4'])->width_mm); // width only for custom
        $this->profiles()->update($ok, ['name' => $ok->name], $this->boss); // own name is not a duplicate
    }

    public function test_only_settings_printer_may_write_profiles(): void
    {
        $u = $this->userWith(['invoice.print']);
        $this->expectException(AuthorizationException::class);
        $this->profiles()->create($this->profileData(), $u);
    }

    public function test_reading_profiles_needs_no_permission(): void
    {
        $this->actingAs($this->userWith([]));
        $this->assertCount(1, $this->profiles()->all());
        $this->assertSame('Counter 80mm', $this->profiles()->default()->name);
    }

    // 3: print counts
    public function test_invoice_print_count_and_audit(): void
    {
        $inv = $this->invoice();
        $this->assertSame(['copy_no' => 1, 'is_reprint' => false], $this->prints()->recordPrint($inv, $this->boss));
        $this->assertSame(['copy_no' => 2, 'is_reprint' => true], $this->prints()->recordPrint($inv, $this->boss));
        $this->assertSame(2, (int) $inv->fresh()->print_count);
        $this->assertSame([['copy_no' => 1, 'is_reprint' => false], ['copy_no' => 2, 'is_reprint' => true]], $this->printed('invoice', $inv->id));
    }

    public function test_payment_and_credit_note_print_count_and_audit(): void
    {
        $pay = $this->payment();
        $cn = $this->creditNote($this->invoice());
        foreach ([[$pay, 'payment', 'payments'], [$cn, 'credit_note', 'credit_notes']] as [$doc, $type, $table]) {
            $this->assertSame(1, $this->prints()->recordPrint($doc, $this->boss)['copy_no']);
            $this->assertTrue($this->prints()->recordPrint($doc, $this->boss)['is_reprint']);
            $this->assertSame(2, (int) DB::table($table)->where('id', $doc->id)->value('print_count'));
            $this->assertSame([['copy_no' => 1, 'is_reprint' => false], ['copy_no' => 2, 'is_reprint' => true]], $this->printed($type, $doc->id));
        }
    }

    public function test_the_print_routes_record_copies_and_render_the_template(): void
    {
        $inv = $this->invoice();
        $pay = $this->payment();
        $cn = $this->creditNote($inv);
        $urls = [
            'invoice' => [route('invoices.print', $inv->id), 'invoice', $inv->id, 'print.invoice'],
            'payment' => [route('payments.receipt', $pay->payment_no), 'payment', $pay->id, 'print.receipt'],
            'credit_note' => [route('credit-notes.print', $cn->credit_note_no), 'credit_note', $cn->id, 'print.credit_note'],
        ];
        foreach ($urls as [$url, $type, $id, $view]) {
            $this->get($url)->assertOk()->assertViewIs($view)->assertSee('@page', false)->assertDontSee('REPRINT');
            $this->get($url)->assertOk()->assertSee('REPRINT', false);
            $this->assertSame([1, 2], array_column($this->printed($type, $id), 'copy_no'));
        }
    }

    // 4: test print
    public function test_test_print_records_nothing(): void
    {
        $inv = $this->invoice();
        $before = AuditLog::count();
        $res = $this->get(route('settings.printer.test'))->assertOk()->assertViewIs('print.test');
        $this->assertSame('test', $res->viewData('doc')->kind);
        $this->assertSame(6, count($res->viewData('doc')->lines));
        $this->assertSame($before, AuditLog::count());
        $this->assertSame(0, (int) $inv->fresh()->print_count);
        $this->assertSame(0, (int) DB::table('payments')->sum('print_count') + (int) DB::table('credit_notes')->sum('print_count'));
    }

    // 5: no cost
    public function test_the_view_and_rendered_html_carry_no_cost(): void
    {
        $inv = $this->invoice();
        $this->creditNote($inv);
        $p = $this->profile(['name' => 'All', 'visible_fields' => PrinterProfile::FIELDS]);
        $svc = app(InvoiceService::class);
        $blobs = [json_encode($this->prints()->invoiceView($svc->find($inv->id, $this->boss), $p, $this->boss))];
        $blobs[] = json_encode($this->prints()->creditNoteView(app(CreditNoteService::class)->find(CreditNote::first()->id, $this->boss), $p, $this->boss));
        $blobs[] = json_encode($this->prints()->testView($p));
        $blobs[] = $this->get(route('invoices.print', $inv->id).'?profile='.$p->id)->assertOk()->getContent();
        $blobs[] = $this->get(route('credit-notes.print', CreditNote::first()->credit_note_no).'?profile='.$p->id)->assertOk()->getContent();
        $blobs[] = $this->get(route('settings.printer.test').'?profile='.$p->id)->assertOk()->getContent();
        foreach ($blobs as $b) {
            foreach (['cost', 'profit', 'cost_at_sale', 'unit_cost', 'avg_cost', self::COST, '7.31', 'account_no'] as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $b, $needle);
            }
        }
        $this->assertStringContainsString('Soap', $blobs[0]);
    }

    public function test_the_view_is_built_without_cost_for_a_user_without_cost_permission(): void
    {
        $inv = $this->invoice();
        $u = $this->userWith(['invoice.view', 'invoice.print']);
        $doc = $this->prints()->invoiceView(app(InvoiceService::class)->find($inv->id, $u), $this->profiles()->default(), $u);
        $this->assertStringNotContainsString(self::COST, json_encode($doc));
        $this->assertSame(['Shop One', Retailer::first()->phone], array_values($doc->party));
    }

    // 6: visible fields
    public function test_visible_fields_hide_mrp_previous_due_and_notes(): void
    {
        $inv = $this->invoice('20');
        $all = $this->profile(['name' => 'All', 'visible_fields' => ['mrp', 'previous_due', 'notes']]);
        $none = $this->profile(['name' => 'None', 'visible_fields' => []]);
        $svc = app(InvoiceService::class);

        $v = $this->prints()->invoiceView($svc->find($inv->id, $this->boss), $all, $this->boss);
        $keys = array_column($v->totals, 'key');
        $this->assertSame(['subtotal', 'total', 'paid', 'due_invoice', 'previous_due', 'total_due'], $keys);
        $this->assertSame(['10.00', '8.00', '80.00', '10 Piece'], [$v->lines[0]['mrp'], $v->lines[0]['price'], $v->lines[0]['total'], $v->lines[0]['qty']]);
        $this->assertSame('handle with care', $v->note);
        $this->assertSame(['80.00', '20.00', '60.00', '100.00', '160.00'], array_column(array_slice($v->totals, 1), 'amount'));

        $h = $this->prints()->invoiceView($svc->find($inv->id, $this->boss), $none, $this->boss);
        $this->assertSame(['subtotal', 'total', 'paid', 'due_invoice'], array_column($h->totals, 'key'));
        $this->assertNull($h->lines[0]['mrp']);
        $this->assertNull($h->note);

        $r = $this->prints()->receiptView(app(PaymentService::class)->find($this->payment()->id, $this->boss), $none, $this->boss);
        $this->assertContains('due_after', array_column($r->totals, 'key')); // always shown on receipts
        $this->assertSame('Cash', $r->account);
        $this->assertNull($r->note);
        $this->assertNull($this->prints()->testView($none)->lines[0]['mrp']);
    }

    // void note
    public function test_voided_documents_carry_a_void_note(): void
    {
        $none = $this->profile(['name' => 'None', 'visible_fields' => []]);
        $inv = $this->invoice();
        $void = __('printing.print.void');
        $this->assertNull($this->prints()->invoiceView(app(InvoiceService::class)->find($inv->id, $this->boss), $none, $this->boss)->note);

        app(InvoiceService::class)->void($inv, 'mistake', $this->boss);
        $v = $this->prints()->invoiceView(app(InvoiceService::class)->find($inv->id, $this->boss), $none, $this->boss);
        $this->assertSame($void, $v->note); // shown even when notes are hidden
        $this->assertNotSame('printing.print.void', $void);
        $this->get(route('invoices.print', $inv->id))->assertOk()->assertSee($void);
    }

    public function test_reprint_flag_follows_the_copy_number(): void
    {
        $inv = app(InvoiceService::class)->find($this->invoice()->id, $this->boss);
        $this->assertFalse($this->prints()->invoiceView($inv, $this->profiles()->default(), $this->boss, 1)->is_reprint);
        $v = $this->prints()->invoiceView($inv, $this->profiles()->default(), $this->boss, 2);
        $this->assertSame([2, true], [$v->copy_no, $v->is_reprint]);
    }

    // 1: CSS (views exist)
    public function test_the_page_css_carries_size_font_and_margin_for_each_paper(): void
    {
        $cases = [
            ['mm80', null, '@page { size: 80mm auto; margin: 2mm; }', 'font-size:10pt'],
            ['mm58', null, '@page { size: 58mm auto; margin: 2mm; }', 'font-size:10pt'],
            ['custom', '72', '@page { size: 72mm auto; margin: 2mm; }', 'font-size:10pt'],
            ['a4', null, '@page { size: A4; margin: 2mm; }', 'font-size:10pt'],
        ];
        foreach ($cases as [$paper, $width, $page, $font]) {
            $p = $this->profile(['name' => $paper, 'paper' => $paper, 'width_mm' => $width]);
            $html = $this->get(route('settings.printer.test').'?profile='.$p->id)->assertOk()->getContent();
            $this->assertStringContainsString($page, $html, $paper);
            $this->assertStringContainsString($font, $html, $paper);
        }
        $p = $this->profile(['name' => 'Big', 'font_size_pt' => '12.5', 'margin_mm' => '5.5']);
        $html = $this->get(route('settings.printer.test').'?profile='.$p->id)->getContent();
        $this->assertStringContainsString('margin: 5.5mm; }', $html);
        $this->assertStringContainsString('font-size:12.5pt', $html);
    }

    // 8, 10: permissions and 404
    public function test_routes_exist_with_contract_names(): void
    {
        foreach (['invoices.print' => 'invoices/{invoice}/print', 'payments.receipt' => 'payments/{payment}/receipt', 'credit-notes.print' => 'credit-notes/{credit_note}/print', 'settings.printer.test' => 'settings/printer/test', 'settings.printer' => 'settings/printer'] as $name => $uri) {
            $this->assertSame($uri, Route::getRoutes()->getByName($name)?->uri(), $name);
        }
    }

    public function test_403_without_print_permission_or_document_view_permission(): void
    {
        $inv = $this->invoice();
        $pay = $this->payment();
        $cn = $this->creditNote($inv);
        $urls = [route('invoices.print', $inv->id), route('payments.receipt', $pay->payment_no), route('credit-notes.print', $cn->credit_note_no)];

        $this->actingAs($this->userWith(['invoice.view', 'payment.view', 'credit_note.view'])); // no invoice.print
        foreach ($urls as $u) {
            $this->get($u)->assertForbidden();
        }
        foreach ([['invoice.print', 'payment.view', 'credit_note.view', 0], ['invoice.print', 'invoice.view', 'credit_note.view', 1], ['invoice.print', 'invoice.view', 'payment.view', 2]] as $set) {
            $i = array_pop($set);
            $this->actingAs($this->userWith($set));
            $this->get($urls[$i])->assertForbidden();
        }
        $this->assertSame(0, AuditLog::where('action', AuditAction::INVOICE_PRINTED)->count()); // a refused print is never logged
    }

    public function test_403_on_the_test_print_without_settings_printer_and_404_for_unknown_ids(): void
    {
        $inv = $this->invoice();
        $this->actingAs($this->userWith(['invoice.print', 'invoice.view']));
        $this->get(route('settings.printer.test'))->assertForbidden();
        $this->get(route('settings.printer'))->assertForbidden();

        $this->actingAs($this->boss);
        $this->get(route('settings.printer.test').'?profile=9999')->assertNotFound();
        $this->get(route('invoices.print', $inv->id).'?profile=9999')->assertNotFound();
        $this->get(route('invoices.print', 99999))->assertNotFound();
        $this->get(route('payments.receipt', 'PAY-999999'))->assertNotFound();
        $this->get(route('credit-notes.print', 'CN-999999'))->assertNotFound();
        $this->assertSame(0, AuditLog::where('action', AuditAction::INVOICE_PRINTED)->count());
    }

    public function test_the_profile_query_picks_another_profile(): void
    {
        $inv = $this->invoice();
        $a4 = $this->profile(['name' => 'Office', 'paper' => 'a4']);
        $res = $this->get(route('invoices.print', $inv->id).'?profile='.$a4->id)->assertOk();
        $this->assertSame($a4->id, $res->viewData('profile')->id);
        $this->assertSame($this->profiles()->default()->id, $this->get(route('invoices.print', $inv->id))->viewData('profile')->id);
    }
}
