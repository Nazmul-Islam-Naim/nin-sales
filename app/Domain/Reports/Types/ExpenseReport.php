<?php

namespace App\Domain\Reports\Types;

use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use Carbon\Carbon;

/** J14. Expenses by category, and by month. */
class ExpenseReport extends Report
{
    public function __construct(private ExpenseQuery $expenses) {}

    public function key(): string
    {
        return 'expense';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.expense'];
    }

    public function run(ReportFilter $f): ReportResult
    {
        [$from, $to] = [$f->period->from, $f->period->to];
        $link = fn (int $id, string $a, string $b) => $f->url('expense.view', "/expenses?category=$id&dateFrom=$a&dateTo=$b&status=active");
        $totals = ['amount' => $this->expenses->total($from, $to)];
        $categories = $this->expenses->byCategory($from, $to)->map(fn (object $c) => ['category' => ['v' => self::name($c), 'url' => $link($c->category_id, $from, $to)], 'amount' => $c->total])->all();
        usort($categories, fn (array $a, array $b) => bccomp($b['amount'], $a['amount'], 2));
        $months = $this->expenses->byMonth($from, $to)->map(fn (object $c) => [
            'month' => $c->month, 'category' => ['v' => self::name($c), 'url' => $link($c->category_id, max($from, $c->month.'-01'), min($to, Carbon::parse($c->month.'-01')->endOfMonth()->toDateString()))], 'amount' => $c->total,
        ])->all();

        return new ReportResult([
            new ReportTable('categories', [new Column('category'), new Column('amount', 'money')], $categories, $totals, __('reports.tables.by_category')),
            new ReportTable('months', [new Column('month', 'month'), new Column('category'), new Column('amount', 'money')], $months, $totals, __('reports.tables.by_month')),
        ]);
    }
}
