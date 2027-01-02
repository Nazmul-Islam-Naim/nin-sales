<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Reports\SalesQuery;
use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockQuery;
use App\Models\StockLot;
use App\Support\Numeric;
use Illuminate\Database\Eloquent\Collection;

/** J6. Lots past their expiry date, and lots that expire within the warning days of the settings. */
class ExpiryReport extends Report
{
    public function __construct(private StockQuery $stock, private SettingService $settings) {}

    public function key(): string
    {
        return 'expiry';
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

    public function run(ReportFilter $f): ReportResult
    {
        $value = $f->allows('product.view_cost');
        $table = function (string $key, Collection $lots) use ($f, $value): ReportTable {
            $rows = $lots->load('product.units')->toBase()->map(function (StockLot $l) use ($f, $value) {
                $row = [
                    'product' => ['v' => self::name($l->product), 'url' => $f->url('product.view', "/products/{$l->product_id}")], 'sku' => $l->product->sku, 'expiry' => $l->expiry_date->toDateString(),
                    'days_left' => (int) today()->diffInDays($l->expiry_date, false), 'stock' => ['v' => (string) $l->quantity, 'text' => $this->stock->breakdownText($l->product, (string) $l->quantity)],
                ];

                return $value ? $row + ['stock_value' => SalesQuery::money(bcmul((string) $l->quantity, (string) $l->unit_cost, 7))] : $row;
            })->all();

            return new ReportTable($key, [
                new Column('product'), new Column('sku'), new Column('expiry', 'date'), new Column('days_left', 'int'), new Column('stock', 'qty'), ...($value ? [new Column('stock_value', 'money')] : []),
            ], $rows, $value ? ReportTable::sum($rows, ['stock_value']) : [], __("reports.tables.$key"));
        };

        return new ReportResult([$table('expired', $this->stock->expired()), $table('expiring', $this->stock->expiringSoon())], [__('reports.notes.expiry', ['days' => Numeric::format($this->settings->int('expiry_warning_days'))])]);
    }
}
