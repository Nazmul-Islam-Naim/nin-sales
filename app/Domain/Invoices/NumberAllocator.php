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
        // Only when missing: on an existing row MySQL's INSERT IGNORE takes a shared lock, and two sales holding it deadlock on the exclusive one.
        if (DB::table('number_counters')->where($where)->doesntExist()) {
            DB::table('number_counters')->insertOrIgnore($where + ['last_value' => 0]);
        }
        $v = (int) DB::table('number_counters')->where($where)->lockForUpdate()->value('last_value') + 1;
        DB::table('number_counters')->where($where)->update(['last_value' => $v]);

        return $v;
    }
}
