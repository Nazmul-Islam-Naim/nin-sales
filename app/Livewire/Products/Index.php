<?php

namespace App\Livewire\Products;

// contract: 006-product-master v1; stock column: contract: 011-stock v1

use App\Domain\Products\ProductService;
use App\Domain\Stock\StockQuery;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $categoryId = '';

    #[Url(except: '')]
    public string $brandId = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: false)]
    public bool $expiryOnly = false;

    public function mount(): void
    {
        $this->authorize('product.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'categoryId', 'brandId', 'status', 'expiryOnly'], true)) {
            $this->resetPage();
        }
    }

    private function query(): Builder
    {
        $term = trim($this->search);
        $q = Product::query()
            // avg_cost is deliberately never selected here; cost goes through ProductService::costFor only.
            ->select(['id', 'sku', 'name_en', 'name_bn', 'category_id', 'brand_id', 'min_stock', 'track_expiry', 'is_active', 'image_path'])
            ->with(['category:id,name_bn,name_en', 'brand:id,name', 'units' => fn ($u) => $u->orderByDesc('is_base')->orderBy('qty_in_base')])
            ->orderBy('name_en');

        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn (Builder $w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('sku', 'like', $like)
                ->orWhereHas('units', fn ($u) => $u->where('barcode', 'like', $like)));
        }
        if ($this->categoryId !== '') {
            $q->where('category_id', (int) $this->categoryId);
        }
        if ($this->brandId !== '') {
            $q->where('brand_id', (int) $this->brandId);
        }
        if (in_array($this->status, ['active', 'inactive'], true)) {
            $q->where('is_active', $this->status === 'active');
        }
        if ($this->expiryOnly) {
            $q->where('track_expiry', true);
        }

        return $q;
    }

    public function render(ProductService $products, StockQuery $stock): View
    {
        $this->authorize('product.view');
        $user = auth()->user();
        $showCost = $user->can('product.view_cost');
        $list = $this->query()->paginate(20);
        $costs = [];
        if ($showCost) {
            foreach ($list as $p) {
                $costs[$p->id] = $products->costFor($p, $user);
            }
        }

        // One grouped query for the whole page, only for users who may see stock.
        $showStock = $user->can('stock.view');
        $totals = $showStock ? $stock->totals($list->pluck('id')->all()) : [];
        $stockStatus = [];
        foreach ($list as $p) {
            $totals[$p->id] ??= ['qty' => '0', 'lots' => 0, 'nearest_expiry' => null]; // no lot yet = zero stock
            $stockStatus[$p->id] = $showStock ? $stock->status($p, (string) $totals[$p->id]['qty']) : 'ok';
        }

        return view('livewire.products.index', [
            'showStock' => $showStock,
            'totals' => $totals,
            'stockStatus' => $stockStatus,
            'products' => $list,
            'costs' => $costs,
            'showCost' => $showCost,
            'canUpdate' => $user->can('product.update'),
            'categories' => Names::categoryOptions(Category::query()->orderBy('sort_order')->orderBy('name_en')->get(['id', 'parent_id', 'name_bn', 'name_en'])),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'filtered' => trim($this->search) !== '' || $this->categoryId !== '' || $this->brandId !== '' || $this->status !== '' || $this->expiryOnly,
        ])->extends('layouts.app')->layoutData(['title' => __('products.title')]);
    }
}
