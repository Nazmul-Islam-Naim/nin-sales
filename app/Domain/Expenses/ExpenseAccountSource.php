<?php

namespace App\Domain\Expenses;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\Expense;
use Carbon\Carbon;

/** Active expenses are money out of their account. */
class ExpenseAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = Expense::where('status', 'active')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('expense_date', '<=', $until->toDateString()))
            ->groupBy('account_id')->selectRaw('account_id, sum(amount) as t')->get();
        foreach ($rows as $r) {
            $out[$r->account_id] = ['in' => '0.00', 'out' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return Expense::where('account_id', $accountId)->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = Expense::with('category')->whereIn('account_id', $ids)
            ->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())
            ->orderBy('expense_date')->orderBy('id')->get();

        foreach ($rows as $e) {
            $category = app()->getLocale() === 'bn' ? ($e->category->name_bn ?? $e->category->name_en) : $e->category->name_en;

            yield new CashEntry($e->account_id, Carbon::parse($e->expense_date->toDateString()), $e->created_at->copy(), $category.' '.$e->expense_no, '0.00', bcadd((string) $e->amount, '0', 2), 'expense', $e->id, $e->status === 'void', '/expenses/'.$e->expense_no, 'expense.view');
        }
    }
}
