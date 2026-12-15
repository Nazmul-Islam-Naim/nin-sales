<?php

namespace App\Domain\Stock;

/** Message is a lang key (stock.errors.*); params fill its placeholders. */
class StockRuleException extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
