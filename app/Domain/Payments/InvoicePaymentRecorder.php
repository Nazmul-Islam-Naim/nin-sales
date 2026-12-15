<?php

namespace App\Domain\Payments;

use App\Domain\Invoices\PaymentRecorder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;

/** Real PaymentRecorder (spec 013). Runs inside the invoice transaction; the invoice flow already authorized and confirmed. */
class InvoicePaymentRecorder implements PaymentRecorder
{
    public function __construct(private PaymentService $payments) {}

    public function isAvailable(): bool
    {
        return true;
    }

    public function forInvoice(Invoice $i, string $amount, ?int $accountId, User $by): void
    {
        $this->payments->collect(new PaymentData(
            retailerId: $i->retailer_id, amount: $amount, accountId: $accountId, paidOn: $i->invoice_date->toDateString(),
            note: 'Invoice '.$i->invoice_no, idempotencyToken: 'invoice-'.$i->id, confirmAdvance: true,
        ), $by, $i);
    }

    public function reverseForInvoice(Invoice $i, string $reason, User $by): void
    {
        $p = Payment::where('invoice_id', $i->id)->where('status', 'active')->orderBy('id')->first();
        if ($p) {
            $this->payments->reverseNow($p, $reason, $by);
        }
    }
}
