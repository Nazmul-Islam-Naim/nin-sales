<?php

namespace App\Domain\Payments;

use RuntimeException;

/** Message is a lang key (payments.errors.*); params fill its placeholders. */
class PaymentRuleException extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
