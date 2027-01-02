<?php

namespace App\Domain\SupplierReturns;

use App\Domain\Retailers\LedgerEntry;
use App\Domain\Suppliers\SupplierBalanceSource;
use App\Models\SupplierReturn;
use Carbon\Carbon;

/** Credit = active debit note totals (lowers what we owe the supplier). Voided notes are excluded from totals. */
class SupplierReturnSource implements SupplierBalanceSource
{
    public function kind(): string
    {
        return 'returned';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = SupplierReturn::where('status', 'active')->whereIn('supplier_id', $ids)->groupBy('supplier_id')->selectRaw('supplier_id, sum(total) as t')->get();
        foreach ($rows as $r) {
            $out[$r->supplier_id] = ['debit' => '0.00', 'credit' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $supplierId): bool
    {
        return SupplierReturn::where('supplier_id', $supplierId)->exists();
    }

    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable
    {
        $rows = SupplierReturn::where('supplier_id', $supplierId)
            ->whereDate('return_date', '>=', $from->toDateString())->whereDate('return_date', '<=', $to->toDateString())
            ->orderBy('return_date')->orderBy('id')->get();

        foreach ($rows as $n) {
            yield new LedgerEntry($n->return_date->copy()->startOfDay(), $n->created_at->copy(), 'Debit note '.$n->return_no, '0.00', bcadd((string) $n->total, '0', 2), 'supplier_return', $n->id, $n->status === 'void');
        }
    }
}
