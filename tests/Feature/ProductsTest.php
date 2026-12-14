<?php

namespace Tests\Feature;

use App\Domain\Products\BrandService;
use App\Domain\Products\CategoryService;
use App\Domain\Products\ProductLookup;
use App\Domain\Products\ProductRuleException;
use App\Domain\Products\ProductService;
use App\Domain\Products\ProductUsage;
use App\Domain\Products\UnitConverter;
use App\Livewire\Products as Pages;
use App\Livewire\Products\Form;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    private const COST = '4321.5678'; // sentinel: must never reach a user without product.view_cost

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Storage::fake('public'); // never touches real storage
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

    private function editor(): User
    {
        return $this->userWith(['product.view', 'product.update']);
    }

    private function svc(): ProductService
    {
        return app(ProductService::class);
    }

    private function cat(string $name = 'Soap', ?int $parent = null): Category
    {
        return Category::create(['name_en' => $name, 'parent_id' => $parent]);
    }

    private function units(array $over = []): array
    {
        return array_replace_recursive([
            ['unit_name' => 'Piece', 'qty_in_base' => 1, 'is_base' => true, 'mrp' => 100, 'wholesale_price' => 80, 'barcode' => null],
            ['unit_name' => 'Carton', 'qty_in_base' => 12, 'is_base' => false, 'mrp' => 1200, 'wholesale_price' => 900, 'barcode' => null],
        ], $over);
    }

    private function data(array $over = []): array
    {
        return $over + ['name_en' => 'Lux Soap', 'name_bn' => 'লাক্স সাবান', 'category_id' => $this->cat('C'.uniqid())->id, 'min_stock' => 5];
    }

    private function make(array $data = [], ?array $units = null, ?User $by = null): Product
    {
        return $this->svc()->create($this->data($data), $units ?? $this->units(), null, $by ?? $this->editor());
    }

    private function png(int $w = 1600, int $h = 800, string $name = 'a.png'): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);

        return UploadedFile::fake()->createWithContent($name, ob_get_clean());
    }

    private function priceRows(): int
    {
        return AuditLog::where('action', 'product.price_changed')->count();
    }

    // 1
    public function test_create_with_base_and_carton_and_converter(): void
    {
        $p = $this->make();
        $this->assertCount(2, $p->units);
        $this->assertSame(0, (int) DB::table('products')->where('id', $p->id)->value('avg_cost'));
        $carton = $p->units->firstWhere('unit_name', 'Carton');
        $c = new UnitConverter;
        $this->assertSame('24.000', $c->toBase($carton, 2));
        $this->assertSame('2.500', $c->fromBase($carton, 30));
        $this->assertSame(1, AuditLog::where('action', 'product.created')->count());
    }

    // 2
    public function test_exactly_one_base_unit(): void
    {
        foreach ([
            [['is_base' => true], ['is_base' => true, 'qty_in_base' => 1]], // two bases
            [['is_base' => false], ['is_base' => false]],                    // none
            [['qty_in_base' => 2]],                                          // base qty must be 1
            [[], ['qty_in_base' => 1]],                                      // carton must be > 1
        ] as $over) {
            try {
                $this->make([], $this->units($over));
                $this->fail('accepted');
            } catch (ProductRuleException) {
            }
        }
        $this->assertSame(0, Product::count());
        try {
            $this->make([], array_fill(0, 4, $this->units()[0]));
            $this->fail('4 units accepted');
        } catch (ProductRuleException) {
        }
    }

    // 3
    public function test_sku_generated_and_duplicates_name_the_clash(): void
    {
        $a = $this->make(['name_en' => 'Alpha'], $this->units([['barcode' => '111']]));
        $this->assertMatchesRegularExpression('/^P\d{6}$/', $a->sku);
        $b = $this->make(['name_en' => 'Beta']);
        $this->assertNotSame($a->sku, $b->sku);

        try {
            $this->make(['sku' => $a->sku]);
            $this->fail('dup sku');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Alpha', $e->errors()['sku'][0]);
        }
        try {
            $this->make([], $this->units([['barcode' => '111']]));
            $this->fail('dup barcode');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Alpha', $e->errors()['units.0.barcode'][0]);
        }
        // Barcode clash on another product's carton unit too.
        $this->make(['name_en' => 'Gamma'], $this->units([1 => ['barcode' => '222']]));
        $this->expectException(ValidationException::class);
        $this->make([], $this->units([['barcode' => '222']]));
    }

    // 4
    public function test_price_change_writes_one_audit_row_per_unit_and_other_edits_none(): void
    {
        $by = $this->editor();
        $p = $this->make([], null, $by);
        $this->assertSame(0, $this->priceRows());
        $upd = fn (array $d, array $u) => $this->svc()->update($p->fresh(), $this->data($d + ['category_id' => $p->category_id, 'sku' => $p->sku]), $u, null, false, $by);
        $withIds = fn (array $over = []) => collect($this->units($over))->map(fn ($r, $i) => $r + ['id' => $p->units[$i]->id])->all();

        $upd(['name_en' => 'Renamed'], $withIds()); // name only
        $this->assertSame(0, $this->priceRows());

        $upd(['name_en' => 'Renamed'], $withIds([['mrp' => 110, 'wholesale_price' => 85]])); // both fields of one unit: one row
        $this->assertSame(1, $this->priceRows());
        $row = AuditLog::where('action', 'product.price_changed')->first();
        $this->assertSame('product_unit', $row->entity_type);
        $this->assertSame(['mrp' => '100.00', 'wholesale_price' => '80.00'], $row->old_values);
        $this->assertSame(['mrp' => '110.00', 'wholesale_price' => '85.00'], $row->new_values);

        $upd(['name_en' => 'Renamed'], $withIds([['mrp' => 110, 'wholesale_price' => 85], ['mrp' => 1300]])); // other unit
        $this->assertSame(2, $this->priceRows());
        $this->assertCount(2, $this->svc()->priceHistory($p->fresh()));
        $this->assertSame('Carton', $this->svc()->priceHistory($p->fresh())->first()->unit_name);
    }

    // 5
    public function test_avg_cost_never_reaches_user_without_view_cost(): void
    {
        $p = $this->make();
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => self::COST]);
        $plain = $this->editor();
        $costly = $this->userWith(['product.view', 'product.view_cost']);

        // mass assignment is closed
        $this->assertEquals(0, Product::create(['sku' => 'X1', 'name_en' => 'x', 'category_id' => $p->category_id, 'avg_cost' => 9])->fresh()->avg_cost);

        $found = $this->svc()->find($p->id, $plain);
        $this->assertArrayNotHasKey('avg_cost', $found->getAttributes());
        $this->assertArrayNotHasKey('avg_cost', $found->toArray());
        $this->assertStringNotContainsString(self::COST, $found->toJson());
        $this->assertNull($this->svc()->costFor($p, $plain));
        $this->assertArrayNotHasKey('avg_cost', Product::selectFor($plain)->first()->getAttributes());
        $this->assertArrayNotHasKey('avg_cost', (new ProductLookup)->search($p->sku)->first()->product->getAttributes());

        $this->assertSame(self::COST, $this->svc()->costFor($p, $costly));
        $this->assertArrayHasKey('avg_cost', $this->svc()->find($p->id, $costly)->getAttributes());

        // rendered pages (HTML includes the Livewire snapshot)
        foreach (['/products', "/products/{$p->id}"] as $url) {
            if ($url === '/products' ? class_exists(Pages\Index::class) : class_exists(Pages\Show::class)) {
                $this->actingAs($plain)->get($url)->assertOk()->assertDontSee(self::COST)->assertDontSee('avg_cost');
            }
        }
    }

    // 6
    public function test_wholesale_above_mrp_is_still_saved(): void
    {
        $p = $this->make([], $this->units([['mrp' => 50, 'wholesale_price' => 80]]));
        $this->assertSame('80.00', $p->units[0]->wholesale_price);
        $this->expectException(ValidationException::class); // zero price is not allowed
        $this->make([], $this->units([['mrp' => 0]]));
    }

    // 7
    public function test_used_product_cannot_be_deleted_or_lose_a_unit_but_can_be_deactivated(): void
    {
        $by = $this->editor();
        $p = $this->make(['name_en' => 'Zed'], null, $by);
        $this->app->bind(ProductUsage::class, fn () => new class implements ProductUsage
        {
            public function hasTransactions(Product $p): bool
            {
                return true;
            }

            public function unitUsed(ProductUnit $u): bool
            {
                return true;
            }
        });
        $svc = $this->svc();
        $this->assertNotNull($svc->find($p->id, $by));

        try {
            $svc->delete($p, $by);
            $this->fail('deleted');
        } catch (ProductRuleException) {
        }
        $this->assertNull($p->fresh()->deleted_at);

        $base = $this->units()[0] + ['id' => $p->units[0]->id];
        try {
            $svc->update($p->fresh(), $this->data(['sku' => $p->sku, 'category_id' => $p->category_id]), [$base], null, false, $by); // carton removed
            $this->fail('unit removed');
        } catch (ProductRuleException) {
        }
        $this->assertCount(2, $p->fresh()->units);

        $svc->setActive($p, false, $by);
        $this->assertCount(0, (new ProductLookup)->search('Zed'));
        $this->assertSame(1, AuditLog::where('action', 'product.deactivated')->count());
    }

    public function test_unused_product_soft_deletes(): void
    {
        $by = $this->editor();
        $p = $this->make([], null, $by);
        $this->svc()->delete($p, $by);
        $this->assertSoftDeleted('products', ['id' => $p->id]);
        $this->assertSame(2, ProductUnit::where('product_id', $p->id)->count());
    }

    // 8
    public function test_category_cycle_and_delete_rules(): void
    {
        $by = $this->editor();
        $svc = app(CategoryService::class);
        $a = $svc->create(['name_en' => 'A'], $by);
        $b = $svc->create(['name_en' => 'B', 'parent_id' => $a->id], $by);
        $c = $svc->create(['name_en' => 'C', 'parent_id' => $b->id], $by);

        foreach ([$a->id, $b->id, $c->id] as $parent) { // self, child, grandchild as new parent of A
            try {
                $svc->update($a, ['name_en' => 'A', 'parent_id' => $parent], $by);
                $this->fail('cycle');
            } catch (ProductRuleException $e) {
                $this->assertSame('products.errors.category_cycle', $e->getMessage());
            }
        }
        $svc->update($c, ['name_en' => 'C', 'parent_id' => $a->id], $by); // legal move
        $this->assertSame([0, 1, 1], array_column($svc->tree(), 'depth'));

        $this->expectException(ProductRuleException::class); // has children
        try {
            $svc->delete($a, $by);
        } finally {
            $this->assertNull($a->fresh()->deleted_at);
        }
    }

    public function test_category_and_brand_with_products_cannot_be_deleted(): void
    {
        $by = $this->editor();
        $p = $this->make(['brand_id' => ($brand = Brand::create(['name' => 'Unilever']))->id]);
        foreach ([fn () => app(CategoryService::class)->delete($p->category, $by), fn () => app(BrandService::class)->delete($brand, $by)] as $try) {
            try {
                $try();
                $this->fail('deleted');
            } catch (ProductRuleException) {
            }
        }
        $empty = app(CategoryService::class)->create(['name_en' => 'Empty'], $by);
        app(CategoryService::class)->delete($empty, $by);
        $this->assertSoftDeleted('categories', ['id' => $empty->id]);
        $this->assertSame(1, AuditLog::where('action', 'category.deleted')->count());
        $this->expectException(ValidationException::class); // soft-deleted name still reserved
        app(CategoryService::class)->create(['name_en' => 'Empty'], $by);
    }

    // 9
    public function test_lookup_finds_by_barcode_sku_and_names_and_skips_inactive(): void
    {
        $by = $this->editor();
        $p = $this->make(['name_en' => 'Lux Soap', 'name_bn' => 'সাবান লাক্স', 'sku' => 'LUX1'], $this->units([1 => ['barcode' => '8901']]));
        $other = $this->make(['name_en' => 'Dove', 'name_bn' => 'ডাভ'], $this->units([['barcode' => '8902']]));
        $inactive = $this->make(['name_en' => 'Lux Hidden', 'is_active' => false]);
        $lookup = new ProductLookup;

        $hit = $lookup->search('8901')->first(); // carton barcode returns that unit
        $this->assertSame($p->id, $hit->product->id);
        $this->assertSame('Carton', $hit->unit->unit_name);
        $this->assertSame('12.000', $hit->qty_in_base);
        $this->assertSame('1200.00', $hit->mrp);

        $this->assertSame($p->id, $lookup->search('LUX1')->first()->product->id);
        $this->assertSame($p->id, $lookup->search('সাবান')->first()->product->id);   // bn prefix
        $this->assertSame($other->id, $lookup->search('Dov')->first()->product->id);  // en prefix
        $this->assertSame($p->id, $lookup->search('Soap')->first()->product->id);     // contains
        $this->assertSame(['Lux Soap'], $lookup->search('Lux')->pluck('product.name_en')->all()); // inactive excluded
        $this->assertCount(0, $lookup->search($inactive->sku));
        $this->assertCount(0, $lookup->search('%')); // wildcard is escaped
        $this->assertCount(1, $lookup->search('Lux', 1));

        // exact tiers must be index lookups, not scans (sqlite plan; the name tiers rely on the name indexes in MySQL)
        [$barcode, $sku] = $lookup->tiers('8901');
        $plan = fn ($q) => collect(DB::select('EXPLAIN QUERY PLAN '.$q->toSql(), $q->getBindings()))->pluck('detail')->implode(' | ');
        $this->assertStringNotContainsString('SCAN product_units', $plan($barcode));
        $this->assertStringContainsString('USING INDEX product_units_barcode_unique', $plan($barcode));
        $this->assertStringNotContainsString('SCAN products', $plan($sku));
    }

    // 10
    public function test_image_rules_resize_and_replace(): void
    {
        $by = $this->editor();
        $disk = Storage::disk('public');
        $p = $this->svc()->create($this->data(), $this->units(), $this->png(), $by);
        $old = $p->image_path;
        $this->assertStringStartsWith("products/{$p->id}/", $old);
        $thumb = preg_replace('/(\.\w+)$/', '_t$1', $old);
        $disk->assertExists([$old, $thumb]);
        $this->assertSame(1200, getimagesizefromstring($disk->get($old))[0]);
        $this->assertSame(200, getimagesizefromstring($disk->get($thumb))[0]);

        $data = $this->data(['sku' => $p->sku, 'category_id' => $p->category_id]);
        $ids = $p->units->pluck('id');
        $u = collect($this->units())->map(fn ($r, $i) => $r + ['id' => $ids[$i]])->all();
        foreach ([UploadedFile::fake()->create('a.txt', 10, 'text/plain'), UploadedFile::fake()->image('big.jpg', 100, 100)->size(3000)] as $bad) {
            try {
                $this->svc()->update($p, $data, $u, $bad, false, $by);
                $this->fail('accepted');
            } catch (ValidationException) {
            }
        }
        $disk->assertExists($old); // failed uploads change nothing

        $p = $this->svc()->update($p, $data, $u, $this->png(300, 300, 'b.png'), false, $by);
        $this->assertNotSame($old, $p->image_path);
        $disk->assertMissing([$old, $thumb]);
        $disk->assertExists($p->image_path);

        $new = $p->image_path;
        $p = $this->svc()->update($p, $data, $u, null, true, $by);
        $this->assertNull($p->image_path);
        $disk->assertMissing($new);
    }

    // 12
    public function test_pages_need_the_right_permission(): void
    {
        $none = $this->userWith(['dashboard.view']);
        $viewer = $this->userWith(['product.view']);
        $this->get('/products')->assertRedirect('/login');
        foreach (['/products', '/products/1'] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        foreach (['/products/create', '/products/categories', '/products/brands', '/products/1/edit'] as $url) {
            $this->actingAs($viewer)->get($url)->assertForbidden();
        }
        $this->actingAs($none)->get('/products/create')->assertForbidden();
        $this->assertSame(
            ['products.index', 'products.create', 'products.categories', 'products.brands', 'products.edit', 'products.show'],
            collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'products'))->map->getName()->values()->all(),
        ); // fixed paths registered before /products/{product}
        $this->assertSame('products.show', app('router')->getRoutes()->match(request()->create('/products/5'))->getName());
        $this->assertSame('products.categories', app('router')->getRoutes()->match(request()->create('/products/categories'))->getName());
    }

    // pages with data rows (empty-state-only tests missed bugs earlier)
    public function test_each_page_renders_with_data_rows(): void
    {
        $by = $this->userWith(['product.view', 'product.update', 'product.view_cost']);
        $brand = Brand::create(['name' => 'Unilever']);
        $p = $this->make(['brand_id' => $brand->id, 'track_expiry' => true], $this->units([['barcode' => '999']]), $by);
        $this->svc()->update($p, $this->data(['sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $brand->id]),
            collect($this->units([['mrp' => 120]]))->map(fn ($r, $i) => $r + ['id' => $p->units[$i]->id])->all(), $this->png(400, 400), false, $by);
        $this->cat('Child', $p->category_id);

        $pages = ['/products' => Pages\Index::class, "/products/{$p->id}" => Pages\Show::class, "/products/{$p->id}/edit" => Form::class,
            '/products/create' => Form::class, '/products/categories' => Pages\Taxonomy::class, '/products/brands' => Pages\Taxonomy::class];
        $ran = 0;
        foreach ($pages as $url => $class) {
            if (class_exists($class)) {
                $this->actingAs($by)->get($url)->assertOk();
                $ran++;
            }
        }
        $ran || $this->markTestSkipped('Livewire pages not built yet.');
        if (class_exists(Pages\Index::class)) {
            $this->actingAs($by)->get('/products')->assertSee('Lux Soap');
        }
    }

    // Regression: the form caught ValidationException and kept only the banner, so no field showed its error.
    public function test_empty_form_reports_each_field_error(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $admin = User::factory()->superAdmin()->create();

        $errors = Livewire::actingAs($admin)->test(Form::class)
            ->call('save')->errors()->keys();

        foreach (['nameEn', 'categoryId', 'units.0.unit_name', 'units.0.mrp', 'units.0.wholesale_price'] as $k) {
            $this->assertContains($k, $errors);
        }
    }
}
