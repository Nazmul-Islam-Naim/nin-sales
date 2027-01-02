<?php

namespace App\Domain\Credit;

use App\Domain\Invoices\InvoicePreview;
use RuntimeException;

// spec: 031-credit-approval
/** The sale is over the limit and this user needs an approval first. Message is a lang key. */
class CreditApprovalNeeded extends RuntimeException
{
    public function __construct(public readonly InvoicePreview $preview)
    {
        parent::__construct('credit.needed');
    }
}
