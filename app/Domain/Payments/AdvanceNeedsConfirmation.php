<?php

namespace App\Domain\Payments;

use RuntimeException;

/** collect() refuses an amount above the retailer's due until the caller repeats it with confirmAdvance. */
class AdvanceNeedsConfirmation extends RuntimeException
{
    public function __construct(public readonly string $due, public readonly string $after, public readonly string $amount)
    {
        parent::__construct('payments.warnings.advance');
    }
}
