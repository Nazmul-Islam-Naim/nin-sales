<?php

namespace App\Domain\CashBook;

use App\Domain\Accounts\CashEntry;
use App\Models\Account;
use App\Models\CashCount;
use Carbon\Carbon;

final readonly class CashBookResult
{
    /** @param list<array{entry: CashEntry, running: ?string}> $rows running is null for a void row */
    public function __construct(
        public Account $account,
        public Carbon $from,
        public Carbon $to,
        public string $opening,
        public string $totalIn,
        public string $totalOut,
        public string $closing,
        public array $rows,
        public ?CashCount $count,
    ) {}
}
