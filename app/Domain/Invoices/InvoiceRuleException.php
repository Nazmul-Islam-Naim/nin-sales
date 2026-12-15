<?php

namespace App\Domain\Invoices;

use RuntimeException;

/** Message is a lang key; params fill its placeholders. */
class InvoiceRuleException extends RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
