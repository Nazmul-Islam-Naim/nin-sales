<?php

namespace App\Domain\Shop;

use App\Domain\Products\CategoryService;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// spec: 029-public-catalog-website
/** What a visitor may see. Columns are named one by one, so wholesale price, cost and stock settings are never loaded. */
class CatalogQuery
{
    public const PER_PAGE = 24;

    private const PRODUCT = ['products.id', 'products.name_bn', 'products.name_en', 'products.category_id', 'products.image_path'];

    private const UNIT = ['id', 'product_id', 'unit_name', 'qty_in_base', 'is_base', 'mrp'];

    public function __construct(private CategoryService $categories) {}

    public function products(string $search = '', ?int $categoryId = null): LengthAwarePaginator
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $this->visible()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereLike('name_bn', $like)->orWhereLike('name_en', $like)))
            ->when($categoryId, fn (Builder $q) => $q->whereIn('category_id', $this->withChildren($categoryId)))
            ->select(self::PRODUCT)
            ->with(['units' => fn ($q) => $q->select(self::UNIT)])
            ->orderBy('name_en')->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    public function find(int $id): Product
    {
        return $this->visible()->select([...self::PRODUCT, 'products.description'])
            ->with(['units' => fn ($q) => $q->select(self::UNIT), 'category:id,name_bn,name_en'])
            ->findOrFail($id);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, ProductUnit> keyed by unit id, each with its product; hidden products are left out
     */
    public function units(array $ids): Collection
    {
        return ProductUnit::select(self::UNIT)->whereKey($ids)
            ->whereIn('product_id', $this->visible()->select('products.id'))
            ->with(['product' => fn ($q) => $q->select(self::PRODUCT)])
            ->get()->keyBy('id');
    }

    /** @return list<array{id:int,name_en:string,name_bn:?string,depth:int}> categories that lead to at least one visible product */
    public function categories(): array
    {
        $tree = $this->categories->tree();
        $used = $this->visible()->distinct()->pluck('category_id')->flip();
        $parents = array_column($tree, 'parent_id', 'id');
        $keep = [];
        foreach ($used->keys() as $id) {
            while ($id && ! isset($keep[$id]) && array_key_exists($id, $parents)) {
                $keep[$id] = true;
                $id = $parents[$id];
            }
        }

        return array_values(array_filter($tree, fn (array $c) => isset($keep[$c['id']])));
    }

    public function count(): int
    {
        return $this->visible()->count();
    }

    private function visible(): Builder
    {
        return Product::query()->where('is_active', true)->where('show_on_website', true);
    }

    /** @return list<int> */
    private function withChildren(int $id): array
    {
        $ids = [$id];
        foreach ($this->categories->tree() as $c) { // depth-first: a parent always comes before its children
            if (in_array($c['parent_id'], $ids, true)) {
                $ids[] = $c['id'];
            }
        }

        return $ids;
    }
}
