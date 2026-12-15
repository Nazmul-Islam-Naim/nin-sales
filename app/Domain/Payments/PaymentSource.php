<?php

namespace App\Domain\Payments;

use App\Domain\Retailers\BalanceSource;
use App\Domain\Retailers\LedgerEntry;
use App\Models\Payment;
use Carbon\Carbon;

/** Credit = active payments (lowers what the retailer owes). Reversed rows are excluded from totals. */
class PaymentSource implements BalanceSource
{
    public function kind(): string
    {
        return 'paid';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = Payment::where('status', 'active')->whereIn('retailer_id', $ids)->groupBy('retailer_id')->selectRaw('retailer_id, sum(amount) as t')->get();
        foreach ($rows as $r) {
            $out[$r->retailer_id] = ['debit' => '0.00', 'credit' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $retailerId): bool
    {
        return Payment::where('retailer_id', $retailerId)->exists();
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        $rows = Payment::where('retailer_id', $retailerId)
            ->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')->orderBy('id')->get();

        foreach ($rows as $p) {
            yield new LedgerEntry($p->paid_on->copy()->startOfDay(), $p->created_at->copy(), 'Payment '.$p->payment_no, '0.00', bcadd((string) $p->amount, '0', 2), 'payment', $p->id, $p->status === 'reversed');
        }
    }
}
