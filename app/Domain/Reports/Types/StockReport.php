<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Stock\StockQuery;
use App\Models\Category;

/** J5. Stock now, with low stock marked. Value only for a cost viewer. */
class StockReport extends Report
{
    public function __construct(private StockQuery $stock) {}

    public function key(): string
    {
        return 'stock';
    }

    public function group(): string
    {
        return 'stock';
    }

    public function permissions(): array
    {
        return ['report.stock'];
    }

    public function dated(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            'show' => self::options('show', ['', 'low']),
            'category' => ['' => __('reports.options.category.all')] + Category::orderBy('name_en')->get(['id', 'name_en', 'name_bn'])->mapWithKeys(fn (Category $c) => [$c->id => self::name($c)])->all(),
        ];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $value = $f->allows('product.view_cost');
        $rows = [];
        foreach ($this->stock->report($f->by, (int) $f->get('category') ?: null) as $p) {
            $status = $this->stock->status($p, $p->stock_qty);
            if ($f->get('show') === 'low' && $status === 'ok') {
                continue;
            }
            $row = [
                'product' => ['v' => self::name($p), 'url' => $f->url('product.view', "/products/{$p->id}")], 'sku' => $p->sku, 'stock' => ['v' => $p->stock_qty, 'text' => $this->stock->breakdownText($p, $p->stock_qty)],
                'pieces' => $p->stock_qty, 'minimum' => (string) $p->min_stock, 'status' => ['v' => __("reports.stock_status.$status"), 'tone' => ['ok' => 'ok', 'low' => 'warn', 'out' => 'bad'][$status]],
            ];
            $rows[] = $value ? $row + ['stock_value' => $p->stock_value] : $row;
        }

        return new ReportResult([new ReportTable('main', [
            new Column('product'), new Column('sku'), new Column('stock', 'qty'), new Column('pieces', 'qty'), new Column('minimum', 'qty'), new Column('status', 'badge'), ...($value ? [new Column('stock_value', 'money')] : []),
        ], $rows, $value ? ReportTable::sum($rows, ['stock_value']) : [])], $value ? [__('reports.notes.stock_value')] : []);
    }
}
