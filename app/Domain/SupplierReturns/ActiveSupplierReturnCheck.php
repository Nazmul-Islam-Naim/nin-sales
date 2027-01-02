<?php

namespace App\Domain\SupplierReturns;

use App\Domain\Purchases\PurchaseReturnCheck;
use App\Models\Purchase;
use App\Models\SupplierReturn;

class ActiveSupplierReturnCheck implements PurchaseReturnCheck
{
    public function hasActiveReturn(Purchase $p): bool
    {
        return SupplierReturn::where('purchase_id', $p->id)->where('status', 'active')->exists();
    }
}
