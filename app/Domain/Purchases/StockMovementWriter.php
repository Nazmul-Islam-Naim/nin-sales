<?php

namespace App\Domain\Purchases;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Model;

/** Seam to the stock module (spec 011/012). Rebind in AppServiceProvider when the real writer exists. Called inside the caller's transaction. */
interface StockMovementWriter
{
    /** @param Model $source the PurchaseItem */
    public function increase(ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void;

    public function decrease(ProductUnit $unit, string $baseQty, Model $source): void;

    /** Current stock in base units, as a numeric string. */
    public function currentStock(Product $product): string;
}
