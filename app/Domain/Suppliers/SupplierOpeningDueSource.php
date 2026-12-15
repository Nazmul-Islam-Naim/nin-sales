<?php

namespace App\Domain\Suppliers;

use App\Domain\Retailers\LedgerEntry;
use App\Models\Supplier;
use Carbon\Carbon;

class SupplierOpeningDueSource implements SupplierBalanceSource
{
    public function totals(array $ids): array
    {
        $out = [];
        foreach (Supplier::withTrashed()->whereIn('id', $ids)->get(['id', 'opening_due']) as $s) {
            $out[$s->id] = $this->split((string) $s->opening_due);
        }

        return $out;
    }

    public function hasActivity(int $supplierId): bool
    {
        return false; // opening due alone never blocks a delete
    }

    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable
    {
        $s = Supplier::withTrashed()->find($supplierId);
        if (! $s) {
            return;
        }
        $date = ($s->opening_date ?? $s->created_at)->copy()->startOfDay();
        if ($date->lt($from->copy()->startOfDay()) || $date->gt($to->copy()->endOfDay()) || bccomp((string) $s->opening_due, '0', 2) === 0) {
            return;
        }
        $t = $this->split((string) $s->opening_due);
        yield new LedgerEntry($date, $s->created_at->copy(), 'suppliers.ledger.opening_due', $t['debit'], $t['credit'], 'opening_due', $s->id);
    }

    /** @return array{debit:string, credit:string} */
    private function split(string $v): array
    {
        return bccomp($v, '0', 2) >= 0
            ? ['debit' => bcadd($v, '0', 2), 'credit' => '0.00']
            : ['debit' => '0.00', 'credit' => bcadd(ltrim($v, '-'), '0', 2)];
    }
}
