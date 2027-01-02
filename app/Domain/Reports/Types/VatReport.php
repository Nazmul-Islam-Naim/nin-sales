<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Vat\TaxSettings;
use App\Domain\Vat\VatReportData;
use App\Support\Numeric;

/** J12. Output VAT against input VAT, and turnover tax, by the mode stored on each document. */
class VatReport extends Report
{
    public function __construct(private VatReportData $data, private TaxSettings $tax) {}

    public function key(): string
    {
        return 'vat';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.vat'];
    }

    public function available(): bool
    {
        return $this->tax->isOn();
    }

    public function run(ReportFilter $f): ReportResult
    {
        $d = $this->data->between($f->period);
        $line = fn (string $key, string $amount, bool $strong = false) => ['line' => __("reports.lines.$key", ['rate' => Numeric::format($d['turnover_rate'])]), 'amount' => $amount, '_strong' => $strong];
        $columns = [new Column('line'), new Column('amount', 'money')];

        return new ReportResult([
            new ReportTable('vat_registered', $columns, [
                $line('vat_invoices', $d['output_invoices']), $line('vat_credit_notes', bcmul($d['output_returns'], '-1', 2)), $line('vat_output', $d['output'], true),
                $line('vat_purchases', $d['input_purchases']), $line('vat_supplier_returns', bcmul($d['input_returns'], '-1', 2)), $line('vat_input', $d['input'], true),
                $line('vat_payable', $d['net_payable'], true),
            ], [], __('reports.tables.vat_registered'), false),
            new ReportTable('vat_turnover', $columns, [$line('turnover_sales', $d['turnover_sales']), $line('turnover_tax', $d['turnover_tax'], true)], [], __('reports.tables.vat_turnover'), false),
        ], [__('reports.notes.vat')]);
    }
}
