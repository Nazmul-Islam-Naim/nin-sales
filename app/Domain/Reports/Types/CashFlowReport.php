<?php

namespace App\Domain\Reports\Types;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Models\Account;
use Carbon\Carbon;

/** J15. Money in and out of every account. Same source as the balances and the cash book. */
class CashFlowReport extends Report
{
    public function __construct(private AccountBalance $balance) {}

    public function key(): string
    {
        return 'cash-flow';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.cash_flow'];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $accounts = Account::withTrashed()->orderBy('id')->get(['id', 'name']);
        $ids = $accounts->modelKeys();
        $before = $this->balance->for($ids, Carbon::parse($f->period->from)->subDay());
        $until = $this->balance->for($ids, Carbon::parse($f->period->to));
        $rows = $accounts->toBase()->map(function (Account $a) use ($f, $before, $until) {
            [$x, $y] = [$before[$a->id], $until[$a->id]];
            [$in, $out] = [bcsub($y['in'], $x['in'], 2), bcsub($y['out'], $x['out'], 2)];

            return [
                'account' => ['v' => $a->name, 'url' => $f->url('account.view', "/cash-book?account={$a->id}&from={$f->period->from}&to={$f->period->to}")],
                'opening' => $x['balance'], 'in' => $in, 'out' => $out, 'net_flow' => bcsub($in, $out, 2), 'closing' => $y['balance'],
            ];
        })->all();
        $money = ['opening', 'in', 'out', 'net_flow', 'closing'];

        return new ReportResult([new ReportTable('main', [new Column('account'), ...array_map(fn (string $m) => new Column($m, 'money'), $money)], $rows, ReportTable::sum($rows, $money))], [__('reports.notes.cash_flow')]);
    }
}
