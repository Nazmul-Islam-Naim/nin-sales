<?php

namespace App\Livewire\Products;

// contract: 006-product-master v1

use App\Domain\Products\ProductRuleException;
use App\Domain\Products\ProductService;
use App\Domain\Vat\TaxSettings;
use App\Domain\Vat\VatCategoryService;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    private const MAX_UNITS = 3;

    /** snake_case service keys => component property (used to route service errors back to fields) */
    private const MAP = [
        'sku' => 'sku', 'name_en' => 'nameEn', 'name_bn' => 'nameBn', 'category_id' => 'categoryId', 'brand_id' => 'brandId', 'vat_category_id' => 'vatCategoryId',
        'min_stock' => 'minStock', 'track_expiry' => 'trackExpiry', 'show_on_website' => 'showOnWebsite', 'description' => 'description',
        'is_active' => 'isActive', 'image' => 'image',
    ];

    public ?int $productId = null;

    public string $sku = '';

    public string $nameEn = '';

    public string $nameBn = '';

    public string $categoryId = '';

    public string $brandId = '';

    /** Hidden and kept as loaded while the tax mode is off. */
    public string $vatCategoryId = '';

    public string $minStock = '0';

    public bool $trackExpiry = false;

    public bool $showOnWebsite = true;

    public bool $isActive = true;

    public string $description = '';

    public $image = null;

    public bool $removeImage = false;

    public string $imagePath = '';

    /** @var list<array{id:?int,unit_name:string,qty_in_base:string,is_base:bool,mrp:string,wholesale_price:string,barcode:string}> index 0 is the base unit */
    public array $units = [];

    public bool $confirming = false;

    public function mount(mixed $product = null): void
    {
        $this->authorize('product.update');
        $this->units = [$this->blankUnit(true)];
        if ($product !== null) {
            $this->load((int) (is_object($product) ? $product->getKey() : $product));
        }
    }

    private function blankUnit(bool $base = false): array
    {
        return ['id' => null, 'unit_name' => '', 'qty_in_base' => $base ? '1' : '', 'is_base' => $base, 'mrp' => '', 'wholesale_price' => '', 'barcode' => ''];
    }

    private function load(int $id): void
    {
        $p = app(ProductService::class)->find($id, auth()->user());
        $this->productId = (int) $p->id;
        $this->sku = (string) $p->sku;
        $this->nameEn = (string) $p->name_en;
        $this->nameBn = (string) $p->name_bn;
        $this->categoryId = (string) ($p->category_id ?? '');
        $this->brandId = (string) ($p->brand_id ?? '');
        $this->vatCategoryId = (string) $p->vat_category_id;
        $this->minStock = $this->trim((string) $p->min_stock);
        $this->trackExpiry = (bool) $p->track_expiry;
        $this->showOnWebsite = (bool) $p->show_on_website;
        $this->isActive = (bool) $p->is_active;
        $this->description = (string) $p->description;
        $this->imagePath = (string) $p->image_path;
        $this->image = null;
        $this->removeImage = false;
        $this->units = $p->units->sortBy([['is_base', 'desc'], ['qty_in_base', 'asc']])->values()->map(fn ($u) => [
            'id' => (int) $u->id, 'unit_name' => (string) $u->unit_name, 'qty_in_base' => $this->trim((string) $u->qty_in_base), 'is_base' => (bool) $u->is_base,
            'mrp' => (string) $u->mrp, 'wholesale_price' => (string) $u->wholesale_price, 'barcode' => (string) $u->barcode,
        ])->all();
    }

    private function trim(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }

    /** Accept Bangla digits and thousands separators in numeric inputs. */
    private function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    public function addUnit(): void
    {
        $this->authorize('product.update');
        if (count($this->units) < self::MAX_UNITS) {
            $this->units[] = $this->blankUnit();
        }
    }

    public function removeUnit(int $i): void
    {
        $this->authorize('product.update');
        if ($i >= 1 && isset($this->units[$i])) {
            array_splice($this->units, $i, 1);
            $this->resetErrorBag();
        }
    }

    public function updatedImage(): void
    {
        $this->authorize('product.update');
        $this->resetErrorBag('image');
        $this->removeImage = false;
        try {
            $this->validateOnly('image');
        } catch (ValidationException $e) {
            $this->image = null;
            throw $e;
        }
    }

    public function clearImage(): void
    {
        $this->authorize('product.update');
        $this->image = null;
        $this->removeImage = true;
        $this->resetErrorBag('image');
    }

    public function undoRemove(): void
    {
        $this->authorize('product.update');
        $this->removeImage = false;
    }

    public function closeDialog(): void
    {
        $this->confirming = false;
    }

    protected function rules(): array
    {
        return [
            'sku' => ['nullable', 'string', 'max:50'],
            'nameEn' => ['required', 'string', 'max:150'],
            'nameBn' => ['nullable', 'string', 'max:150'],
            'categoryId' => ['required', 'integer', 'exists:categories,id,deleted_at,NULL'],
            'brandId' => ['nullable', 'integer', 'exists:brands,id,deleted_at,NULL'],
            'vatCategoryId' => ['nullable', 'integer', 'exists:vat_categories,id'],
            'minStock' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'units' => ['required', 'array', 'min:1', 'max:'.self::MAX_UNITS],
            'units.*.unit_name' => ['required', 'string', 'max:30'],
            'units.*.qty_in_base' => ['required', 'numeric', 'min:0.001'],
            'units.*.mrp' => ['required', 'numeric', 'min:0.01'],
            'units.*.wholesale_price' => ['required', 'numeric', 'min:0.01'],
            'units.*.barcode' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function validationAttributes(): array
    {
        $a = [];
        foreach (['sku' => 'sku', 'nameEn' => 'name_en', 'nameBn' => 'name_bn', 'categoryId' => 'category_id', 'brandId' => 'brand_id', 'minStock' => 'min_stock', 'description' => 'description', 'image' => 'image'] as $prop => $key) {
            $a[$prop] = __('products.f_'.$key);
        }
        foreach (['unit_name', 'qty_in_base', 'mrp', 'wholesale_price', 'barcode'] as $k) {
            $a['units.*.'.$k] = __('products.f_'.$k);
        }

        return $a;
    }

    private function hasWholesaleAboveMrp(): bool
    {
        return collect($this->units)->contains(fn ($u) => is_numeric($this->num((string) $u['mrp'])) && is_numeric($this->num((string) $u['wholesale_price']))
            && (float) $this->num((string) $u['wholesale_price']) > (float) $this->num((string) $u['mrp']));
    }

    public function save(bool $confirmed = false): void
    {
        $this->authorize('product.update');
        $this->resetErrorBag();
        $this->confirming = false;

        $this->minStock = $this->num($this->minStock);
        foreach ($this->units as $i => $u) {
            $this->units[$i]['is_base'] = $i === 0;
            $this->units[$i]['unit_name'] = trim((string) $u['unit_name']);
            $this->units[$i]['barcode'] = trim((string) $u['barcode']);
            foreach (['qty_in_base', 'mrp', 'wholesale_price'] as $k) {
                $this->units[$i][$k] = $this->num((string) $u[$k]);
            }
        }
        $this->units[0]['qty_in_base'] = '1';
        try {
            $this->validate();
        } catch (ValidationException $e) {
            // Livewire only fills the bag when the exception escapes the action; we catch it, so do it here.
            $this->setErrorBag($e->validator->errors());
            $this->addError('form', __('products.save_failed'));

            return;
        }

        if (! $confirmed && $this->hasWholesaleAboveMrp()) {
            $this->confirming = true;

            return;
        }

        $data = [
            'name_en' => trim($this->nameEn),
            'name_bn' => trim($this->nameBn) ?: null,
            'category_id' => (int) $this->categoryId,
            'brand_id' => $this->brandId !== '' ? (int) $this->brandId : null,
            'vat_category_id' => $this->vatCategoryId !== '' ? (int) $this->vatCategoryId : null,
            'min_stock' => $this->minStock,
            'track_expiry' => $this->trackExpiry,
            'show_on_website' => $this->showOnWebsite,
            'description' => trim($this->description) ?: null,
            'is_active' => $this->isActive,
        ];
        if (trim($this->sku) !== '') {
            $data['sku'] = trim($this->sku);
        }
        $units = array_map(fn ($u) => [
            'id' => $u['id'], 'unit_name' => $u['unit_name'], 'qty_in_base' => $u['qty_in_base'], 'is_base' => $u['is_base'],
            'mrp' => $u['mrp'], 'wholesale_price' => $u['wholesale_price'], 'barcode' => $u['barcode'] !== '' ? $u['barcode'] : null,
        ], $this->units);

        $svc = app(ProductService::class);
        $user = auth()->user();
        try {
            if ($this->productId === null) {
                $p = $svc->create($data, $units, $this->image, $user);
                $created = true;
            } else {
                $p = $svc->update($svc->find($this->productId, $user), $data, $units, $this->image, $this->removeImage, $user);
                $created = false;
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError(self::MAP[$key] ?? (str_starts_with($key, 'units.') ? $key : 'form'), $msgs[0]);
            }

            return;
        } catch (ProductRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }

        $this->load((int) $p->id);
        if ($created) {
            $this->js("history.replaceState(null, '', '/products/{$this->productId}/edit')");
        }
        $this->dispatch('toast', type: 'ok', message: __($created ? 'products.created' : 'products.saved'));
    }

    public function render(): View
    {
        $this->authorize('product.update');

        return view('livewire.products.form', [
            'categories' => Names::categoryOptions(Category::query()->orderBy('sort_order')->orderBy('name_en')->get(['id', 'parent_id', 'name_bn', 'name_en'])),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'vatCategories' => app(TaxSettings::class)->isOn() ? app(VatCategoryService::class)->options($this->vatCategoryId !== '' ? (int) $this->vatCategoryId : null) : null,
            'imageUrl' => $this->imagePath !== '' ? asset('storage/'.ltrim($this->imagePath, '/')) : null,
            'preview' => $this->image && ! $this->getErrorBag()->has('image') ? $this->image->temporaryUrl() : null,
            'canAdd' => count($this->units) < self::MAX_UNITS,
        ])->extends('layouts.app')->layoutData(['title' => __($this->productId ? 'products.edit_title' : 'products.create_title')]);
    }
}
