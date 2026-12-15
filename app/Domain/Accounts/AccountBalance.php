<?php

namespace App\Domain\Accounts;

use App\Models\Account;
use Carbon\Carbon;

class AccountBalance
{
    public function __construct(private AccountBalanceSourceRegistry $sources) {}

    /**
     * Constant query count: 1 for accounts plus 1 per source. balance = opening + sum(in) - sum(out); may be negative.
     *
     * @param  int[]  $accountIds
     * @return array<int, array{opening:string, in:string, out:string, balance:string}>
     */
    public function for(array $accountIds, ?Carbon $until = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $accountIds)));
        if (! $ids) {
            return [];
        }
        $out = [];
        foreach (Account::withTrashed()->whereIn('id', $ids)->pluck('opening_balance', 'id') as $id => $open) {
            $out[$id] = ['opening' => bcadd((string) $open, '0', 2), 'in' => '0.00', 'out' => '0.00', 'balance' => '0.00'];
        }
        foreach ($this->sources->all() as $s) {
            $totals = $s->totals($ids, $until);
            foreach ($out as $id => &$row) {
                $row['in'] = bcadd($row['in'], $totals[$id]['in'] ?? '0', 2);
                $row['out'] = bcadd($row['out'], $totals[$id]['out'] ?? '0', 2);
            }
            unset($row);
        }
        foreach ($out as &$row) {
            $row['balance'] = bcsub(bcadd($row['opening'], $row['in'], 2), $row['out'], 2);
        }
        unset($row);

        return $out;
    }
}
