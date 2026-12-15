<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;

class NoInvoiceReturnCheck implements InvoiceReturnCheck
{
    public function hasActiveCreditNote(Invoice $i): bool
    {
        return false;
    }
}
