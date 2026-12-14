<?php

namespace App\Domain\Products;

use App\Models\Product;
use App\Models\ProductUnit;

/** Asks whether later modules (invoices, purchases, stock) use a product or unit. Rebind when those tables exist. */
interface ProductUsage
{
    public function hasTransactions(Product $p): bool;

    public function unitUsed(ProductUnit $u): bool;
}
