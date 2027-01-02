<?php

namespace App\Domain\Accounts;

use App\Models\AccountTransfer;
use Carbon\Carbon;

/** Active transfers: destination gets `in`, origin gets `out`. */
class TransferSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $rows = AccountTransfer::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereIn('from_account_id', $ids)->orWhereIn('to_account_id', $ids))
            ->when($until, fn ($q) => $q->whereDate('transfer_date', '<=', $until->toDateString()))
            ->groupBy('from_account_id', 'to_account_id')
            ->selectRaw('from_account_id, to_account_id, sum(amount) as total')
            ->get();

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['in' => '0.00', 'out' => '0.00'];
        }
        foreach ($rows as $r) {
            $t = bcadd((string) $r->total, '0', 2);
            if (isset($out[$r->to_account_id])) {
                $out[$r->to_account_id]['in'] = bcadd($out[$r->to_account_id]['in'], $t, 2);
            }
            if (isset($out[$r->from_account_id])) {
                $out[$r->from_account_id]['out'] = bcadd($out[$r->from_account_id]['out'], $t, 2);
            }
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return AccountTransfer::where(fn ($q) => $q->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId))->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $transfers = AccountTransfer::with(['from:id,name', 'to:id,name'])
            ->where(fn ($q) => $q->whereIn('from_account_id', $ids)->orWhereIn('to_account_id', $ids))
            ->whereDate('transfer_date', '>=', $from->toDateString())->whereDate('transfer_date', '<=', $to->toDateString())
            ->orderBy('transfer_date')->orderBy('id')->get();

        foreach ($transfers as $t) {
            $void = $t->status === 'void';
            $date = Carbon::parse($t->transfer_date->toDateString());
            $amount = bcadd((string) $t->amount, '0', 2);
            if (in_array($t->to_account_id, $ids, true)) {
                yield new CashEntry($t->to_account_id, $date, $t->created_at, __('accounts.transfer_entry_in', ['account' => $t->from->name, 'no' => $t->transfer_no]), $amount, '0.00', 'account_transfer', $t->id, $void, '/accounts/transfers?dateFrom='.$date->toDateString().'&dateTo='.$date->toDateString(), 'account.transfer');
            }
            if (in_array($t->from_account_id, $ids, true)) {
                yield new CashEntry($t->from_account_id, $date, $t->created_at, __('accounts.transfer_entry_out', ['account' => $t->to->name, 'no' => $t->transfer_no]), '0.00', $amount, 'account_transfer', $t->id, $void, '/accounts/transfers?dateFrom='.$date->toDateString().'&dateTo='.$date->toDateString(), 'account.transfer');
            }
        }
    }
}
