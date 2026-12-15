<?php

namespace App\Domain\Purchases;

use App\Domain\Retailers\LedgerEntry;
use App\Domain\Suppliers\SupplierBalanceSource;
use App\Models\Purchase;
use Carbon\Carbon;

/** Debit = active purchase totals (what we owe the supplier). */
class PurchaseSource implements SupplierBalanceSource
{
    public function kind(): string
    {
        return 'purchased';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = Purchase::where('status', 'active')->whereIn('supplier_id', $ids)->groupBy('supplier_id')->selectRaw('supplier_id, sum(total) as t')->get();
        foreach ($rows as $r) {
            $out[$r->supplier_id] = ['debit' => bcadd((string) $r->t, '0', 2), 'credit' => '0.00'];
        }

        return $out;
    }

    public function hasActivity(int $supplierId): bool
    {
        return Purchase::where('supplier_id', $supplierId)->exists();
    }

    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable
    {
        $rows = Purchase::where('supplier_id', $supplierId)
            ->whereDate('purchase_date', '>=', $from->toDateString())->whereDate('purchase_date', '<=', $to->toDateString())
            ->orderBy('purchase_date')->orderBy('id')->get();

        foreach ($rows as $p) {
            yield new LedgerEntry($p->purchase_date->copy()->startOfDay(), $p->created_at->copy(), 'Purchase '.$p->purchase_no, bcadd((string) $p->total, '0', 2), '0.00', 'purchase', $p->id, $p->status === 'void');
        }
    }
}
