<?php

namespace App\Domain\Retailers;

use App\Models\Retailer;
use Carbon\Carbon;

class OpeningDueSource implements BalanceSource
{
    public function totals(array $ids): array
    {
        $out = [];
        foreach (Retailer::withTrashed()->whereIn('id', $ids)->get(['id', 'opening_due']) as $r) {
            $out[$r->id] = $this->split((string) $r->opening_due);
        }

        return $out;
    }

    public function hasActivity(int $retailerId): bool
    {
        return false; // opening due alone never blocks a delete
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        $r = Retailer::withTrashed()->find($retailerId);
        if (! $r) {
            return;
        }
        $date = ($r->opening_date ?? $r->created_at)->copy()->startOfDay();
        if ($date->lt($from->copy()->startOfDay()) || $date->gt($to->copy()->endOfDay()) || bccomp((string) $r->opening_due, '0', 2) === 0) {
            return;
        }
        $t = $this->split((string) $r->opening_due);
        yield new LedgerEntry($date, $r->created_at->copy(), 'retailers.ledger.opening_due', $t['debit'], $t['credit'], 'opening_due', $r->id);
    }

    /** @return array{debit:string, credit:string} */
    private function split(string $v): array
    {
        return bccomp($v, '0', 2) >= 0
            ? ['debit' => bcadd($v, '0', 2), 'credit' => '0.00']
            : ['debit' => '0.00', 'credit' => bcadd(ltrim($v, '-'), '0', 2)];
    }
}
