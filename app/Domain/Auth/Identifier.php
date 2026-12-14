<?php

namespace App\Domain\Auth;

class Identifier
{
    private const BN = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** Bangladesh mobile as 01XXXXXXXXX (accepts +880, 880, Bangla digits, spaces, dashes), else null. */
    public static function phone(string $raw): ?string
    {
        $d = preg_replace('/[\s\-().]/', '', strtr(trim($raw), self::BN));

        return preg_match('/^(?:\+?880|0)(1\d{9})$/', $d, $m) ? '0'.$m[1] : null;
    }

    /** Canonical form used for lookup, logging and throttle key: phone if it is one, else lowercase email. */
    public static function normalise(string $raw): string
    {
        return self::phone($raw) ?? mb_strtolower(trim($raw));
    }
}
