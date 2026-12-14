<?php

namespace App\Domain\Products;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** For order and POS screens. Active products only, avg_cost never selected. */
class ProductLookup
{
    /**
     * Order: exact barcode (that unit), exact SKU, name prefix (bn/en), name contains.
     *
     * @return Collection<int, object{product:Product,unit:ProductUnit,mrp:string,wholesale_price:string,qty_in_base:string}>
     */
    public function search(string $term, int $limit = 20): Collection
    {
        $term = trim($term);
        $found = collect();
        if ($term === '' || $limit < 1) {
            return $found;
        }
        // ponytail: one indexed query per tier, stopping once the limit is met; contains is the only scan.
        foreach ($this->tiers($term) as $q) {
            foreach ($q->limit($limit - $found->count())->get() as $unit) {
                if (! $found->has($unit->product_id)) {
                    $found->put($unit->product_id, (object) [
                        'product' => $unit->product, 'unit' => $unit, 'mrp' => $unit->mrp,
                        'wholesale_price' => $unit->wholesale_price, 'qty_in_base' => $unit->qty_in_base,
                    ]);
                }
            }
            if ($found->count() >= $limit) {
                break;
            }
        }

        return $found->values();
    }

    /** @return list<Builder<ProductUnit>> */
    public function tiers(string $term): array
    {
        $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
        $name = fn (Builder $q, string $pattern) => $q->where(fn ($w) => $w
            ->whereRaw("products.name_en LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("products.name_bn LIKE ? ESCAPE '!'", [$pattern]));

        return [
            $this->base()->where('product_units.barcode', $term),
            $this->base()->where('product_units.is_base', true)->where('products.sku', $term),
            $name($this->base()->where('product_units.is_base', true), $like.'%')->orderBy('products.name_en'),
            $name($this->base()->where('product_units.is_base', true), '%'.$like.'%')->orderBy('products.name_en'),
        ];
    }

    private function base(): Builder
    {
        return ProductUnit::query()->join('products', 'products.id', '=', 'product_units.product_id')
            ->where('products.is_active', true)->whereNull('products.deleted_at')
            ->select('product_units.*')
            ->with(['product' => fn ($q) => $q->select(Product::PUBLIC_COLUMNS)]);
    }
}
