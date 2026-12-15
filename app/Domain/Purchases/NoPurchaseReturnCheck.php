<?php

namespace App\Domain\Purchases;

use App\Models\Purchase;

class NoPurchaseReturnCheck implements PurchaseReturnCheck
{
    public function hasActiveReturn(Purchase $p): bool
    {
        return false;
    }
}
