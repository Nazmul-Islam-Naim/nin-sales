<?php

namespace App\Domain\Purchases;

use App\Models\Purchase;

/** Spec 018 rebinds this to refuse a void while an active supplier return (debit note) exists. */
interface PurchaseReturnCheck
{
    public function hasActiveReturn(Purchase $p): bool;
}
