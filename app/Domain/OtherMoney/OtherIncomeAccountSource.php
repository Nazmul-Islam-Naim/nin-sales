<?php

namespace App\Domain\OtherMoney;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\OtherIncome;
use Carbon\Carbon;

/** Active other incomes are money into their account. */
class OtherIncomeAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = OtherIncome::where('status', 'active')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('income_date', '<=', $until->toDateString()))
            ->groupBy('account_id')->selectRaw('account_id, sum(amount) as t')->toBase()->get();
        foreach ($rows as $r) {
            $out[$r->account_id]['in'] = bcadd((string) $r->t, '0', 2);
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return OtherIncome::where('account_id', $accountId)->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = OtherIncome::whereIn('account_id', $ids)
            ->whereDate('income_date', '>=', $from->toDateString())->whereDate('income_date', '<=', $to->toDateString())
            ->orderBy('income_date')->orderBy('id')->get();

        foreach ($rows as $r) {
            $amount = bcadd((string) $r->amount, '0', 2);

            yield new CashEntry($r->account_id, Carbon::parse($r->income_date->toDateString()), $r->created_at->copy(), $r->title.' '.$r->income_no, $amount, '0.00', 'other_income', $r->id, $r->status === 'void', '/other-income?dateFrom='.$r->income_date->toDateString().'&dateTo='.$r->income_date->toDateString(), 'income.manage');
        }
    }
}
