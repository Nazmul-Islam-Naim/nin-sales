<?php

namespace App\Domain\Products;

use App\Models\Product;
use App\Models\ProductUnit;

/** Default until transaction tables exist: nothing is ever in use. */
class NoProductUsage implements ProductUsage
{
    public function hasTransactions(Product $p): bool
    {
        return false;
    }

    public function unitUsed(ProductUnit $u): bool
    {
        return false;
    }
}
