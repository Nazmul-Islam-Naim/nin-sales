<?php

namespace App\Domain\OtherMoney;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\OwnerTransaction;
use Carbon\Carbon;

/** Active capital is money in, active withdrawals are money out. */
class OwnerMoneyAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = OwnerTransaction::where('status', 'active')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('txn_date', '<=', $until->toDateString()))
            ->groupBy('account_id', 'type')->selectRaw('account_id, type, sum(amount) as t')->toBase()->get();
        foreach ($rows as $r) {
            $out[$r->account_id][$r->type === 'capital' ? 'in' : 'out'] = bcadd((string) $r->t, '0', 2);
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return OwnerTransaction::where('account_id', $accountId)->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = OwnerTransaction::whereIn('account_id', $ids)
            ->whereDate('txn_date', '>=', $from->toDateString())->whereDate('txn_date', '<=', $to->toDateString())
            ->orderBy('txn_date')->orderBy('id')->get();

        foreach ($rows as $r) {
            $amount = bcadd((string) $r->amount, '0', 2);

            yield new CashEntry($r->account_id, Carbon::parse($r->txn_date->toDateString()), $r->created_at->copy(), __('other_money.type.'.$r->type).' '.$r->txn_no, $r->type === 'capital' ? $amount : '0.00', $r->type === 'capital' ? '0.00' : $amount, 'owner_transaction', $r->id, $r->status === 'void', '/owner-money?dateFrom='.$r->txn_date->toDateString().'&dateTo='.$r->txn_date->toDateString(), 'owner.manage');
        }
    }
}
