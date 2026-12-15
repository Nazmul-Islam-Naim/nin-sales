<?php

namespace App\Domain\Suppliers;

use App\Domain\Retailers\LedgerEntry;
use Carbon\Carbon;

/**
 * One origin of supplier debits/credits (opening due, purchases, payments, returns).
 * debit raises what we owe the supplier, credit lowers it.
 * Optional: a source may define `kind(): string` returning 'purchased', 'paid' or 'returned';
 * the default is debit => purchased, credit => paid.
 */
interface SupplierBalanceSource
{
    /** @param int[] $ids @return array<int, array{debit:string, credit:string}> missing id = zero. One grouped query. */
    public function totals(array $ids): array;

    public function hasActivity(int $supplierId): bool;

    /** @return iterable<LedgerEntry> */
    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable;
}
