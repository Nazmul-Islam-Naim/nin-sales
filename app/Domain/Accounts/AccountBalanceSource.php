<?php

namespace App\Domain\Accounts;

use Carbon\Carbon;

interface AccountBalanceSource
{
    /**
     * Void rows excluded; one grouped query per source. Missing id = zero.
     *
     * @param  int[]  $ids
     * @param  ?Carbon  $until  up to and including this day
     * @return array<int, array{in:string, out:string}>
     */
    public function totals(array $ids, ?Carbon $until = null): array;

    public function hasActivity(int $accountId): bool;

    /**
     * @param  int[]  $ids
     * @return iterable<CashEntry>
     */
    public function entries(array $ids, Carbon $from, Carbon $to): iterable;
}
