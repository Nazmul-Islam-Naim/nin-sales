<?php

namespace App\Support;

use Carbon\Carbon;

class Numeric
{
    private const BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    /** style: number | money (৳, 2 decimals) | date (d M Y) | datetime. Digits follow the current locale. */
    public static function format(int|float|string $n, string $style = 'number'): string
    {
        $out = match ($style) {
            'money' => '৳ '.number_format((float) $n, 2, '.', ','),
            'date' => Carbon::parse($n)->locale(app()->getLocale())->translatedFormat('d M Y'),
            'datetime' => Carbon::parse($n)->locale(app()->getLocale())->translatedFormat('d M Y, H:i'),
            default => is_string($n) ? $n : (string) $n,
        };

        return app()->getLocale() === 'bn' ? strtr($out, array_combine(range('0', '9'), self::BN)) : $out;
    }
}
