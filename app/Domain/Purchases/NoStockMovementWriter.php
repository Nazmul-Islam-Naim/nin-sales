<?php

namespace App\Domain\Purchases;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Model;

/** Default until the stock module exists: moves nothing and is never short. */
class NoStockMovementWriter implements StockMovementWriter
{
    public function increase(ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void {}

    public function decrease(ProductUnit $unit, string $baseQty, Model $source): void {}

    public function currentStock(Product $product): string
    {
        return '999999999';
    }
}
