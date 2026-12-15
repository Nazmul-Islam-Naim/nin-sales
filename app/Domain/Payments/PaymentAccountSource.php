<?php

namespace App\Domain\Payments;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\Payment;
use Carbon\Carbon;

/** Active retailer payments are money in to their account. Same table as PaymentSource, so due and balance cannot disagree. */
class PaymentAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = Payment::where('status', 'active')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('paid_on', '<=', $until->toDateString()))
            ->groupBy('account_id')->selectRaw('account_id, sum(amount) as t')->get();
        foreach ($rows as $r) {
            $out[$r->account_id] = ['in' => bcadd((string) $r->t, '0', 2), 'out' => '0.00'];
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return Payment::where('account_id', $accountId)->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = Payment::whereIn('account_id', $ids)
            ->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')->orderBy('id')->get();

        foreach ($rows as $p) {
            yield new CashEntry($p->account_id, Carbon::parse($p->paid_on->toDateString()), $p->created_at->copy(), 'Payment '.$p->payment_no, bcadd((string) $p->amount, '0', 2), '0.00', 'payment', $p->id, $p->status === 'reversed');
        }
    }
}
