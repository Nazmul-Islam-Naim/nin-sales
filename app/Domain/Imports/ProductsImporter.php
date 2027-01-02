<?php

namespace App\Domain\Imports;

use App\Domain\Products\BrandService;
use App\Domain\Products\CategoryService;
use App\Domain\Products\ProductService;
use App\Domain\Purchases\AverageCost;
use App\Domain\Settings\SettingService;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Models\VatCategory;

class ProductsImporter extends Importer
{
    private const MAX_PRICE = '999999999999';

    /** @var array<string, string> sku => product name, deleted products included */
    private array $skus = [];

    /** @var array<string, string> barcode => product name */
    private array $barcodes = [];

    /** @var array<string, int|false> name => id, false when that name belongs to a deleted row */
    private array $categories = [];

    /** @var array<string, int|false> */
    private array $brands = [];

    private bool $taxOn = false;

    /** @var array<string, array{id: int, name: string}>|null */
    private ?array $vatNames = null;

    public function __construct(private ProductService $products, private CategoryService $categoryService, private BrandService $brandService, private SettingService $settings) {}

    public function permission(): string
    {
        return 'product.update';
    }

    public function columns(): array
    {
        return [
            'sku' => [true, 'P-001'], 'name_bn' => [false, 'সাবান'], 'name_en' => [true, 'Soap 100g'], 'category' => [true, 'Soap'], 'brand' => [false, 'BrandA'],
            'base_unit' => [true, 'Piece'], 'large_unit' => [false, 'Carton'], 'large_unit_qty' => [false, '48'], 'barcode' => [false, '8901234567890'],
            'mrp' => [true, '30'], 'wholesale_price' => [true, '24'], 'min_stock' => [false, '100'], 'vat_category' => [false, ''],
            'track_expiry' => [false, 'N'], 'show_on_website' => [false, 'Y'],
        ];
    }

    public function lists(): array
    {
        return [
            'category' => Category::orderBy('name_en')->pluck('name_en')->all(),
            'brand' => Brand::orderBy('name')->pluck('name')->all(),
            'vat_category' => array_values(array_map(fn (array $v) => $v['name'], $this->vatCategories())),
            'track_expiry' => ['Y', 'N'],
            'show_on_website' => ['Y', 'N'],
        ];
    }

    protected function load(User $by): void
    {
        $this->skus = $this->barcodes = $this->categories = $this->brands = [];
        foreach (Product::withTrashed()->toBase()->get(['sku', 'name_en']) as $p) {
            $this->skus[$this->key($p->sku)] = $p->name_en;
        }
        foreach (ProductUnit::query()->join('products', 'products.id', '=', 'product_units.product_id')->whereNotNull('barcode')->toBase()->get(['barcode', 'name_en']) as $u) {
            $this->barcodes[$this->key($u->barcode)] = $u->name_en;
        }
        foreach (Category::withTrashed()->get(['id', 'name_en', 'deleted_at']) as $c) {
            $this->categories[$this->key($c->name_en)] = $c->trashed() ? false : $c->id;
        }
        foreach (Brand::withTrashed()->get(['id', 'name', 'deleted_at']) as $b) {
            $this->brands[$this->key($b->name)] = $b->trashed() ? false : $b->id;
        }
        $this->taxOn = $this->settings->string('tax_mode') !== 'off';
    }

    protected function inspect(RowCheck $c): void
    {
        $sku = $c->text('sku', 50, true);
        if ($this->firstInFile($c, 'sku', $sku) && $sku !== null && isset($this->skus[$this->key($sku)])) {
            $c->fail('sku', 'taken', ['name' => $this->skus[$this->key($sku)]]);
        }
        $barcode = $c->text('barcode', 50);
        if ($barcode !== null && preg_match('/^\d(\.\d+)?E\+?\d+$/i', $barcode)) {
            $c->fail('barcode', 'scientific'); // Excel already threw the last digits away
        } elseif ($this->firstInFile($c, 'barcode', $barcode) && $barcode !== null && isset($this->barcodes[$this->key($barcode)])) {
            $c->fail('barcode', 'taken', ['name' => $this->barcodes[$this->key($barcode)]]);
        }
        $c->data = [
            'sku' => $sku, 'barcode' => $barcode, 'name_en' => $c->text('name_en', 150, true), 'name_bn' => $c->text('name_bn', 150),
            'category' => $this->named($c, 'category', $this->categories, true), 'brand' => $this->named($c, 'brand', $this->brands, false),
            'base_unit' => $c->text('base_unit', 30, true),
            'mrp' => $c->number('mrp', 12, 2, true, true), 'wholesale_price' => $c->number('wholesale_price', 12, 2, true, true),
            'min_stock' => $c->number('min_stock', 11, 3) ?? '0',
            'track_expiry' => $c->yesNo('track_expiry', false), 'show_on_website' => $c->yesNo('show_on_website', true),
            'vat_category_id' => $this->vat($c),
        ] + $this->largeUnit($c);
        $d = $c->data;
        if ($d['mrp'] !== null && $d['wholesale_price'] !== null) {
            bccomp($d['wholesale_price'], $d['mrp'], 2) > 0 && $c->warn('wholesale_price', 'above_mrp');
            foreach ($d['large_unit_qty'] !== null ? ['mrp', 'wholesale_price'] : [] as $price) {
                if (bccomp(bcmul($d[$price], $d['large_unit_qty'], 2), self::MAX_PRICE, 2) > 0) {
                    $c->fail('large_unit_qty', 'price_too_big');
                    break;
                }
            }
        }
    }

    public function apply(array $data, User $by, int $logId): void
    {
        $units = [['unit_name' => $data['base_unit'], 'qty_in_base' => '1', 'is_base' => true, 'mrp' => $data['mrp'], 'wholesale_price' => $data['wholesale_price'], 'barcode' => $data['barcode']]];
        if ($data['large_unit'] !== null) {
            $units[] = [
                'unit_name' => $data['large_unit'], 'qty_in_base' => $data['large_unit_qty'], 'is_base' => false, 'barcode' => null,
                'mrp' => AverageCost::round(bcmul($data['mrp'], $data['large_unit_qty'], 5), 2), 'wholesale_price' => AverageCost::round(bcmul($data['wholesale_price'], $data['large_unit_qty'], 5), 2),
            ];
        }
        $this->products->create([
            'sku' => $data['sku'], 'name_en' => $data['name_en'], 'name_bn' => $data['name_bn'],
            'category_id' => $this->categories[$this->key($data['category'])] ??= $this->categoryService->create(['name_en' => $data['category']], $by)->id,
            'brand_id' => $data['brand'] === null ? null : $this->brands[$this->key($data['brand'])] ??= $this->brandService->create(['name' => $data['brand']], $by)->id,
            'vat_category_id' => $data['vat_category_id'], 'min_stock' => $data['min_stock'],
            'track_expiry' => $data['track_expiry'], 'show_on_website' => $data['show_on_website'],
        ], $units, null, $by);
    }

    /** @param array<string, int|false> $known */
    private function named(RowCheck $c, string $column, array $known, bool $required): ?string
    {
        $v = $c->text($column, 100, $required);
        if ($v !== null && ($known[$this->key($v)] ?? null) === false) {
            $c->fail($column, 'deleted_name');
        }

        return $v;
    }

    /** @return array{large_unit: ?string, large_unit_qty: ?string} */
    private function largeUnit(RowCheck $c): array
    {
        $unit = $c->text('large_unit', 30);
        $qty = $c->number('large_unit_qty', 11, 3);
        if (($unit === null) !== (($c->raw['large_unit_qty'] ?? '') === '')) {
            $c->fail($unit === null ? 'large_unit' : 'large_unit_qty', 'large_unit_pair');
        } elseif ($qty !== null && bccomp($qty, '1', 3) <= 0) {
            $c->fail('large_unit_qty', 'more_than_one');
        } elseif ($unit !== null && $this->key($unit) === $this->key($c->raw['base_unit'] ?? '')) {
            $c->fail('large_unit', 'same_unit');
        }

        return ['large_unit' => $unit, 'large_unit_qty' => $unit === null ? null : $qty];
    }

    private function vat(RowCheck $c): ?int
    {
        $v = $c->text('vat_category', 100);
        if ($v === null) {
            return null;
        }
        if (! $this->taxOn) {
            $c->warn('vat_category', 'vat_ignored');

            return null;
        }
        $id = $this->vatCategories()[$this->key($v)]['id'] ?? null;
        $id === null && $c->fail('vat_category', 'vat_unknown'); // never created here: a category needs a rate

        return $id;
    }

    /** @return array<string, array{id: int, name: string}> active categories by lower-case name */
    private function vatCategories(): array
    {
        return $this->vatNames ??= VatCategory::where('is_active', true)->get(['id', 'name'])->mapWithKeys(fn ($c) => [mb_strtolower($c->name) => ['id' => $c->id, 'name' => $c->name]])->all();
    }
}
