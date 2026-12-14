<?php

namespace App\Livewire\Products;

// contract: 006-product-master v1

use App\Domain\Products\BrandService;
use App\Domain\Products\CategoryService;
use App\Domain\Products\ProductRuleException;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Taxonomy extends Component
{
    /** categories | brands */
    public string $tab = 'categories';

    public string $search = '';

    public ?int $editingId = null;

    public string $nameEn = '';

    public string $nameBn = '';

    public string $parentId = '';

    public string $sortOrder = '0';

    public string $brandName = '';

    public ?int $deleteId = null;

    public string $deleteName = '';

    public string $dialogError = '';

    public function mount(string $tab = ''): void
    {
        $this->authorize('product.update');
        $this->tab = in_array($tab, ['categories', 'brands'], true) ? $tab : (request()->routeIs('products.brands') || request()->is('products/brands') ? 'brands' : 'categories');
    }

    public function updatedSearch(): void
    {
        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->nameEn = $this->nameBn = $this->brandName = '';
        $this->parentId = '';
        $this->sortOrder = '0';
        $this->resetErrorBag();
    }

    public function edit(int $id): void
    {
        $this->authorize('product.update');
        $this->cancelEdit();
        if ($this->tab === 'brands') {
            $this->brandName = (string) Brand::query()->findOrFail($id)->name;
        } else {
            $c = Category::query()->findOrFail($id);
            $this->nameEn = (string) $c->name_en;
            $this->nameBn = (string) $c->name_bn;
            $this->parentId = (string) ($c->parent_id ?? '');
            $this->sortOrder = (string) $c->sort_order;
        }
        $this->editingId = $id;
    }

    public function save(): void
    {
        $this->authorize('product.update');
        $this->resetErrorBag();
        $user = auth()->user();
        $isBrand = $this->tab === 'brands';
        $this->sortOrder = strtr(trim($this->sortOrder), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        $this->validate(
            $isBrand
                ? ['brandName' => ['required', 'string', 'max:100']]
                : ['nameEn' => ['required', 'string', 'max:100'], 'nameBn' => ['nullable', 'string', 'max:100'], 'parentId' => ['nullable', 'integer', 'exists:categories,id,deleted_at,NULL'], 'sortOrder' => ['required', 'integer', 'min:0']],
            [],
            ['brandName' => __('products.f_brand_name'), 'nameEn' => __('products.f_name_en'), 'nameBn' => __('products.f_name_bn'), 'parentId' => __('products.f_parent_id'), 'sortOrder' => __('products.f_sort_order')],
        );

        $created = $this->editingId === null;
        try {
            if ($isBrand) {
                $data = ['name' => trim($this->brandName)];
                $created ? app(BrandService::class)->create($data, $user)
                    : app(BrandService::class)->update(Brand::query()->findOrFail($this->editingId), $data, $user);
            } else {
                $data = [
                    'name_en' => trim($this->nameEn), 'name_bn' => trim($this->nameBn) ?: null,
                    'parent_id' => $this->parentId !== '' ? (int) $this->parentId : null, 'sort_order' => (int) $this->sortOrder,
                ];
                $created ? app(CategoryService::class)->create($data, $user)
                    : app(CategoryService::class)->update(Category::query()->findOrFail($this->editingId), $data, $user);
            }
        } catch (ValidationException $e) {
            $map = ['name' => 'brandName', 'name_en' => 'nameEn', 'name_bn' => 'nameBn', 'parent_id' => 'parentId', 'sort_order' => 'sortOrder'];
            foreach ($e->errors() as $key => $msgs) {
                $this->addError($map[$key] ?? 'form', $msgs[0]);
            }

            return;
        } catch (ProductRuleException $e) {
            $this->addError($isBrand ? 'brandName' : 'parentId', __($e->getMessage()));

            return;
        }

        $this->cancelEdit();
        $this->dispatch('toast', type: 'ok', message: __($isBrand ? ($created ? 'products.brand_created' : 'products.brand_saved') : ($created ? 'products.cat_created' : 'products.cat_saved')));
    }

    public function openDelete(int $id): void
    {
        $this->authorize('product.update');
        $this->dialogError = '';
        $this->deleteId = $id;
        $this->deleteName = $this->tab === 'brands'
            ? (string) Brand::query()->findOrFail($id)->name
            : Names::pick(...array_values(Category::query()->findOrFail($id)->only(['name_bn', 'name_en'])));
    }

    public function closeDialog(): void
    {
        $this->deleteId = null;
        $this->deleteName = '';
        $this->dialogError = '';
    }

    public function delete(): void
    {
        $this->authorize('product.update');
        abort_if($this->deleteId === null, 422);
        $user = auth()->user();
        try {
            if ($this->tab === 'brands') {
                app(BrandService::class)->delete(Brand::query()->findOrFail($this->deleteId), $user);
            } else {
                app(CategoryService::class)->delete(Category::query()->findOrFail($this->deleteId), $user);
            }
        } catch (ProductRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $wasEditing = $this->editingId === $this->deleteId;
        $this->closeDialog();
        if ($wasEditing) {
            $this->cancelEdit();
        }
        $this->dispatch('toast', type: 'ok', message: __($this->tab === 'brands' ? 'products.brand_deleted' : 'products.cat_deleted'));
    }

    public function render(): View
    {
        $this->authorize('product.update');
        $term = trim($this->search);
        $rows = [];
        $parents = [];
        if ($this->tab === 'brands') {
            $q = Brand::query()->orderBy('name');
            if ($term !== '') {
                $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
            }
            foreach ($q->get(['id', 'name']) as $b) {
                $rows[] = ['id' => (int) $b->id, 'depth' => 0, 'name' => $b->name, 'alt' => '', 'sort' => null];
            }
        } else {
            $all = Category::query()->orderBy('sort_order')->orderBy('name_en')->get(['id', 'parent_id', 'name_bn', 'name_en', 'sort_order']);
            $byId = $all->keyBy('id');
            $source = $term === '' ? collect(Names::categoryOptions($all))->map(fn ($o) => [$byId[$o['id']], $o['depth']])
                : $all->filter(fn ($c) => mb_stripos((string) $c->name_en, $term) !== false || mb_stripos((string) $c->name_bn, $term) !== false)->map(fn ($c) => [$c, 0]);
            foreach ($source as [$c, $depth]) {
                $rows[] = ['id' => (int) $c->id, 'depth' => $depth, 'name' => Names::pick($c->name_bn, $c->name_en), 'alt' => app()->getLocale() === 'bn' ? (string) $c->name_en : (string) $c->name_bn, 'sort' => (int) $c->sort_order];
            }
            $parents = array_values(array_filter(Names::categoryOptions($all), fn ($o) => $o['id'] !== $this->editingId));
        }

        return view('livewire.products.taxonomy', ['rows' => $rows, 'parents' => $parents, 'filtered' => $term !== ''])
            ->extends('layouts.app')->layoutData(['title' => __('products.tax_title')]);
    }
}
