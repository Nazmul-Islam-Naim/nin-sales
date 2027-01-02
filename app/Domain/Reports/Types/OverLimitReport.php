<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Reports\SalesQuery;
use App\Domain\Retailers\RetailerBalance;
use App\Models\Retailer;

/** J4. Retailers over their credit limit now, and invoices that were saved over the limit in the period. */
class OverLimitReport extends Report
{
    public function __construct(private RetailerBalance $balance, private SalesQuery $sales) {}

    public function key(): string
    {
        return 'over-limit';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.due'];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $names = Retailer::withTrashed()->pluck('shop_name', 'id');
        $now = [];
        foreach ($this->balance->for($names->keys()->all()) as $id => $b) {
            if ($b['over_limit'] && bccomp($b['due'], '0', 2) > 0) {
                $now[] = ['retailer' => ['v' => $names[$id], 'url' => $f->url('retailer.view', "/retailers/$id")], 'due' => $b['due'], 'limit' => $b['credit_limit'], 'excess' => bcsub($b['due'], $b['credit_limit'], 2)];
            }
        }
        usort($now, fn (array $a, array $b) => bccomp($b['excess'], $a['excess'], 2));
        $invoices = $this->sales->invoices($f->period)->where('over_limit', true)->orderByDesc('invoice_date')->orderByDesc('id')->get(['id', 'invoice_no', 'invoice_date', 'retailer_id', 'total', 'paid_amount', 'due_before', 'credit_limit_snapshot'])
            ->map(fn (object $i) => [
                'invoice' => ['v' => $i->invoice_no, 'url' => $f->url('invoice.view', "/invoices/{$i->id}")], 'date' => $i->invoice_date, 'retailer' => $names[$i->retailer_id], 'due_before' => SalesQuery::money($i->due_before),
                'total' => SalesQuery::money($i->total), 'paid' => SalesQuery::money($i->paid_amount), 'limit' => SalesQuery::money($i->credit_limit_snapshot),
            ])->all();

        return new ReportResult([
            new ReportTable('now', [new Column('retailer'), new Column('due', 'money'), new Column('limit', 'money'), new Column('excess', 'money')], $now, ReportTable::sum($now, ['due', 'excess']), __('reports.tables.over_now')),
            new ReportTable('invoices', [
                new Column('invoice'), new Column('date', 'date'), new Column('retailer'), new Column('due_before', 'money'), new Column('total', 'money'), new Column('paid', 'money'), new Column('limit', 'money'),
            ], $invoices, ReportTable::sum($invoices, ['total', 'paid']), __('reports.tables.over_invoices')),
        ]);
    }
}
