<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Reports\SalesQuery;
use App\Domain\Stock\StockQuery;
use App\Domain\Vat\TaxSettings;
use App\Models\Product;

/** J2. Sales per product or per retailer. Cost and margin only for a user who may see both profit and cost. */
class SalesBreakdownReport extends Report
{
    public function __construct(private SalesQuery $sales, private StockQuery $stock, private TaxSettings $tax) {}

    public function key(): string
    {
        return 'sales-breakdown';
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
        return ['of' => self::options('of', ['product', 'retailer']), 'unit' => self::options('unit', ['split', 'base']), 'top' => self::options('top', ['', '10', '20', '50'])];
    }

    public function run(ReportFilter $f): ReportResult
    {
        return new ReportResult([$f->get('of') === 'retailer' ? $this->retailers($f) : $this->products($f)], [__('reports.notes.breakdown'.($this->tax->everUsed() ? '' : '_plain'))]);
    }

    private function products(ReportFilter $f): ReportTable
    {
        $margin = $f->allows('report.profit') && $f->allows('product.view_cost');
        $data = $this->sales->byProduct($f->period, (int) $f->get('top') ?: null, $margin);
        $products = Product::withTrashed()->with('units')->whereIn('id', $data->pluck('product_id'))->get(['id', 'sku'])->keyBy('id');
        $qty = function (object $r, string $v) use ($f, $products): array|string {
            return $f->get('unit') === 'base' ? $v : ['v' => $v, 'text' => $this->stock->breakdownText($products[$r->product_id], $v)];
        };
        $rows = $data->map(function (object $r) use ($f, $margin, $products, $qty) {
            $row = [
                'product' => ['v' => self::name($r), 'url' => $f->url('product.view', "/products/{$r->product_id}")], 'sku' => $products[$r->product_id]->sku,
                'sold_qty' => $qty($r, $r->qty), 'value' => $r->value, 'returned_qty' => $qty($r, $r->returned_qty), 'returns' => $r->returned, 'net' => $r->net,
            ];

            return $margin ? $row + ['cost' => $r->cost, 'margin' => bcsub($r->net, $r->cost, 2)] : $row;
        })->all();
        $money = ['value', 'returns', 'net', ...($margin ? ['cost', 'margin'] : [])];

        return new ReportTable('main', [
            new Column('product'), new Column('sku'), new Column('sold_qty', 'qty'), new Column('value', 'money'), new Column('returned_qty', 'qty'), new Column('returns', 'money'), new Column('net', 'money'),
            ...($margin ? [new Column('cost', 'money'), new Column('margin', 'money')] : []),
        ], $rows, ReportTable::sum($rows, $money));
    }

    private function retailers(ReportFilter $f): ReportTable
    {
        $rows = $this->sales->byRetailer($f->period, (int) $f->get('top') ?: null)->map(fn (object $r) => [
            'retailer' => ['v' => $r->shop_name, 'url' => $f->url('retailer.view', "/retailers/{$r->retailer_id}")], 'code' => $r->code, 'invoices' => $r->invoices,
            'value' => $r->value, 'returns' => $r->returned, 'net' => $r->net, 'paid' => $r->paid, 'due_change' => $r->due_change,
        ])->all();

        return new ReportTable('main', [
            new Column('retailer'), new Column('code'), new Column('invoices', 'int'), new Column('value', 'money'), new Column('returns', 'money'), new Column('net', 'money'), new Column('paid', 'money'), new Column('due_change', 'money'),
        ], $rows, ReportTable::sum($rows, ['invoices', 'value', 'returns', 'net', 'paid', 'due_change']));
    }
}
