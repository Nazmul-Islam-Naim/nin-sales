<?php

namespace App\Domain\CreditNotes;

use App\Domain\Invoices\InvoiceReturnCheck;
use App\Models\CreditNote;
use App\Models\Invoice;

class ActiveCreditNoteCheck implements InvoiceReturnCheck
{
    public function hasActiveCreditNote(Invoice $i): bool
    {
        return CreditNote::where('invoice_id', $i->id)->where('status', 'active')->exists();
    }
}
