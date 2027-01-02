<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Salary\SalaryQuery;

/** J11. Salary of each person, by the month it was for. */
class SalaryReport extends Report
{
    public function __construct(private SalaryQuery $salary) {}

    public function key(): string
    {
        return 'salary';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['salary.view'];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $rows = array_map(function (array $r) {
            $s = $r['summary'];

            return [
                'month' => $r['month'], 'staff' => ['v' => $r['staff']->name, 'url' => $r['staff']->trashed() ? null : "/staff/{$r['staff']->id}"], 'monthly' => $s['monthly'], 'salary' => $s['salary'], 'advance_paid' => $s['advance'], 'bonus' => $s['bonus'], 'deduction' => $s['deduction'],
                'paid_out' => bcadd(bcadd($s['salary'], $s['advance'], 2), $s['bonus'], 2), 'remaining' => $s['remaining'],
            ];
        }, $this->salary->byMonth(substr($f->period->from, 0, 7), substr($f->period->to, 0, 7), $f->by));
        $money = ['monthly', 'salary', 'advance_paid', 'bonus', 'deduction', 'paid_out', 'remaining'];

        return new ReportResult([new ReportTable('main', [new Column('month', 'month'), new Column('staff'), ...array_map(fn (string $m) => new Column($m, 'money'), $money)], $rows, ReportTable::sum($rows, $money))], [__('reports.notes.salary')]);
    }
}
