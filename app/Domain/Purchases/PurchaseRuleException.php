<?php

namespace App\Domain\Purchases;

/** Message is a lang key; params fill its placeholders. */
class PurchaseRuleException extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
