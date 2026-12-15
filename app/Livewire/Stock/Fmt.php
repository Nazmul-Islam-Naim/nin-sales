<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Support\Numeric;
use Carbon\Carbon;

/** Display helpers: quantities up to three decimals only when needed, signed quantities, dates. */
final class Fmt
{
    public static function qty(string|int|float|null $v): string
    {
        $s = number_format((float) $v, 3, '.', ',');

        return Numeric::format(str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s);
    }

    /** Signed text: "+5", "−5", "0". */
    public static function signed(string|int|float|null $v): string
    {
        $f = (float) $v;

        return ($f > 0 ? '+' : ($f < 0 ? '−' : '')).self::qty(abs($f));
    }

    public static function date(mixed $v): string
    {
        return $v ? Numeric::format(Carbon::parse($v)->toDateString(), 'date') : '—';
    }
}
