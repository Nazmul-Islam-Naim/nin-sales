<?php

namespace App\Domain\Payments;

final readonly class PaymentData
{
    public function __construct(
        public int $retailerId,
        public string $amount,
        public ?int $accountId = null,
        public string $paidOn = '',
        public ?string $note = null,
        public ?string $idempotencyToken = null,
        public bool $confirmAdvance = false,
        public ?string $reference = null,
    ) {}
}
