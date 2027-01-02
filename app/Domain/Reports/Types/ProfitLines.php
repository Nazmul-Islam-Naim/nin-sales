<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;

/** Turns ProfitService::statement() into table lines. A null figure is one this user may not know. */
final class ProfitLines
{
    private const MINUS = ['returns', 'cogs', 'damage_loss', 'expenses', 'salary'];

    private const STRONG = ['net_sales', 'gross_profit', 'net_profit'];

    /**
     * @param  array<string, ?string>  $s
     * @param  list<string>  $keys
     * @param  array<string, string>  $expenses  category => amount, shown under the expense line
     */
    public static function result(array $s, array $keys, array $expenses = []): ReportResult
    {
        $columns = [new Column('line'), new Column('amount', 'money')];
        if ($s['cogs'] === null) { // without cost only net sales can be told
            return new ReportResult([new ReportTable('main', $columns, [self::line('net_sales', $s)], [], null, false)], [__('reports.notes.no_cost')]);
        }
        $rows = [];
        foreach ($keys as $k) {
            $rows[] = self::line($k, $s);
            foreach ($k === 'expenses' ? $expenses : [] as $name => $amount) {
                $rows[] = ['line' => ['v' => '– '.$name], 'amount' => bcmul($amount, '-1', 2), '_sub' => true];
            }
        }

        return new ReportResult([new ReportTable('main', $columns, $rows, [], null, false)], [__('reports.notes.profit'), ...($s['salary'] === null ? [__('reports.notes.salary_hidden')] : [])]);
    }

    /** @return array<string, mixed> */
    private static function line(string $key, array $s): array
    {
        $v = $s[$key];
        $amount = $v === null ? ['v' => null, 'text' => __('reports.hidden')] : (in_array($key, self::MINUS, true) ? bcmul($v, '-1', 2) : $v);

        return ['line' => __("reports.lines.$key"), 'amount' => $amount, '_strong' => in_array($key, self::STRONG, true)];
    }
}
