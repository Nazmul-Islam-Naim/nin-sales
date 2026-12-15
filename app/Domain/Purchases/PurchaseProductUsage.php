<?php

namespace App\Domain\Purchases;

use App\Domain\Products\ProductUsage;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseItem;
use App\Models\StockMovement;

/** Replaces NoProductUsage: a product or unit with any purchase item is in use (spec 006 locks its units and delete). */
class PurchaseProductUsage implements ProductUsage
{
    public function hasTransactions(Product $p): bool
    {
        return PurchaseItem::whereIn('product_unit_id', ProductUnit::where('product_id', $p->id)->select('id'))->exists()
            || InvoiceItem::whereIn('product_unit_id', ProductUnit::where('product_id', $p->id)->select('id'))->exists()
            || StockMovement::where('product_id', $p->id)->exists(); // spec 011: any stock history locks units and delete
    }

    public function unitUsed(ProductUnit $u): bool
    {
        return PurchaseItem::where('product_unit_id', $u->id)->exists() || InvoiceItem::where('product_unit_id', $u->id)->exists();
    }
}
