<?php

namespace App\Domain\Invoices;

use App\Models\Invoice;
use App\Models\User;

class NoPaymentRecorder implements PaymentRecorder
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function forInvoice(Invoice $i, string $amount, ?int $accountId, User $by): void {}

    public function reverseForInvoice(Invoice $i, string $reason, User $by): void {}
}
