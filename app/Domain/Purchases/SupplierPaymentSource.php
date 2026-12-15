<?php

namespace App\Domain\Purchases;

use App\Domain\Retailers\LedgerEntry;
use App\Domain\Suppliers\SupplierBalanceSource;
use App\Models\SupplierPayment;
use Carbon\Carbon;

/** Credit = active payments (lowers what we owe). Reversed rows are excluded from totals. */
class SupplierPaymentSource implements SupplierBalanceSource
{
    public function kind(): string
    {
        return 'paid';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = SupplierPayment::where('status', 'active')->whereIn('supplier_id', $ids)->groupBy('supplier_id')->selectRaw('supplier_id, sum(amount) as t')->get();
        foreach ($rows as $r) {
            $out[$r->supplier_id] = ['debit' => '0.00', 'credit' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $supplierId): bool
    {
        return SupplierPayment::where('supplier_id', $supplierId)->exists();
    }

    public function entries(int $supplierId, Carbon $from, Carbon $to): iterable
    {
        $rows = SupplierPayment::where('supplier_id', $supplierId)
            ->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')->orderBy('id')->get();

        foreach ($rows as $p) {
            yield new LedgerEntry($p->paid_on->copy()->startOfDay(), $p->created_at->copy(), 'Payment '.$p->payment_no, '0.00', bcadd((string) $p->amount, '0', 2), 'supplier_payment', $p->id, $p->status === 'reversed');
        }
    }
}
