<?php

namespace App\Domain\Stock;

use App\Models\Product;
use RuntimeException;

/** Message is the lang key stock.errors.insufficient; use __($e->getMessage(), $e->params). */
class InsufficientStock extends RuntimeException
{
    public readonly array $params;

    public function __construct(public readonly Product $product, public readonly string $short)
    {
        $this->params = ['product' => $product->name_bn ?: $product->name_en, 'short' => rtrim(rtrim($short, '0'), '.')];
        parent::__construct('stock.errors.insufficient');
    }
}
