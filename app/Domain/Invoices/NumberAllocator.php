<?php

namespace App\Domain\Invoices;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Gapless counters. The row is locked inside the caller's transaction, so a rolled-back document gives its number back. */
final class NumberAllocator
{
    public static function next(string $name, string $fiscalYear = ''): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('NumberAllocator must be called inside a DB transaction.');
        }
        $where = ['name' => $name, 'fiscal_year' => $fiscalYear];
        // Only when missing, and never with INSERT IGNORE: on a row that exists MySQL gives it a shared lock, and two sales holding it deadlock
        // on the exclusive one. An upsert takes the exclusive lock at once, so the very first number is safe too. It keeps last_value as it is.
        if (DB::table('number_counters')->where($where)->doesntExist()) {
            DB::table('number_counters')->upsert($where + ['last_value' => 0], ['name', 'fiscal_year'], ['name']);
        }
        $v = (int) DB::table('number_counters')->where($where)->lockForUpdate()->value('last_value') + 1;
        DB::table('number_counters')->where($where)->update(['last_value' => $v]);

        return $v;
    }
}
