<?php

namespace App\Support;

class Money
{
    public static function format(string|float $amount): string
    {
        return Numeric::format($amount, 'money');
    }
}
