<?php

namespace Tests\Feature;

use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\PosLookup;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Products\ProductService;
use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Reports\Period;
use App\Domain\Reports\SalesQuery;
use App\Domain\Settings\CompanyService;
use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockWriter;
use App\Domain\SupplierReturns\SupplierReturnData;
use App\Domain\SupplierReturns\SupplierReturnService;
use App\Domain\Suppliers\SupplierBalance;
use App\Domain\Vat\VatCategoryService;
use App\Domain\Vat\VatReportData;
use App\Domain\Vat\VatService;
use App\Domain\Vat\VatSettingsService;
use App\Livewire\Pos\Index as Pos;
use App\Livewire\Products\Form as ProductForm;
use App\Livewire\Purchases\Form as PurchaseForm;
use App\Livewire\Retailers\Form as RetailerForm;
use App\Livewire\Settings\Vat;
use App\Livewire\Settings\VatCategories;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VatCategory;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Spec 024. */
class VatTest extends TestCase
{
    use RefreshDatabase;

    private const BIN = '123456789';

    private User $boss;

    private Retailer $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->boss = User::factory()->create(['language' => 'en']);
        $this->boss->roles()->attach(Role::where('name', 'Admin')->value('id'));
        Permissions::flush();
        $this->actingAs($this->boss);
        app()->setLocale('en');
        $this->shop = Retailer::create(['code' => 'R-1', 'shop_name' => 'Shop One', 'phone' => '01711111111', 'credit_limit' => '100000000', 'opening_due' => '0', 'is_active' => true, 'bin' => '987654321']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mode(string $mode, bool $included = false): void
    {
        app(VatSettingsService::class)->save(['tax_mode' => $mode, 'prices_include_vat' => $included ? '1' : '0', 'bin' => self::BIN], $this->boss);
    }

    private function category(string $name): VatCategory
    {
        return VatCategory::where('name', $name)->firstOrFail();
    }

    private function unit(?string $category = 'Standard', string $price = '1000', string $stock = '1000', string $name = 'Soap'): ProductUnit
    {
        $group = Category::firstOrCreate(['name_en' => 'Cat']);
        $p = Product::create(['sku' => 'P'.uniqid(), 'name_en' => $name, 'category_id' => $group->id, 'is_active' => true, 'vat_category_id' => $category ? $this->category($category)->id : null]);
        if ($stock !== '0') {
            DB::transaction(fn () => app(StockWriter::class)->receive($p, $stock, null, 'opening', null, '10'));
            DB::table('products')->where('id', $p->id)->update(['avg_cost' => '10']);
        }

        return $p->units()->create(['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 2000, 'wholesale_price' => $price]);
    }

    /** @param list<array{0:ProductUnit, 1:string}> $lines unit, quantity */
    private function sell(array $lines, string $discount = '0', string $date = '2026-12-15'): Invoice
    {
        return app(InvoiceService::class)->create(new InvoiceData(
            retailerId: $this->shop->id, date: $date,
            items: array_map(fn ($l) => ['product_unit_id' => $l[0]->id, 'quantity' => $l[1], 'unit_price' => (string) $l[0]->wholesale_price, 'discount_amount' => '0'], $lines),
            discountType: $discount === '0' ? null : 'amount', discountValue: $discount,
        ), $this->boss);
    }

    private function giveBack(Invoice $i, string $qty): CreditNote
    {
        return app(CreditNoteService::class)->create(new CreditNoteData(invoiceId: $i->id, date: '', items: [['invoice_item_id' => $i->items->first()->id, 'quantity' => $qty, 'restock' => 'restock']]), $this->boss);
    }

    private function buy(ProductUnit $u, string $qty, string $cost, ?string $vat = null): Purchase
    {
        $supplier = Supplier::first() ?? Supplier::create(['code' => 'S-1', 'name' => 'Acme', 'phone' => '01811111111', 'opening_due' => '0', 'is_active' => true]);

        return app(PurchaseService::class)->record(new PurchaseData(
            supplierId: $supplier->id, date: '2026-12-15', supplierInvoiceNo: null, note: null,
            items: [['product_unit_id' => $u->id, 'quantity' => $qty, 'unit_cost' => $cost] + ($vat === null ? [] : ['vat_amount' => $vat])],
        ), $this->boss);
    }

    private function avgCost(ProductUnit $u): string
    {
        return bcadd((string) DB::table('products')->where('id', $u->product_id)->value('avg_cost'), '0', 4);
    }

    /** @return array<string, list<string>> */
    private function errors(callable $f): array
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('ValidationException expected');
    }

    /** @return array{0:string, 1:string, 2:string} subtotal, VAT, total */
    private function figures(Invoice|CreditNote $d): array
    {
        return [(string) $d->subtotal, (string) $d->vat_total, (string) $d->total];
    }

    public function test_with_the_mode_off_no_vat_is_charged_stored_or_shown(): void
    {
        $u = $this->unit();
        $i = $this->sell([[$u, '1']]);
        $n = $this->giveBack($i, '1');
        $p = $this->buy($u, '2', '100', '30');

        $this->assertSame(['1000.00', '0.00', '1000.00'], $this->figures($i));
        $this->assertSame(['INV-000001', null, 'off'], [$i->invoice_no, $i->fiscal_year, $i->vat_mode_snapshot]);
        $this->assertSame([null, '0.00', '0.00'], [$i->items[0]->vat_category_name, (string) $i->items[0]->vat_rate, (string) $i->items[0]->vat_amount]);
        $this->assertSame('0.00', (string) $n->vat_total);
        $this->assertSame(['0.00', '200.00'], [(string) $p->vat_total, (string) $p->total]);
        $this->assertArrayNotHasKey('vat_rate', app(PosLookup::class)->search('Soap')[0]);

        foreach (["/invoices/{$i->id}", "/credit-notes/{$n->id}", "/purchases/{$p->id}", '/purchases/create', '/products/create', '/retailers/create', "/invoices/{$i->id}/print", "/credit-notes/{$n->id}/print"] as $url) {
            $html = preg_replace('#<(aside|nav)\b.*?</\1>#s', '', $this->get($url)->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/\bVAT\b|\bBIN\b|Mushak/', strip_tags($html), $url);
        }
    }

    public function test_reports_mention_vat_only_once_it_has_been_used(): void
    {
        $urls = ['/reports/sales', '/reports/sales-breakdown', '/reports/profit-loss', '/reports/sales/print', '/reports/sales-breakdown/print', '/reports/profit-loss/print'];
        $text = fn (string $url) => strip_tags(preg_replace('#<(aside|nav)\b.*?</\1>#s', '', $this->get($url)->assertOk()->getContent()));
        $u = $this->unit();
        $this->sell([[$u, '1']]);
        foreach ($urls as $url) {
            $this->assertDoesNotMatchRegularExpression('/\bVAT\b/', $text($url), $url);
        }

        $this->mode('registered');
        $this->sell([[$u, '1']]);
        $this->mode('off'); // the period now holds VAT, so the wording must stay
        foreach ($urls as $url) {
            $this->assertMatchesRegularExpression('/\bVAT\b/', $text($url), $url);
        }
    }

    public function test_a_rate_applies_from_its_date_and_exempt_has_none(): void
    {
        $standard = $this->category('Standard');
        app(VatCategoryService::class)->addRate($standard, '17.5', '2026-12-20', $this->boss);
        $vat = app(VatService::class);

        $standard = $standard->fresh();
        $this->assertSame('15.00', $vat->rateFor($standard, Carbon::parse('2026-12-19 23:59')));
        $this->assertSame('17.50', $vat->rateFor($standard, Carbon::parse('2026-12-20')));
        $this->assertNull($vat->rateFor($standard, Carbon::parse('1999-12-31')));
        $this->assertNull($vat->rateFor($this->category('Exempt'), now()));
        $this->assertSame('0.00', $vat->rateFor($this->category('Zero'), now()));
    }

    public function test_exclusive_prices_add_vat_and_inclusive_prices_hold_it(): void
    {
        $this->mode('registered');
        $u = $this->unit(price: '1000');
        $i = $this->sell([[$u, '1']]);
        $this->assertSame(['1000.00', '150.00', '1150.00'], $this->figures($i));
        $this->assertSame(['Standard', '15.00', '150.00', '1000.00'], [$i->items[0]->vat_category_name, (string) $i->items[0]->vat_rate, (string) $i->items[0]->vat_amount, (string) $i->items[0]->line_total]);

        $this->mode('registered', included: true);
        $i = $this->sell([[$this->unit(price: '1150'), '1']]);
        $this->assertSame(['1150.00', '150.00', '1150.00'], $this->figures($i));
        $this->assertTrue($i->prices_include_vat);
    }

    public function test_line_vat_is_rounded_half_up_and_the_total_is_the_sum_of_lines(): void
    {
        $this->mode('registered');
        $i = $this->sell([[$this->unit(price: '33.33'), '1'], [$this->unit(price: '33.33'), '1'], [$this->unit(price: '33.33'), '1']]);

        $this->assertSame(['5.00', '5.00', '5.00'], $i->items->map(fn ($it) => (string) $it->vat_amount)->all());
        $this->assertSame(['99.99', '15.00', '114.99'], $this->figures($i));
        $this->assertSame('0.02', app(VatService::class)->vatOn('0.10', '15')); // 0.015
    }

    /** @param list<string> $nets */
    #[DataProvider('discounts')]
    public function test_discount_shares_add_up_and_stay_inside_their_line(array $nets, string $discount, ?array $expected): void
    {
        $shares = app(VatService::class)->shareDiscount($nets, $discount);

        $expected && $this->assertSame($expected, $shares);
        $this->assertSame($discount, array_reduce($shares, fn ($c, $s) => bcadd($c, $s, 2), '0.00'));
        foreach ($shares as $k => $s) {
            $this->assertTrue(bccomp($s, '0', 2) >= 0 && bccomp($s, $nets[$k], 2) <= 0, "$s of {$nets[$k]}");
        }
    }

    public static function discounts(): array
    {
        return [
            'remainder on the last line' => [['33.33', '33.33', '33.33'], '10.00', ['3.33', '3.33', '3.34']],
            'by value' => [['100.00', '300.00'], '40.00', ['10.00', '30.00']],
            'many tiny lines' => [['1.00', '1.00', '1.00', '1.00'], '0.02', null],
            'almost everything' => [array_fill(0, 7, '0.01'), '0.03', null],
            'a free last line' => [['10.00', '10.00', '10.00', '0.00'], '1.00', null],
        ];
    }

    public function test_the_invoice_discount_lowers_the_vat_base(): void
    {
        $this->mode('registered');
        $i = $this->sell([[$this->unit(price: '100'), '1'], [$this->unit('Trading stage', '300'), '1'], [$this->unit('Exempt', '100'), '1'], [$this->unit(null, '100'), '1']], '60');

        // shares 10, 30, 10, 10: 90 at 15%, 270 at 5%, the rest without VAT
        $this->assertSame(['13.50', '13.50', '0.00', '0.00'], $i->items->map(fn ($it) => (string) $it->vat_amount)->all());
        $this->assertSame(['Standard', 'Trading stage', 'Exempt', null], $i->items->pluck('vat_category_name')->all());
        $this->assertSame(['600.00', '27.00', '567.00'], $this->figures($i));
    }

    public function test_a_line_split_over_two_lots_keeps_its_vat(): void
    {
        $this->mode('registered');
        $u = $this->unit(price: '33.33', stock: '1');
        DB::transaction(fn () => app(StockWriter::class)->receive($u->product, '2', '2027-06-01', 'opening', null, '10'));
        $i = $this->sell([[$u, '3']]);

        $this->assertCount(2, $i->items);
        $this->assertSame(['99.99', '15.00', '114.99'], $this->figures($i));
        $this->assertSame(15.0, round($i->items->sum(fn ($it) => (float) $it->vat_amount), 2));
    }

    public function test_a_later_rate_changes_no_saved_document(): void
    {
        $this->mode('registered');
        $u = $this->unit();
        $i = $this->sell([[$u, '2']]);
        $this->buy($u, '1', '100');
        $tables = ['invoices', 'invoice_items', 'purchases', 'purchase_items'];
        $before = array_map(fn ($t) => DB::table($t)->get()->toArray(), $tables);

        app(VatCategoryService::class)->addRate($this->category('Standard'), '20', '2026-12-15', $this->boss);
        $this->assertEquals($before, array_map(fn ($t) => DB::table($t)->get()->toArray(), $tables));

        $this->assertSame('150.00', (string) $this->giveBack($i, '1')->vat_total); // still the old 15%
        $this->assertSame('200.00', (string) $this->sell([[$u, '1']])->vat_total);
    }

    public function test_partial_returns_add_up_to_the_original_vat(): void
    {
        foreach ([false, true] as $included) {
            $this->mode('registered', $included);
            $i = $this->sell([[$this->unit(price: '33.37'), '3']], '0.10');
            $notes = [$this->giveBack($i, '1'), $this->giveBack($i, '1'), $this->giveBack($i, '1')];

            $sum = fn (string $f) => array_reduce($notes, fn ($c, $n) => bcadd($c, (string) $n->$f, 2), '0.00');
            $this->assertSame((string) $i->vat_total, $sum('vat_total'));
            $this->assertSame((string) $i->total, $sum('total'));
            $this->assertSame((string) $notes[0]->total, $included ? (string) $notes[0]->subtotal : bcadd((string) $notes[0]->subtotal, (string) $notes[0]->vat_total, 2));
        }
    }

    public function test_sales_figures_never_contain_vat(): void
    {
        foreach ([false, true] as $included) {
            $this->mode('registered', $included);
            $a = $this->unit(price: '115');
            $b = $this->unit('Trading stage', '210');
            $i = $this->sell([[$a, '2'], [$b, '1']], '40');
            $this->giveBack($i, '1');
        }
        $q = app(SalesQuery::class);
        $day = new Period('2026-12-15', '2026-12-15');

        $this->assertEqualsWithDelta((float) $q->summary($day)['net'], (float) $q->byProduct($day)->sum(fn ($r) => (float) $r->net), 0.02);
        $this->assertLessThan((float) Invoice::sum('total') - (float) CreditNote::sum('total') - 10, (float) $q->summary($day)['net']);
    }

    public function test_registered_numbers_follow_the_fiscal_year(): void
    {
        $u = $this->unit();
        $this->assertSame('INV-000001', $this->sell([[$u, '1']])->invoice_no);
        $this->mode('registered');
        $this->assertSame('INV-2026-2027-000001', $this->sell([[$u, '1']])->invoice_no);
        $this->assertSame('INV-2026-2027-000002', $this->sell([[$u, '1']])->invoice_no);
        $this->assertSame('INV-2025-2026-000001', $this->sell([[$u, '1']], date: '2026-06-30')->invoice_no);
        $this->assertSame('INV-2026-2027-000003', $this->sell([[$u, '1']], date: '2026-07-01')->invoice_no);
        $this->mode('off');
        $this->assertSame('INV-000002', $this->sell([[$u, '1']])->invoice_no);
        $this->mode('registered');
        $last = null;
        for ($k = 0; $k < 20; $k++) {
            $last = $this->sell([[$u, '1']]);
        }
        $this->assertSame(['INV-2026-2027-000023', '2026-2027', 23], [$last->invoice_no, $last->fiscal_year, (int) $last->serial]);
        $this->get('/invoices/'.$last->invoice_no)->assertOk()->assertSee($last->invoice_no);
    }

    public function test_registered_mode_needs_a_valid_bin(): void
    {
        $save = fn (?string $bin) => $this->errors(fn () => app(VatSettingsService::class)->save(['tax_mode' => 'registered', 'bin' => $bin], $this->boss));
        foreach ([null, '', '12345678', '12345678901234', '12345678a'] as $bad) {
            $this->assertArrayHasKey('bin', $save($bad));
        }
        $this->assertSame('off', app(SettingService::class)->string('tax_mode'));

        $this->mode('registered');
        $this->assertArrayHasKey('bin', $this->errors(fn () => app(CompanyService::class)->save(['company_name' => 'X', 'bin' => null], null, false, $this->boss)));
        $this->assertSame(self::BIN, app(SettingService::class)->string('bin'));
    }

    public function test_turnover_mode_shows_no_vat_and_reports_the_tax(): void
    {
        $this->mode('turnover');
        $i = $this->sell([[$this->unit(), '3']]);
        $this->giveBack($i, '1');

        $this->assertSame(['3000.00', '0.00', '3000.00'], $this->figures($i));
        $this->assertSame(['turnover', 'INV-000001'], [$i->vat_mode_snapshot, $i->invoice_no]);
        $d = app(VatReportData::class)->month('2026-12');
        $this->assertSame(['2000.00', '4.00', '80.00', '0.00'], [$d['turnover_sales'], $d['turnover_rate'], $d['turnover_tax'], $d['output']]);
        $this->get("/invoices/{$i->id}/print")->assertOk()->assertDontSee('BIN')->assertDontSee('Mushak');
    }

    public function test_purchase_vat_stays_out_of_cost_when_it_can_be_claimed_and_joins_it_when_not(): void
    {
        $due = fn () => app(SupplierBalance::class)->for([Supplier::first()->id])[Supplier::first()->id]['due'];
        $this->mode('registered');
        $a = $this->unit(stock: '0');
        $p = $this->buy($a, '10', '100');
        $this->assertSame(['1000.00', '150.00', '1150.00', 'registered'], [(string) $p->subtotal, (string) $p->vat_total, (string) $p->total, $p->vat_mode_snapshot]);
        $this->assertSame(['100.0000', '1150.00'], [$this->avgCost($a), $due()]);

        $this->mode('turnover');
        $b = $this->unit(stock: '0');
        $this->buy($b, '10', '100');
        $this->assertSame(['115.0000', '2300.00'], [$this->avgCost($b), $due()]);
        $second = $this->buy($b, '10', '200', '100'); // the supplier's invoice said 100
        $this->assertSame('162.5000', $this->avgCost($b)); // (1150 + 2100) / 20
        app(PurchaseService::class)->void($second, 'wrong', $this->boss);
        $this->assertSame(['115.0000', '2300.00'], [$this->avgCost($b), $due()]);

        $this->assertArrayHasKey('items.0.vat_amount', $this->errors(fn () => $this->buy($b, '1', '1', '-5')));
    }

    public function test_supplier_returns_give_back_their_share_of_vat(): void
    {
        $this->mode('registered');
        $p = $this->buy($this->unit(stock: '0'), '3', '33.33');
        $item = $p->items()->first();
        $return = fn (string $qty) => app(SupplierReturnService::class)->create(new SupplierReturnData(purchaseId: $p->id, date: '', items: [['purchase_item_id' => $item->id, 'quantity' => $qty]]), $this->boss);
        $notes = [$return('1'), $return('2')];

        $this->assertSame(['5.00', '38.33'], [(string) $notes[0]->vat_total, (string) $notes[0]->total]);
        $this->assertSame((string) $p->total, bcadd((string) $notes[0]->total, (string) $notes[1]->total, 2));
        $this->assertSame('0.00', app(SupplierBalance::class)->for([$p->supplier_id])[$p->supplier_id]['due']);
        $this->assertSame('0.00', app(VatReportData::class)->month('2026-12')['input']);
        $this->get(route('supplier-returns.print', $notes[0]->id))->assertOk()->assertSee('Mushak 6.8')->assertSee('Acme')->assertSee('Draft layout');
    }

    public function test_every_change_is_audited_in_the_same_transaction(): void
    {
        $last = fn (string $action) => AuditLog::where('action', $action)->latest('id')->first();
        $this->mode('registered');
        $this->assertSame([['tax_mode' => 'off'], ['tax_mode' => 'registered']], [$last(AuditAction::VAT_MODE_CHANGED)->old_values, $last(AuditAction::VAT_MODE_CHANGED)->new_values]);
        $this->assertSame(['bin' => self::BIN], $last(AuditAction::VAT_SETTINGS_CHANGED)->new_values);
        $this->assertNull($last(AuditAction::SETTINGS_CHANGED));

        app(VatCategoryService::class)->addRate($this->category('Standard'), '16', '2026-12-16', $this->boss);
        $row = $last(AuditAction::VAT_RATE_CHANGED);
        $this->assertSame('15.00', $row->old_values['rate']);
        $this->assertEquals(['rate' => '16.00', 'effective_from' => '2026-12-16', 'category' => 'Standard'], $row->new_values);

        $u = $this->unit();
        $p = $u->product;
        app(ProductService::class)->update($p, ['name_en' => $p->name_en, 'category_id' => $p->category_id, 'vat_category_id' => $this->category('Zero')->id], [$u->only(['id', 'unit_name', 'qty_in_base', 'is_base', 'mrp', 'wholesale_price', 'barcode'])], null, false, $this->boss);
        $row = $last(AuditAction::VAT_PRODUCT_CATEGORY_CHANGED);
        $this->assertSame(['Standard', 'Zero'], [$row->old_values['vat_category'], $row->new_values['vat_category']]);

        $this->mock(AuditService::class)->shouldReceive('record')->andThrow(new RuntimeException('log down'));
        app()->forgetInstance(SettingService::class);
        foreach ([fn () => app(VatSettingsService::class)->save(['tax_mode' => 'off'], $this->boss), fn () => app(VatCategoryService::class)->addRate($this->category('Zero'), '1', '2026-12-16', $this->boss)] as $change) {
            try {
                $change();
                $this->fail('the log failure must stop the change');
            } catch (RuntimeException $e) {
                $this->assertSame('log down', $e->getMessage());
            }
        }
        $this->assertSame('registered', DB::table('settings')->where('key', 'tax_mode')->value('value'));
        $this->assertSame(1, $this->category('Zero')->rates()->count());
    }

    public function test_rates_are_permanent_and_a_category_in_use_cannot_be_deleted(): void
    {
        $rate = $this->category('Standard')->rates->first();
        foreach ([fn () => $rate->update(['rate' => 1]), fn () => $rate->delete(), fn () => $rate->newQuery()->update(['rate' => 1])] as $change) {
            try {
                $change();
                $this->fail('insert-only');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (Route::getRoutes() as $route) {
            str_contains($route->uri(), 'vat') && $this->assertSame(['GET', 'HEAD'], $route->methods());
        }
        $exempt = $this->unit('Exempt')->product->vat_category_id;
        $this->expectException(QueryException::class);
        DB::table('vat_categories')->where('id', $exempt)->delete();
    }

    public function test_rate_rules(): void
    {
        $add = fn (string $category, string $rate, string $from) => $this->errors(fn () => app(VatCategoryService::class)->addRate($this->category($category), $rate, $from, $this->boss));
        $this->assertArrayHasKey('effective_from', $add('Standard', '10', '2026-11-14')); // 31 days ago
        $this->assertArrayHasKey('rate', $add('Standard', '101', '2026-12-15'));
        $this->assertArrayHasKey('rate', $add('Exempt', '5', '2026-12-15'));
        $this->assertArrayHasKey('effective_from', $add('Standard', '5', 'soon'));
        app(VatCategoryService::class)->addRate($this->category('Standard'), '10', '2026-11-15', $this->boss);
        $this->assertArrayHasKey('effective_from', $add('Standard', '12', '2026-11-15'));
    }

    public function test_switching_a_mode_on_asks_first_and_cancel_changes_nothing(): void
    {
        $mode = fn () => app(SettingService::class)->string('tax_mode');
        $page = Livewire::test(Vat::class)->set('mode', 'registered')->call('save')->assertHasErrors('bin')->assertSet('confirming', false)
            ->set('bin', '১২৩৪৫৬৭৮৯')->set('includeVat', true)->call('save')
            ->assertSee('Rates and rules must be confirmed with your VAT consultant. Existing documents will not change.');
        $page->call('closeDialog')->assertSet('confirming', false);
        $this->assertSame('off', $mode());
        $this->assertSame(0, DB::table('settings')->where('key', 'bin')->count());

        $page->call('save')->call('confirmSave')->assertHasNoErrors();
        $this->assertSame('registered', $mode());
        $this->assertTrue(app(SettingService::class)->bool('prices_include_vat'));
        $this->assertSame(self::BIN, app(SettingService::class)->string('bin'));

        Livewire::test(Vat::class)->set('mode', 'off')->call('save')->assertSet('confirming', false);
        $this->assertSame('off', $mode());
    }

    public function test_category_page_adds_a_category_and_a_rate(): void
    {
        Livewire::test(VatCategories::class)->assertSee('starting data')
            ->call('openAdd')->set('name', 'Medicine')->call('create')->assertHasNoErrors()
            ->call('openAdd')->set('name', 'Medicine')->call('create')->assertHasErrors('name')
            ->call('openRate', $this->category('Medicine')->id)->set('rate', '২.৪')->set('effectiveFrom', '2026-12-10')->assertSee('This date has passed')
            ->call('addRate')->assertHasNoErrors()->assertSee('2.4%')
            ->call('setActive', $this->category('Medicine')->id, false);
        $this->assertFalse($this->category('Medicine')->is_active);
    }

    public function test_registered_prints_show_bin_and_vat_but_never_cost(): void
    {
        app(PrinterProfileService::class)->create(['name' => 'A4 copy', 'paper' => 'a4', 'font_size_pt' => '10', 'margin_mm' => '8', 'show_logo' => false, 'copies' => 1, 'visible_fields' => [], 'is_default' => true], $this->boss);
        $this->mode('registered');
        $i = $this->sell([[$this->unit(price: '1000'), '1']]);
        $html = $this->get("/invoices/{$i->id}/print")->assertOk()->assertSeeInOrder(['BIN: '.self::BIN, 'Mushak 6.3', 'Retailer BIN', '987654321', '15%', '150.00', '1,150.00', 'Draft layout: confirm with your VAT consultant'])
            ->assertDontSee('VAT included')->getContent();
        $this->assertDoesNotMatchRegularExpression('/cost|profit/i', strip_tags($html));
        $n = $this->giveBack($i, '1');
        $this->get("/credit-notes/{$n->id}/print")->assertOk()->assertSeeInOrder([self::BIN, 'Mushak 6.7', '150.00', '1,150.00', 'Draft layout']);

        $this->mode('registered', included: true);
        $this->shop->update(['bin' => null]);
        $j = $this->sell([[$this->unit(price: '1150'), '1']]);
        $this->get("/invoices/{$j->id}/print")->assertOk()->assertSee('VAT included')->assertDontSee('Retailer BIN');

        $this->mode('off');
        $this->get("/invoices/{$i->id}/print")->assertOk()->assertSee('Mushak 6.3'); // a document keeps the mode it was issued in
    }

    public function test_report_groups_by_the_stored_mode_and_skips_void_documents(): void
    {
        $u = $this->unit();
        $this->sell([[$u, '9']]); // off: in neither group
        $this->mode('registered');
        $i = $this->sell([[$u, '4']]);
        $this->giveBack($i, '1');
        app(InvoiceService::class)->void($this->sell([[$u, '5']]), 'wrong', $this->boss);
        $this->sell([[$u, '1']], date: '2026-11-30');
        $this->buy($u, '2', '100');
        app(PurchaseService::class)->void($this->buy($u, '7', '100'), 'wrong', $this->boss);
        $this->mode('turnover');
        $this->sell([[$u, '2']]);

        $this->assertSame([
            'output_invoices' => '600.00', 'output_returns' => '150.00', 'output' => '450.00', 'input_purchases' => '30.00', 'input_returns' => '0.00', 'input' => '30.00', 'net_payable' => '420.00',
            'turnover_sales' => '2000.00', 'turnover_rate' => '4.00', 'turnover_tax' => '80.00',
        ], app(VatReportData::class)->month('2026-12'));
        $this->get('/reports')->assertOk()->assertSee('/reports/vat');
        $this->get('/reports/vat?from=2026-12-01&to=2026-12-31')->assertOk()->assertSee('420.00')->assertSee('80.00');
        $this->get('/reports/vat/print?from=2026-12-01&to=2026-12-31')->assertOk()->assertSee('420.00');
    }

    public function test_only_vat_setting_holders_open_the_pages_and_forms_follow_the_mode(): void
    {
        foreach (['Accountant' => 200, 'Manager' => 403, 'Sales' => 403] as $role => $status) {
            $u = User::factory()->create();
            $u->roles()->attach(Role::where('name', $role)->value('id'));
            Permissions::flush();
            $this->actingAs($u)->get('/settings/vat')->assertStatus($status);
            $this->get('/settings/vat/categories')->assertStatus($status);
        }
        $none = User::factory()->create();
        $none->roles()->attach(tap(Role::create(['name' => 'hub only']), fn ($r) => $r->permissions()->sync(Permission::where('key', 'settings.view')->pluck('id'))));
        Permissions::flush();
        $this->actingAs($none)->get('/settings')->assertOk()->assertDontSee('/settings/vat');

        $this->actingAs($this->boss)->get('/settings')->assertSee('/settings/vat');
        $this->mode('registered');
        Livewire::test(ProductForm::class)->assertSee('VAT category')->assertSee('Trading stage');
        Livewire::test(RetailerForm::class, ['retailer' => $this->shop->id])->assertSee('Retailer BIN')->set('bin', '123')->call('save')->assertHasErrors('bin')
            ->set('bin', '1234567890')->call('save')->assertHasNoErrors();
        $this->assertSame('1234567890', $this->shop->fresh()->bin);
        $this->mode('turnover');
        Livewire::test(ProductForm::class)->assertSee('VAT category');
        Livewire::test(RetailerForm::class, ['retailer' => $this->shop->id])->assertDontSee('Retailer BIN')->call('save')->assertHasNoErrors();
        $this->assertSame('1234567890', $this->shop->fresh()->bin); // hidden, not lost
    }

    public function test_purchase_form_suggests_vat_and_keeps_an_edited_amount(): void
    {
        $this->mode('registered');
        $u = $this->unit(stock: '0');
        $supplier = Supplier::create(['code' => 'S-9', 'name' => 'Acme', 'phone' => '01911111111', 'opening_due' => '0', 'is_active' => true]);
        $form = Livewire::test(PurchaseForm::class)->call('pickSupplier', $supplier->id)->call('addProduct', $u->id)
            ->set('rows.0.quantity', '10')->set('rows.0.unit_cost', '100')->assertViewHas('vatTotal', '150.00')->assertViewHas('total', '1150.00')
            ->call('setVat', 0, '১৪৯.৫')->set('rows.0.quantity', '11')->assertViewHas('vatTotal', '149.50')
            ->call('setVat', 0, 'abc')->call('save')->assertHasErrors('rows.0.vat_amount')
            ->call('setVat', 0, '')->call('save')->assertHasNoErrors();
        $this->assertSame(['0.00', '1100.00'], [(string) Purchase::first()->vat_total, (string) Purchase::first()->total]);
        $form->assertRedirect();
    }

    public function test_pos_sells_with_vat_and_gives_the_browser_todays_rate(): void
    {
        $this->mode('registered');
        $u = $this->unit();
        $plain = $this->unit(null, name: 'Rice');
        $rates = collect(app(PosLookup::class)->units([$u->id, $plain->id]))->pluck('vat_rate', 'unit_id')->all();
        $this->assertSame([$u->id => '15.00', $plain->id => '0.00'], $rates);

        $res = app(Pos::class)->save(['retailer_id' => $this->shop->id, 'token' => 'abc', 'items' => [['unit_id' => $u->id, 'quantity' => '1', 'unit_price' => '1000', 'discount' => '']], 'discount_type' => 'amount', 'discount_value' => '', 'received' => '1200'], app(InvoiceService::class));
        $i = Invoice::find($res['invoice_id']);
        $this->assertSame(['1150.00', '1150.00'], [(string) $i->total, (string) $i->paid_amount]); // the extra 50 is change, not payment
    }
}
