<?php

namespace App\Domain\Retailers;

use Carbon\Carbon;

final class LedgerEntry
{
    public function __construct(
        public readonly Carbon $date,
        public readonly Carbon $createdAt,
        public readonly string $description,
        public readonly string $debit,
        public readonly string $credit,
        public readonly string $sourceType,
        public readonly int|string|null $sourceId,
        public readonly bool $isVoid = false,
    ) {}
}
