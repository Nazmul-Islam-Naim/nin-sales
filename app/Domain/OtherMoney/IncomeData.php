<?php

namespace App\Domain\OtherMoney;

/** Raw form values; OtherIncomeService validates them. $token makes a repeated submit return the first record. */
final readonly class IncomeData
{
    public function __construct(
        public string $title,
        public int $accountId,
        public string $amount,
        public string $date,
        public ?string $note = null,
        public ?string $token = null,
    ) {}
}
