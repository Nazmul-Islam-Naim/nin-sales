<?php

namespace App\Domain\Reconciliation;

// spec: 034-bank-reconciliation
/** Message is a lang key; params fill its placeholders. */
class ReconciliationException extends \RuntimeException
{
    /** @param array<string, string> $params */
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
