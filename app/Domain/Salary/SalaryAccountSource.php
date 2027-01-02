<?php

namespace App\Domain\Salary;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\SalaryPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;

/** Active salary, advance and bonus are money out. A deduction has no account, so it never appears here. */
class SalaryAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = SalaryPayment::where('status', 'active')->where('type', '!=', 'deduction')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('paid_on', '<=', $until->toDateString()))
            ->groupBy('account_id')->selectRaw('account_id, sum(amount) as t')->toBase()->get();
        foreach ($rows as $r) {
            $out[$r->account_id]['out'] = bcadd((string) $r->t, '0', 2);
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return SalaryPayment::where('account_id', $accountId)->exists();
    }

    /** The name only for readers with salary.view; the others see just "Salary". */
    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = SalaryPayment::with('staff')->whereIn('account_id', $ids)
            ->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')->orderBy('id')->get();

        $named = Gate::allows('salary.view');

        foreach ($rows as $r) {
            yield new CashEntry($r->account_id, Carbon::parse($r->paid_on->toDateString()), $r->created_at->copy(), $named ? __('salary.type.'.$r->type).' '.$r->entry_no.', '.$r->staff->name : __('salary.cash_entry'), '0.00', bcadd((string) $r->amount, '0', 2), 'salary_payment', $r->id, $r->status === 'reversed', '/staff/'.$r->staff_id, 'salary.view');
        }
    }
}
