<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;

/** Spec 019 rebinds this. */
interface InvoiceDeliveryCheck
{
    /** @return null|'cancel_first'|'delivered' */
    public function blocker(Invoice $i): ?string;
}
