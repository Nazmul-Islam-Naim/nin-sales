<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;
use App\Models\User;

/** Spec 013 implements this; until then NoPaymentRecorder is bound and "paid now" is refused. */
interface PaymentRecorder
{
    public function isAvailable(): bool;

    /** Runs inside the invoice transaction. */
    public function forInvoice(Invoice $i, string $amount, ?int $accountId, User $by): void;

    public function reverseForInvoice(Invoice $i, string $reason, User $by): void;
}
