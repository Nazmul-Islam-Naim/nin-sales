<?php

namespace App\Domain\Retailers;

use Carbon\Carbon;

/**
 * One origin of retailer debits/credits (opening due, invoices, payments, credit notes).
 * Optional: a source may also define `kind(): string` returning 'invoiced', 'paid' or 'credited'
 * so RetailerBalance can split its totals; the default is debit => invoiced, credit => paid.
 */
interface BalanceSource
{
    /** @param int[] $ids @return array<int, array{debit:string, credit:string}> missing id = zero. One grouped query. */
    public function totals(array $ids): array;

    public function hasActivity(int $retailerId): bool;

    /** @return iterable<LedgerEntry> */
    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable;
}
