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
        // Plain rows, not models: collections are the bulk of a cash book and a month can hold thousands.
        $rows = Payment::join('retailers as r', 'r.id', '=', 'payments.retailer_id')->whereIn('payments.account_id', $ids)
            ->whereDate('payments.paid_on', '>=', $from->toDateString())->whereDate('payments.paid_on', '<=', $to->toDateString())
            ->orderBy('payments.paid_on')->orderBy('payments.id')
            ->toBase()->get(['payments.id', 'payments.account_id', 'payments.payment_no', 'payments.amount', 'payments.paid_on', 'payments.created_at', 'payments.status', 'r.shop_name']);
        $days = [];

        foreach ($rows as $p) {
            $day = $days[$p->paid_on] ??= Carbon::parse(substr((string) $p->paid_on, 0, 10));

            yield new CashEntry((int) $p->account_id, $day->copy(), Carbon::parse($p->created_at), __('accounts.entry_payment', ['no' => $p->payment_no, 'name' => $p->shop_name]), bcadd((string) $p->amount, '0', 2), '0.00', 'payment', (int) $p->id, $p->status === 'reversed', '/payments?q='.$p->payment_no, 'payment.view');
        }
    }
}
