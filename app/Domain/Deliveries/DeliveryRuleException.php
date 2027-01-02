<?php

namespace App\Domain\Deliveries;

use RuntimeException;

/** Message is a lang key (deliveries.errors.*); params fill its placeholders. */
class DeliveryRuleException extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
