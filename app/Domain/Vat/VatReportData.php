<?php

namespace App\Domain\Vat;

use App\Domain\Reports\Period;
use App\Domain\Reports\SalesQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Month figures for the VAT report. Documents count by the mode stored on them, never by the mode set today; void ones are left out. */
class VatReportData
{
    public function __construct(private TaxSettings $tax) {}

    /**
     * @param  string  $month  YYYY-MM
     * @return array{output_invoices:string, output_returns:string, output:string, input_purchases:string, input_returns:string, input:string, net_payable:string, turnover_sales:string, turnover_rate:string, turnover_tax:string}
     */
    public function month(string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month);

        return $this->between(new Period($start->toDateString(), $start->copy()->endOfMonth()->toDateString()));
    }

    /** @return array<string, string> same keys as month() */
    public function between(Period $p): array
    {
        $invoices = fn (string $mode) => $p->on(DB::table('invoices')->where('status', 'active')->where('vat_mode_snapshot', $mode), 'invoice_date');
        $notes = fn (string $mode) => $p->on(DB::table('credit_notes as n')->join('invoices as i', 'i.id', '=', 'n.invoice_id')->where('n.status', 'active')->where('i.vat_mode_snapshot', $mode), 'n.note_date');
        $sum = fn ($q, string $column) => SalesQuery::money($q->sum(DB::raw($column)));

        $outInvoices = $sum($invoices('registered'), 'vat_total');
        $outReturns = $sum($notes('registered'), 'n.vat_total');
        $inPurchases = $sum($p->on(DB::table('purchases')->where('status', 'active')->where('vat_mode_snapshot', 'registered'), 'purchase_date'), 'vat_total');
        $inReturns = $sum($p->on(DB::table('supplier_returns as r')->join('purchases as x', 'x.id', '=', 'r.purchase_id')->where('r.status', 'active')->where('x.vat_mode_snapshot', 'registered'), 'r.return_date'), 'r.vat_total');
        $output = bcsub($outInvoices, $outReturns, 2);
        $input = bcsub($inPurchases, $inReturns, 2);

        $turnover = bcsub($sum($invoices('turnover'), 'total - vat_total'), $sum($notes('turnover'), 'n.total - n.vat_total'), 2);
        $rate = $this->tax->turnoverRate();

        return [
            'output_invoices' => $outInvoices, 'output_returns' => $outReturns, 'output' => $output,
            'input_purchases' => $inPurchases, 'input_returns' => $inReturns, 'input' => $input, 'net_payable' => bcsub($output, $input, 2),
            'turnover_sales' => $turnover, 'turnover_rate' => $rate, 'turnover_tax' => self::percent($turnover, $rate),
        ];
    }

    /** Half-up on the size of the amount: a month with more returns than sales is negative. */
    private static function percent(string $amount, string $rate): string
    {
        return number_format(round((float) bcdiv(bcmul($amount, $rate, 4), '100', 6), 2), 2, '.', '');
    }
}
