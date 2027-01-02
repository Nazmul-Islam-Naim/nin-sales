<?php

namespace App\Domain\Reports;

use App\Domain\Expenses\ExpenseQuery;
use App\Domain\OtherMoney\IncomeQuery;
use App\Domain\Salary\SalaryQuery;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The one profit formula:
 *   net sales - cost of goods sold = gross profit
 *   gross profit - damage loss - expenses - salary + other income = net profit
 * Owner money and purchases never enter. A damaged return gives its cost back here once and loses it once through its damage row.
 */
class ProfitService
{
    public function __construct(private SalesQuery $sales, private ExpenseQuery $expenses, private SalaryQuery $salary, private IncomeQuery $income) {}

    /**
     * null = hidden from this user: cost lines without product.view_cost, salary without salary.view, and net profit without both.
     *
     * @return array{net_sales:string, cogs:?string, gross_profit:?string, damage_loss:?string, expenses:string, salary:?string, other_income:string, net_profit:?string}
     */
    public function statement(Period $p, User $by): array
    {
        $gate = Gate::forUser($by);
        $gate->authorize('report.profit');
        $out = [
            'net_sales' => $this->sales->summary($p)['net'], 'cogs' => null, 'gross_profit' => null, 'damage_loss' => null,
            'expenses' => $this->expenses->total($p->from, $p->to), 'salary' => null, 'other_income' => $this->income->total($p->from, $p->to), 'net_profit' => null,
        ];
        $seesCost = $gate->allows('product.view_cost');
        if ($seesCost) {
            $out['cogs'] = $this->cogs($p);
            $out['gross_profit'] = bcsub($out['net_sales'], $out['cogs'], 2);
            $out['damage_loss'] = SalesQuery::money($p->on(DB::table('damages')->whereNull('voided_at'), 'damage_date')->sum(DB::raw('quantity * unit_cost')));
        }
        if ($gate->allows('salary.view')) {
            $out['salary'] = $this->salary->costTotal($p->from, $p->to);
        }
        if ($seesCost && $out['salary'] !== null) {
            $net = bcsub(bcsub(bcsub($out['gross_profit'], $out['damage_loss'], 2), $out['expenses'], 2), $out['salary'], 2);
            $out['net_profit'] = bcadd($net, $out['other_income'], 2);
        }

        return $out;
    }

    private function cogs(Period $p): string
    {
        $sold = $p->on(DB::table('invoices as i')->join('invoice_items as ii', 'ii.invoice_id', '=', 'i.id')->where('i.status', 'active'), 'i.invoice_date')->sum(DB::raw('ii.cost_at_sale * ii.base_qty'));
        $back = $p->on(DB::table('credit_notes as n')->join('credit_note_items as ci', 'ci.credit_note_id', '=', 'n.id')->join('invoice_items as ii', 'ii.id', '=', 'ci.invoice_item_id')->where('n.status', 'active'), 'n.note_date')
            ->sum(DB::raw('ii.cost_at_sale * ci.base_qty'));

        return bcsub(SalesQuery::money($sold), SalesQuery::money($back), 2);
    }
}
