<?php

namespace App\Domain\Expenses;

use RuntimeException;

/** Message is a lang key; params fill its placeholders. */
class ExpenseRuleException extends RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
