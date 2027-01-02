<?php

namespace App\Domain\Accounts;

use Carbon\Carbon;

/** One dated money movement on an account; spec 023 (Cash Book) reads these. in/out are positive strings, one is zero. url opens the source record, for users with permission. */
final readonly class CashEntry
{
    public function __construct(
        public int $accountId,
        public Carbon $date,
        public Carbon $createdAt,
        public string $description,
        public string $in,
        public string $out,
        public string $sourceType,
        public int|string|null $sourceId,
        public bool $isVoid = false,
        public ?string $url = null,
        public ?string $permission = null,
    ) {}
}
