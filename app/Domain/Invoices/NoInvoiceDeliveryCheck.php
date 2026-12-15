<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;

class NoInvoiceDeliveryCheck implements InvoiceDeliveryCheck
{
    public function blocker(Invoice $i): ?string
    {
        return null;
    }
}
