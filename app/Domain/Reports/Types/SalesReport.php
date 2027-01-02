<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Reports\SalesQuery;
use App\Domain\Vat\TaxSettings;

/** J1. Sales, returns and collections per day or month. */
class SalesReport extends Report
{
    public function __construct(private SalesQuery $sales, private TaxSettings $tax) {}

    public function key(): string
    {
        return 'sales';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function permissions(): array
    {
        return ['report.sales'];
    }

    public function filters(): array
    {
        return ['by' => self::options('by', ['day', 'month'])];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $vat = $this->tax->everUsed();
        $money = ['gross', 'discount', ...($vat ? ['vat'] : []), 'net_sales', 'returns', 'net', 'collected'];
        $month = $f->get('by') === 'month';
        $rows = [];
        foreach ($this->sales->byDay($f->period) as $day => $d) {
            $k = $month ? substr($day, 0, 7) : $day;
            if (! isset($rows[$k])) {
                $rows[$k] = ['date' => $k] + $d;

                continue;
            }
            $rows[$k]['invoices'] += $d['invoices'];
            foreach ($money as $m) {
                $rows[$k][$m] = bcadd($rows[$k][$m], $d[$m], 2);
            }
        }
        krsort($rows);

        return new ReportResult([new ReportTable('main', [
            new Column('date', $month ? 'month' : 'date'), new Column('invoices', 'int'), ...array_map(fn (string $m) => new Column($m, 'money'), $money),
        ], array_values($rows), $this->sales->summary($f->period))], [__('reports.notes.sales'.($vat ? '' : '_plain'))]);
    }
}
