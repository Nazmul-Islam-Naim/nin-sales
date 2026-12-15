<?php

namespace App\Domain\Purchases;

use Illuminate\Support\Facades\DB;

final class PurchaseNumbers
{
    /** Next PREFIX-000001; the counter row is locked inside the caller's transaction and never reused. */
    public static function next(string $counter, string $prefix): string
    {
        DB::table('counters')->insertOrIgnore(['name' => $counter, 'value' => 0]);
        $v = DB::table('counters')->where('name', $counter)->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('name', $counter)->update(['value' => $v]);

        return sprintf('%s-%06d', $prefix, $v);
    }
}
