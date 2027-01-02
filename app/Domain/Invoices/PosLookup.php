<?php

namespace App\Domain\Invoices;

use App\Domain\Products\ProductLookup;
use App\Domain\Stock\StockWriter;
use App\Domain\Vat\VatService;
use App\Models\Product;
use App\Models\ProductUnit;

/** POS product rows (contract 016-pos v1). Never carries any cost: products are read with PUBLIC_COLUMNS only. */
class PosLookup
{
    public function __construct(private ProductLookup $lookup, private StockWriter $stock, private VatService $vat) {}

    /** @return list<array<string, mixed>> at most 20, in ProductLookup order */
    public function search(string $term): array
    {
        $term = trim($term);

        return $this->withVat($this->lookup->search($term)->map(fn ($f) => $this->row($f->unit, $f->unit->barcode === $term))->all());
    }

    /**
     * Fresh rows for a saved cart, in the order asked; inactive or deleted products are left out.
     *
     * @param  array<int, mixed>  $unitIds
     * @return list<array<string, mixed>>
     */
    public function units(array $unitIds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($unitIds, 'is_numeric'))));
        $units = ProductUnit::whereIn('id', $ids)
            ->with(['product' => fn ($q) => $q->select(Product::PUBLIC_COLUMNS)])
            ->get()->keyBy('id');

        $rows = [];
        foreach ($ids as $id) {
            $unit = $units[$id] ?? null;
            if ($unit?->product?->is_active) { // a soft deleted product is not loaded at all
                $rows[] = $this->row($unit, false);
            }
        }

        return $this->withVat($rows);
    }

    /**
     * Registered mode only: adds the VAT rate in force today.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withVat(array $rows): array
    {
        $rates = $this->vat->salesRates(array_column($rows, 'vat_category_id'), now());

        return array_map(function (array $r) use ($rates) {
            $category = $r['vat_category_id'];
            unset($r['vat_category_id']);

            return $rates === null ? $r : $r + ['vat_rate' => $rates[$category] ?? '0.00'];
        }, $rows);
    }

    /** @return array<string, mixed> */
    private function row(ProductUnit $unit, bool $exact): array
    {
        $p = $unit->product;

        return [
            'unit_id' => (int) $unit->id,
            'product_id' => (int) $p->id,
            'name' => (string) (app()->getLocale() === 'bn' && filled($p->name_bn) ? $p->name_bn : ($p->name_en ?? $p->name_bn)),
            'sku' => (string) $p->sku,
            'unit_name' => (string) $unit->unit_name,
            'qty_in_base' => (string) $unit->qty_in_base,
            'price' => (string) $unit->wholesale_price,
            'available_base' => $this->stock->availableForSale($p),
            'barcode' => $unit->barcode,
            'exact' => $exact,
            'vat_category_id' => $p->vat_category_id,
        ];
    }
}
