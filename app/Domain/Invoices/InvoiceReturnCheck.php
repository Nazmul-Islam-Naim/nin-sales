<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;

/** Spec 014/017 rebinds this to refuse a void while an active credit note exists. */
interface InvoiceReturnCheck
{
    public function hasActiveCreditNote(Invoice $i): bool;
}
