<?php

namespace App\Domain\Invoices;

use RuntimeException;

/** create() refuses an over-limit invoice until the caller repeats it with confirmedOverLimit. Message is a lang key. */
class NeedsConfirmation extends RuntimeException
{
    public function __construct(public readonly InvoicePreview $preview)
    {
        parent::__construct('invoices.warnings.over_limit');
    }
}
