<?php

namespace App\Domain\Purchases;

/** Weighted average cost per base unit. All strings, scale 4, half-up. */
final class AverageCost
{
    /** oldStock <= 0 (zero or negative) => the new cost is used as is. */
    public static function next(string $oldStock, string $oldCost, string $baseQty, string $baseCost): string
    {
        if (bccomp($oldStock, '0', 3) <= 0 || bccomp($baseQty, '0', 3) <= 0) {
            return self::round($baseCost, 4);
        }
        $value = bcadd(bcmul($oldStock, $oldCost, 8), bcmul($baseQty, $baseCost, 8), 8);

        return self::round(bcdiv($value, bcadd($oldStock, $baseQty, 3), 8), 4);
    }

    /** Half-up for non-negative numbers (bc truncates). */
    public static function round(string $n, int $scale): string
    {
        return bcadd($n, '0.'.str_repeat('0', $scale).'5', $scale);
    }
}
