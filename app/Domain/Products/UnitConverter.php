<?php

namespace App\Domain\Products;

use App\Models\ProductUnit;

/** The only place unit quantities are converted. */
class UnitConverter
{
    public function toBase(ProductUnit $u, string|float $qty): string
    {
        return bcmul((string) $qty, (string) $u->qty_in_base, 3);
    }

    public function fromBase(ProductUnit $u, string|float $baseQty): string
    {
        return bcdiv((string) $baseQty, (string) $u->qty_in_base, 3);
    }
}
