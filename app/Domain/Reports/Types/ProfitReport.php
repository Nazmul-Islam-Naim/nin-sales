<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\ProfitService;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;

/** J7. Profit in a few lines. */
class ProfitReport extends Report
{
    public function __construct(private ProfitService $profit) {}

    public function key(): string
    {
        return 'profit';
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
        return ProfitLines::result($this->profit->statement($f->period, $f->by), ['net_sales', 'cogs', 'gross_profit', 'damage_loss', 'expenses', 'salary', 'other_income', 'net_profit']);
    }
}
