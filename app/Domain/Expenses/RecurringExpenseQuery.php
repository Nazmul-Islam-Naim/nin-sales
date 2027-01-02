<?php

namespace App\Domain\Expenses;

use App\Models\RecurringExpense;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** What must be paid now. The recurring page and the dashboard use it. Only the current month counts, older months never stack. */
class RecurringExpenseQuery
{
    /** @return Collection<int, object{item: RecurringExpense, daysOverdue: int}> longest overdue first */
    public function due(Carbon $today): Collection
    {
        return RecurringExpense::with(['category', 'account'])->where('is_active', true)
            ->where('day_of_month', '<=', $today->day)
            ->where(fn ($q) => $q->whereNull('last_paid_month')->orWhere('last_paid_month', '!=', $today->format('Y-m')))
            ->orderBy('day_of_month')->orderBy('id')->get()
            ->map(fn (RecurringExpense $r) => (object) ['item' => $r, 'daysOverdue' => $today->day - $r->day_of_month])
            ->toBase();
    }
}
