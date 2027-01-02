<?php

namespace App\Domain\Reports\Types;

use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Reports\ProfitService;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\SalesQuery;

/** J13. The full statement: invoices and returns behind net sales, and expenses by category. */
class ProfitLossReport extends Report
{
    public function __construct(private ProfitService $profit, private SalesQuery $sales, private ExpenseQuery $expenses) {}

    public function key(): string
    {
        return 'profit-loss';
    }

    public function group(): string
    {
        return 'profit';
    }

    public function permissions(): array
    {
        return ['report.profit'];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $s = $this->sales->summary($f->period);
        $expenses = [];
        foreach ($this->expenses->byCategory($f->period->from, $f->period->to) as $c) {
            $expenses[self::name($c)] = $c->total;
        }

        return ProfitLines::result(
            $this->profit->statement($f->period, $f->by) + ['invoiced' => $s['net_sales'], 'returns' => $s['returns']],
            ['invoiced', 'returns', 'net_sales', 'cogs', 'gross_profit', 'damage_loss', 'expenses', 'salary', 'other_income', 'net_profit'], $expenses,
        );
    }
}
