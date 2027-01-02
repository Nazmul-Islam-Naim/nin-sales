<?php

namespace App\Domain\SupplierReturns;

use RuntimeException;

/** Message is a lang key (supplier_returns.errors.*); params fill its placeholders. */
class SupplierReturnRuleException extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
