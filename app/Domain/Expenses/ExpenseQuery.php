<?php

namespace App\Domain\Expenses;

use App\Models\Expense;
use Illuminate\Support\Collection;

/** Totals over active expenses, for the list, reports and the dashboard. */
class ExpenseQuery
{
    public function total(string $from, string $to, ?int $categoryId = null, ?int $accountId = null): string
    {
        return $this->filteredTotal(['from' => $from, 'to' => $to, 'category_id' => $categoryId, 'account_id' => $accountId]);
    }

    /** @return Collection<int, object{category_id:int, name_en:string, name_bn:?string, total:string}> */
    public function byCategory(string $from, string $to): Collection
    {
        return Expense::filtered(['from' => $from, 'to' => $to])->where('status', 'active')
            ->join('expense_categories as c', 'c.id', '=', 'expenses.expense_category_id')
            ->groupBy('c.id', 'c.name_en', 'c.name_bn')->orderBy('c.id')
            ->selectRaw('c.id as category_id, c.name_en, c.name_bn, sum(expenses.amount) as total')
            ->toBase()->get()
            ->map(fn (object $r) => (object) ['category_id' => (int) $r->category_id, 'name_en' => $r->name_en, 'name_bn' => $r->name_bn, 'total' => bcadd((string) $r->total, '0', 2)]);
    }

    /** @return Collection<int, object{month:string, category_id:int, name_en:string, name_bn:?string, total:string}> newest month first, biggest first within it */
    public function byMonth(string $from, string $to): Collection
    {
        return Expense::filtered(['from' => $from, 'to' => $to])->where('status', 'active')
            ->join('expense_categories as c', 'c.id', '=', 'expenses.expense_category_id')
            ->groupByRaw('substr(expenses.expense_date, 1, 7), c.id, c.name_en, c.name_bn')
            ->selectRaw('substr(expenses.expense_date, 1, 7) as month, c.id as category_id, c.name_en, c.name_bn, sum(expenses.amount) as total')
            ->orderByDesc('month')->orderByDesc('total')->orderBy('c.id')->toBase()->get()
            ->each(fn (object $r) => $r->total = bcadd((string) $r->total, '0', 2));
    }

    /** Same filters as ExpenseService::search(), active rows only. */
    public function filteredTotal(array $filters): string
    {
        return bcadd((string) Expense::filtered($filters)->where('status', 'active')->sum('amount'), '0', 2);
    }
}
