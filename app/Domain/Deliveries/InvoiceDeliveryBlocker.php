<?php

namespace App\Domain\Deliveries;

use App\Domain\Invoices\InvoiceDeliveryCheck;
use App\Models\Delivery;
use App\Models\Invoice;

class InvoiceDeliveryBlocker implements InvoiceDeliveryCheck
{
    public function blocker(Invoice $i): ?string
    {
        return match (Delivery::where('invoice_id', $i->id)->lockForUpdate()->value('status')) {
            null, 'cancelled' => null,
            'delivered' => 'delivered',
            default => 'cancel_first',
        };
    }
}
