<?php

namespace App\Domain\OtherMoney;

/** Raw form values; OwnerMoneyService validates them. $type: capital (owner puts in) | withdrawal (owner takes out). */
final readonly class OwnerData
{
    public function __construct(
        public string $type,
        public int $accountId,
        public string $amount,
        public string $date,
        public ?string $note = null,
        public ?string $token = null,
    ) {}
}
