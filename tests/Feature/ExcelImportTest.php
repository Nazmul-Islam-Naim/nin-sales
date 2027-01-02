<?php

namespace Tests\Feature;

use App\Domain\Imports\ImportException;
use App\Domain\Imports\ImportPreview;
use App\Domain\Imports\ImportService;
use App\Domain\Imports\SheetReader;
use App\Domain\Imports\SheetWriter;
use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockWriter;
use App\Livewire\Imports\History;
use App\Livewire\Imports\Index;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ImportLog;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\Role;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

// spec: 026-excel-import
class ExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCT = ['sku' => 'P-1', 'name_bn' => '', 'name_en' => 'Soap', 'category' => 'Care', 'brand' => '', 'base_unit' => 'Piece', 'large_unit' => '', 'large_unit_qty' => '', 'barcode' => '', 'mrp' => '30', 'wholesale_price' => '24', 'min_stock' => '', 'vat_category' => '', 'track_expiry' => '', 'show_on_website' => ''];

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Carbon::setTestNow('2027-01-10 10:00:00');
        app()->setLocale('en');
        $this->boss = $this->userWith(Permission::pluck('key')->all());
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

    private function svc(): ImportService
    {
        return app(ImportService::class);
    }

    /** @param list<list<string>> $rows header included */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'tst');
        (new SheetWriter)->write($path, [['name' => 'data', 'rows' => $rows]]);
        $file = UploadedFile::fake()->createWithContent('my file.xlsx', file_get_contents($path));
        unlink($path);

        return $file;
    }

    /** @param list<array<string, string>> $rows */
    private function sheet(string $type, array $rows): UploadedFile
    {
        $headers = array_keys($this->svc()->importer($type, $this->boss)->columns());

        return $this->xlsx([$headers, ...array_map(fn (array $r) => array_map(fn ($h) => $r[$h] ?? '', $headers), $rows)]);
    }

    /** @param list<array<string, string>> $rows */
    private function preview(string $type, array $rows): ImportPreview
    {
        return $this->svc()->preview($type, $this->sheet($type, $rows), $this->boss);
    }

    /** @param list<array<string, string>> $rows */
    private function import(string $type, array $rows): ImportLog
    {
        return $this->svc()->apply($this->preview($type, $rows)->log->id, $this->boss);
    }

    private function product(string $sku, array $extra = []): array
    {
        return ['sku' => $sku] + $extra + ['name_en' => 'Item '.$sku] + self::PRODUCT;
    }

    /** @return list<string> reasons of the only row, errors first */
    private function reasons(ImportPreview $p): array
    {
        return [...$p->rows[0]->errors, ...$p->rows[0]->warnings];
    }

    private function counts(): array
    {
        return array_map(fn ($t) => DB::table($t)->count(), ['products', 'product_units', 'categories', 'brands', 'retailers', 'areas', 'suppliers', 'stock_lots', 'stock_movements', 'audit_logs']);
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
        } catch (ImportException $e) {
            return $e->getMessage();
        }
        $this->fail('The import was accepted.');
    }

    public function test_every_sample_template_imports_cleanly_in_the_recommended_order(): void
    {
        foreach (array_keys(ImportService::TYPES) as $type) {
            $file = UploadedFile::fake()->createWithContent("$type.xlsx", file_get_contents(base_path("docs/import-templates/$type.xlsx")));
            $p = $this->svc()->preview($type, $file, $this->boss);
            $this->assertSame([], array_merge(...array_map(fn ($r) => $r->errors, $p->rows)), $type);
            $log = $this->svc()->apply($p->log->id, $this->boss);
            $this->assertSame([2, 2, 0, 'completed'], [$log->total_rows, $log->success_rows, $log->failed_rows, $log->status], $type);
        }

        $soap = Product::where('sku', 'P-001')->firstOrFail();
        $this->assertSame('সাবান', $soap->name_bn);
        $this->assertSame([['Piece', '1.000', '30.00', '24.00', '8901234567890'], ['Carton', '48.000', '1440.00', '1152.00', null]],
            $soap->units()->orderBy('id')->get()->map(fn ($u) => [$u->unit_name, $u->qty_in_base, $u->mrp, $u->wholesale_price, $u->barcode])->all());
        $this->assertSame(['20.0000', '500.000'], [bcadd((string) DB::table('products')->where('id', $soap->id)->value('avg_cost'), '0', 4), bcadd((string) StockLot::where('product_id', $soap->id)->value('quantity'), '0', 3)]);
        $this->assertSame('2027-06-30', StockLot::whereNotNull('expiry_date')->firstOrFail()->expiry_date->toDateString());
        $rahim = Retailer::where('code', 'R-001')->firstOrFail();
        $this->assertSame(['01711111111', '50000.00', '12500.00', '2026-12-31', 'Mirpur'], [$rahim->phone, $rahim->credit_limit, $rahim->opening_due, $rahim->opening_date->toDateString(), $rahim->area->name]);
        $this->assertSame('80000.00', Supplier::where('code', 'S-001')->value('opening_due'));
    }

    public function test_the_downloaded_template_is_accepted_and_lists_live_values(): void
    {
        $this->import('products', [$this->product('P-1', ['category' => 'Fresh & Dairy'])]);
        foreach (array_keys(ImportService::TYPES) as $type) {
            if ($type === 'retailer_due' || $type === 'supplier_due') {
                continue; // nothing to owe yet; the page blocks them
            }
            $path = $this->svc()->template($type, $this->boss);
            $headers = array_keys($this->svc()->importer($type, $this->boss)->columns());
            $this->assertSame([], app(SheetReader::class)->read($path, 'xlsx', $headers), $type);
            unlink($path);
        }
        $res = $this->get('/imports/templates/products')->assertOk()->assertDownload('products.xlsx');
        $zip = new ZipArchive;
        $zip->open($res->getFile()->getPathname());
        $this->assertStringContainsString('Fresh &amp; Dairy', $zip->getFromName('xl/worksheets/sheet3.xml'));
        $this->assertStringContainsString('lists!$A$2:$A$2', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->get('/imports/templates/nonsense')->assertNotFound();
    }

    public function test_preview_saves_no_business_data(): void
    {
        $before = $this->counts();
        $p = $this->preview('products', [$this->product('P-1'), $this->product('P-2', ['mrp' => 'x'])]);
        $this->assertSame($before, $this->counts());
        $this->assertSame(['previewed', 2, 1, 1], [$p->log->status, $p->log->total_rows, $p->log->success_rows, $p->log->failed_rows]);
    }

    public function test_one_bad_row_among_ten_is_skipped_and_listed_in_the_error_report(): void
    {
        $rows = array_map(fn ($i) => $this->product("P-$i", $i === 4 ? ['mrp' => '-5'] : []), range(1, 10));
        $log = $this->import('products', $rows);
        $this->assertSame([10, 9, 1], [$log->total_rows, $log->success_rows, $log->failed_rows]);
        $this->assertSame(9, Product::count());

        $headers = ['Row', 'Reason', ...array_keys(self::PRODUCT)];
        $report = app(SheetReader::class)->read(Storage::disk('local')->path($log->error_file_path), 'xlsx', $headers);
        $this->assertCount(1, $report);
        $this->assertSame(['5', 'mrp: cannot be negative', 'P-4'], [$report[2]['Row'], $report[2]['Reason'], $report[2]['sku']]);
        $this->assertCount(2, Storage::disk('local')->files('imports')); // the upload and the latest report only
    }

    public function test_duplicates_in_the_database_or_the_file_are_rejected_and_old_records_stay(): void
    {
        $this->import('products', [$this->product('P-1', ['barcode' => '111'])]);
        $p = $this->preview('products', [$this->product('p-1', ['mrp' => '99']), $this->product('P-2', ['barcode' => '111']), $this->product('P-3', ['barcode' => '333']), $this->product('P-4', ['barcode' => '333']), $this->product('P-3')]);
        $this->assertSame([false, false, true, false, false], array_map(fn ($r) => $r->ok(), $p->rows));
        $this->assertSame('barcode: already used in row 4 of this file', $p->rows[3]->errors[0]);
        $this->assertSame('30.00', ProductUnit::firstOrFail()->mrp);

        $this->import('retailers', [['shop_name' => 'Old', 'phone' => '01711111111']]);
        $p = $this->preview('retailers', [['shop_name' => 'New', 'phone' => '+880 1711-111111'], ['shop_name' => 'A', 'phone' => '1811111111'], ['shop_name' => 'B', 'phone' => '০১৮১১১১১১১১']]);
        $this->assertSame([false, true, false], array_map(fn ($r) => $r->ok(), $p->rows));

        $this->import('suppliers', [['name' => 'Square Ltd']]);
        $p = $this->preview('suppliers', [['name' => 'square ltd'], ['name' => 'SquareLtd']]);
        $this->assertSame([false, true], array_map(fn ($r) => $r->ok(), $p->rows));
        $this->assertStringContainsString('Square Ltd', $p->rows[1]->warnings[0]);
    }

    public function test_importing_the_same_files_again_changes_nothing(): void
    {
        $files = [
            'products' => [$this->product('P-1')], 'opening_stock' => [['sku' => 'P-1', 'quantity' => '5', 'unit_cost' => '10']],
            'retailers' => [['shop_name' => 'A', 'phone' => '01711111111']], 'retailer_due' => [['retailer_phone' => '01711111111', 'due_amount' => '50', 'as_of_date' => '2027-01-01']],
        ];
        foreach ($files as $type => $rows) {
            $this->import($type, $rows);
        }
        $before = $this->counts();
        foreach ($files as $type => $rows) {
            $this->assertSame(0, $this->preview($type, $rows)->valid(), $type);
        }
        $this->assertSame($before, $this->counts());
    }

    public function test_opening_stock_writes_one_lot_and_movement_and_sets_the_average_cost(): void
    {
        $this->import('products', [$this->product('P-1'), $this->product('P-2', ['track_expiry' => 'Y'])]);
        $log = $this->import('opening_stock', [['sku' => 'p-1', 'quantity' => '12.5', 'unit_cost' => '20.25'], ['sku' => 'P-2', 'quantity' => '3', 'unit_cost' => '0', 'expiry_date' => '2026-12-01']]);
        $this->assertSame(2, $log->success_rows);
        $this->assertSame([2, 2], [StockLot::count(), StockMovement::where('type', 'opening')->count()]);
        $this->assertSame('20.2500', bcadd((string) DB::table('products')->where('sku', 'P-1')->value('avg_cost'), '0', 4));
        $this->assertSame(1, AuditLog::where('action', AuditAction::PRODUCT_COST_CHANGED)->count());
    }

    public function test_opening_stock_refuses_bad_rows(): void
    {
        $this->import('products', [$this->product('P-1'), $this->product('P-2', ['track_expiry' => 'Y'])]);
        $ok = ['sku' => 'P-1', 'quantity' => '5', 'unit_cost' => '10'];
        foreach ([
            'quantity: must be more than 0' => ['quantity' => '0'] + $ok, 'quantity: cannot be negative' => ['quantity' => '-1'] + $ok,
            'unit_cost: required' => ['unit_cost' => ''] + $ok, 'sku: no product has this SKU' => ['sku' => 'P-9'] + $ok,
            'expiry_date: this product tracks expiry, a date is required' => ['sku' => 'P-2'] + $ok, 'expiry_date: write the date as YYYY-MM-DD' => ['sku' => 'P-2', 'expiry_date' => '31/12/2027'] + $ok,
        ] as $reason => $row) {
            $this->assertSame([$reason], $this->reasons($this->preview('opening_stock', [$row])));
        }

        DB::transaction(fn () => app(StockWriter::class)->receive(Product::where('sku', 'P-1')->firstOrFail(), '4', null, 'adjustment', null, '7'));
        $this->assertStringContainsString('already has stock movements', $this->reasons($this->preview('opening_stock', [$ok]))[0]);
    }

    public function test_opening_due_is_set_once_for_known_parties_only(): void
    {
        $this->assertSame('imports.errors.retailers_first', $this->refusal(fn () => $this->preview('retailer_due', [['retailer_phone' => '01711111111']])));
        $this->import('retailers', [['shop_name' => 'A', 'phone' => '01711111111'], ['shop_name' => 'B', 'phone' => '01722222222']]);
        $ok = ['retailer_phone' => '01711111111', 'due_amount' => '1,250.50', 'as_of_date' => '2026-12-31'];
        foreach ([
            'as_of_date: cannot be in the future' => ['as_of_date' => '2027-01-11'] + $ok, 'retailer_phone: not found' => ['retailer_phone' => '01999999999'] + $ok,
            'due_amount: must be more than 0' => ['due_amount' => '0'] + $ok,
        ] as $reason => $row) {
            $this->assertSame([$reason], $this->reasons($this->preview('retailer_due', [$row])));
        }
        $this->import('retailer_due', [$ok]);
        $a = Retailer::where('phone', '01711111111')->firstOrFail();
        $this->assertSame(['1250.50', '2026-12-31'], [$a->opening_due, $a->opening_date->toDateString()]);
        $this->assertSame('0.00', Retailer::where('phone', '01722222222')->value('opening_due'));
        $this->assertSame(1, AuditLog::where('action', AuditAction::OPENING_DUE_CHANGED)->count());
        $this->assertStringContainsString('already has an opening due', $this->reasons($this->preview('retailer_due', [$ok]))[0]);

        $this->import('suppliers', [['name' => 'ABC']]);
        $this->assertFalse($this->preview('supplier_due', [['supplier_name' => 'XYZ', 'due_amount' => '5', 'as_of_date' => '2026-12-31']])->rows[0]->ok());
        $this->import('supplier_due', [['supplier_name' => 'abc', 'due_amount' => '5', 'as_of_date' => '46387']]); // a real Excel date cell
        $this->assertSame('2026-12-31', Supplier::firstOrFail()->opening_date->toDateString());
    }

    public function test_missing_names_are_created_once_and_unknown_vat_is_rejected(): void
    {
        $this->import('products', [$this->product('P-1', ['category' => 'Care', 'brand' => 'Lux']), $this->product('P-2', ['category' => 'care', 'brand' => 'LUX'])]);
        $this->assertSame([1, 1], [Category::where('name_en', 'Care')->count(), Brand::count()]);
        $this->import('retailers', [['shop_name' => 'A', 'phone' => '01711111111', 'area' => 'Mirpur'], ['shop_name' => 'B', 'phone' => '01722222222', 'area' => 'mirpur']]);
        $this->assertSame(1, Area::count());

        $row = [$this->product('P-3', ['vat_category' => 'No such'])];
        $this->assertSame(['vat_category: ignored, VAT is switched off'], $this->reasons($this->preview('products', $row)));
        app(SettingService::class)->set('tax_mode', 'registered', $this->boss);
        $this->assertSame(['vat_category: no such VAT category'], $this->reasons($this->preview('products', $row)));

        Brand::firstOrFail()->delete(); // its name stays reserved by the unique index
        $this->assertStringContainsString('deleted entry', $this->reasons($this->preview('products', [$this->product('P-4', ['brand' => 'Lux'])]))[0]);
    }

    public function test_a_failure_on_the_last_row_saves_nothing_and_marks_the_log_failed(): void
    {
        $id = $this->preview('products', [$this->product('P-1'), $this->product('P-2'), $this->product('P-3')])->log->id;
        $before = $this->counts();
        Product::creating(fn (Product $p) => $p->sku === 'P-3' ? throw new RuntimeException('disk full') : null);
        $this->assertSame('imports.errors.failed', $this->refusal(fn () => $this->svc()->apply($id, $this->boss)));
        $this->assertSame($before, $this->counts());
        $this->assertSame(['failed', 0], [ImportLog::find($id)->status, ImportLog::find($id)->success_rows]);
        $this->assertSame('imports.errors.not_pending', $this->refusal(fn () => $this->svc()->apply($id, $this->boss)));
    }

    public function test_rows_are_checked_again_at_apply(): void
    {
        $id = $this->preview('products', [$this->product('P-1'), $this->product('P-2')])->log->id;
        $this->import('products', [$this->product('P-1', ['name_en' => 'First'])]);
        $log = $this->svc()->apply($id, $this->boss);
        $this->assertSame([1, 1], [$log->success_rows, $log->failed_rows]);
        $this->assertSame('First', Product::where('sku', 'P-1')->value('name_en'));
        $this->assertNotNull($log->error_file_path);
    }

    public function test_wrong_oversized_and_broken_files_are_refused_without_a_log(): void
    {
        $headers = array_keys(self::PRODUCT);
        $refuse = fn (UploadedFile $f) => $this->refusal(fn () => $this->svc()->preview('products', $f, $this->boss));
        $this->assertSame('imports.errors.wrong_template', $refuse($this->xlsx([array_reverse($headers), array_values(self::PRODUCT)])));
        $this->assertSame('imports.errors.wrong_template', $refuse($this->sheet('suppliers', [['name' => 'A']])));
        $this->assertSame('imports.errors.no_rows', $refuse($this->xlsx([$headers])));
        $this->assertSame('imports.errors.too_many_rows', $refuse(UploadedFile::fake()->createWithContent('a.csv', implode(',', $headers)."\n".str_repeat("x,\n", 5001))));
        $this->assertSame('imports.errors.file_size', $refuse(UploadedFile::fake()->create('a.xlsx', 5121)));
        $this->assertSame('imports.errors.file_type', $refuse(UploadedFile::fake()->createWithContent('a.php', 'x')));
        $this->assertSame('imports.errors.unreadable', $refuse(UploadedFile::fake()->createWithContent('a.xlsx', 'not a zip')));
        $this->assertSame('imports.errors.csv_encoding', $refuse(UploadedFile::fake()->createWithContent('a.csv', "sku\xff\xfe")));
        $this->assertSame(0, ImportLog::count());
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    /** A file as Excel itself saves it: shared strings, number cells, sparse cells, a formula with its cached value. */
    public function test_an_excel_saved_file_is_read_as_values_only(): void
    {
        $file = $this->sheet('retailers', []);
        $path = $file->getRealPath();
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $row = '<row r="4"><c r="B4" t="s"><v>0</v></c><c r="D4"><v>1.711111111E9</v></c><c r="G4"><f>1000*50+SUM(A1:A9)</f><v>50000.5</v></c></row>'
            .'<row r="6"><c r="B6" t="inlineStr"><is><t>=cmd|calc</t></is></c><c r="D6" t="inlineStr"><is><t>01722222222</t></is></c></row>';
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('</sheetData>', $row.'</sheetData>', $xml));
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><r><t>Rahim </t></r><r><t>Store</t></r><rPh><t>x</t></rPh></si></sst>');
        $zip->close();

        $p = $this->svc()->preview('retailers', $file, $this->boss);
        $this->assertSame([4, 6], array_map(fn ($r) => $r->row, $p->rows));
        $this->assertSame(['Rahim Store', '01711111111', '50000.50'], [$p->rows[0]->data['shop_name'], $p->rows[0]->data['phone'], $p->rows[0]->data['credit_limit']]);
        $this->assertSame('=cmd|calc', $p->rows[1]->data['shop_name']);
    }

    /** @return array<string, array{string}> */
    public static function separators(): array
    {
        return ['comma' => [','], 'semicolon' => [';'], 'tab' => ["\t"]];
    }

    #[DataProvider('separators')]
    public function test_csv_with_bom_bangla_and_shifted_columns(string $sep): void
    {
        $lines = [['code', 'shop_name', 'owner_name', 'phone', 'address', 'area', 'credit_limit'], ['', 'জনতা স্টোর', '', '01711111111', '"Mirpur 10, Dhaka"', 'Mirpur', '100'], ['', 'B', '', '01722222222', 'Mirpur 10', 'Dhaka', 'Mirpur', '100']];
        $csv = "\xEF\xBB\xBF".implode("\r\n", array_map(fn ($l) => implode($sep, $l), $lines));
        $p = $this->svc()->preview('retailers', UploadedFile::fake()->createWithContent('a.csv', $csv), $this->boss);
        $this->assertSame(['জনতা স্টোর', 'Mirpur 10, Dhaka'], [$p->rows[0]->data['shop_name'], $p->rows[0]->data['address']]);
        $this->assertTrue($p->rows[0]->ok());
        $this->assertContains('the row has more columns than the template', $p->rows[1]->errors);
    }

    public function test_apply_writes_the_audit_row_and_a_failed_audit_rolls_back(): void
    {
        $log = $this->import('suppliers', [['name' => 'A'], ['name' => '', 'phone' => '01911111111']]);
        $row = AuditLog::where('action', AuditAction::IMPORT_COMPLETED)->firstOrFail();
        $this->assertEquals(['type' => 'suppliers', 'file' => 'my file.xlsx', 'total' => 2, 'success' => 1, 'failed' => 1, 'import_log_id' => $log->id], $row->new_values);

        $id = $this->preview('suppliers', [['name' => 'B']])->log->id;
        $this->partialMock(AuditService::class, fn ($m) => $m->shouldReceive('record')->andThrow(new RuntimeException('audit down')));
        $this->refusal(fn () => $this->svc()->apply($id, $this->boss));
        $this->assertSame([1, 'failed'], [Supplier::count(), ImportLog::find($id)->status]);
    }

    public function test_numbers_given_in_the_file_are_never_reused_by_the_counter(): void
    {
        $this->import('retailers', [['code' => 'R-000001', 'shop_name' => 'A', 'phone' => '01711111111'], ['shop_name' => 'B', 'phone' => '01722222222']]);
        $this->import('suppliers', [['code' => 'S-000001', 'name' => 'A'], ['name' => 'B']]);
        $this->assertSame(['R-000001', 'R-000002'], Retailer::orderBy('id')->pluck('code')->all());
        $this->assertSame(['S-000001', 'S-000002'], Supplier::orderBy('id')->pluck('code')->all());
    }

    public function test_access_follows_the_import_and_the_data_permissions(): void
    {
        $id = $this->preview('suppliers', [['name' => 'A'], ['name' => '', 'phone' => '01911111111']])->log->id;
        $this->get("/imports/$id/errors")->assertOk()->assertDownload("import-$id-errors.xlsx");
        $this->get('/imports')->assertOk();
        $this->get('/imports/history')->assertOk()->assertSee('my file.xlsx');

        $viewer = $this->userWith(['import.view']);
        $this->actingAs($viewer)->get('/imports')->assertForbidden();
        $this->actingAs($viewer)->get('/imports/templates/suppliers')->assertForbidden();
        Livewire::actingAs($viewer)->test(Index::class)->assertForbidden();
        $this->actingAs($viewer)->get('/imports/history')->assertOk();

        $runner = $this->userWith(['import.run', 'supplier.update']);
        $this->actingAs($runner)->get('/imports')->assertOk()->assertDontSee('value="products"', false)->assertSee('value="suppliers"', false);
        $this->actingAs($runner)->get('/imports/history')->assertForbidden();
        $this->actingAs($runner)->get("/imports/$id/errors")->assertForbidden();
        Livewire::actingAs($runner)->test(History::class)->assertForbidden();
        $this->actingAs($runner)->get('/imports/templates/products')->assertForbidden();
        $this->assertSame('imports.errors.not_pending', $this->refusal(fn () => $this->svc()->apply($id, $runner))); // not their file
        $this->assertSame('previewed', ImportLog::find($id)->status);

        foreach (Route::getRoutes() as $r) {
            if (str_starts_with($r->uri(), 'imports')) {
                $this->assertSame(['GET', 'HEAD'], $r->methods());
            }
        }
        $this->expectException(AuthorizationException::class);
        $this->svc()->preview('products', UploadedFile::fake()->create('a.xlsx'), $runner);
    }

    public function test_a_credit_limit_needs_its_own_permission(): void
    {
        $u = $this->userWith(['import.run', 'retailer.update']);
        $p = $this->svc()->preview('retailers', $this->sheet('retailers', [['shop_name' => 'A', 'phone' => '01711111111', 'credit_limit' => '500'], ['shop_name' => 'B', 'phone' => '01722222222']]), $u);
        $this->assertSame([false, true], array_map(fn ($r) => $r->ok(), $p->rows));
    }

    public function test_the_page_names_the_real_upload_limit_and_explains_a_failed_upload(): void
    {
        $mb = intdiv((int) min(ImportService::MAX_BYTES, UploadedFile::getMaxFilesize()), 1024 * 1024);
        $this->get('/imports')->assertOk()->assertSee(__('imports.hints.file', ['mb' => $mb]));
        app()->setLocale('bn');
        $this->assertStringContainsString('সীমার চেয়ে বড়', __('validation.uploaded', ['attribute' => __('validation.attributes.file')]));
        $this->assertStringStartsWith('ফাইল ', __('validation.uploaded', ['attribute' => __('validation.attributes.file')]));
    }

    public function test_the_page_shows_reasons_in_words_then_applies_once(): void
    {
        Carbon::setTestNow(); // Livewire deletes uploads that look older than a day
        $page = Livewire::test(Index::class)->set('type', 'suppliers')->call('check')->assertHasErrors('file')
            ->set('file', $this->sheet('suppliers', [['name' => 'A'], ['name' => '', 'phone' => '01911111111']]))->call('check')->assertHasNoErrors()
            ->assertSee('Rejected')->assertSee('name: required')->assertSee('Save 1 valid rows');
        $this->assertSame(0, Supplier::count());
        $page->call('apply')->assertHasNoErrors()->assertSee('1 rows saved, 1 rows rejected.')->call('apply');
        $this->assertSame([1, 1], [Supplier::count(), ImportLog::count()]);

        Livewire::test(Index::class)->set('type', 'suppliers')->set('file', $this->sheet('retailers', []))->call('check')->assertHasErrors('file')->assertSee('Wrong template');
    }
}
