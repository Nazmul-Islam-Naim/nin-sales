<?php

namespace App\Domain\Retailers;

use App\Models\Retailer;
use Carbon\Carbon;

class RetailerBalance
{
    public function __construct(private BalanceSourceRegistry $sources) {}

    /**
     * Constant query count: 1 for limits + 1 per source, whatever the number of ids.
     *
     * @param  int[]  $retailerIds
     * @return array<int, array{opening_due:string, invoiced:string, paid:string, credited:string, due:string, credit_limit:string, available_credit:string, over_limit:bool}>
     */
    public function for(array $retailerIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $retailerIds)));
        if (! $ids) {
            return [];
        }
        $z = '0.00';
        $out = [];
        foreach (Retailer::withTrashed()->whereIn('id', $ids)->pluck('credit_limit', 'id') as $id => $limit) {
            $out[$id] = ['opening_due' => $z, 'invoiced' => $z, 'paid' => $z, 'credited' => $z, 'credit_limit' => bcadd((string) $limit, '0', 2)];
        }
        foreach ($this->sources->all() as $s) {
            $totals = $s->totals($ids);
            $kind = $s instanceof OpeningDueSource ? 'opening' : (method_exists($s, 'kind') ? $s->kind() : null);
            foreach ($out as $id => &$row) {
                $debit = $totals[$id]['debit'] ?? $z;
                $credit = $totals[$id]['credit'] ?? $z;
                if ($kind === 'opening') {
                    $row['opening_due'] = bcsub(bcadd($row['opening_due'], $debit, 2), $credit, 2);
                } else {
                    $row['invoiced'] = bcadd($row['invoiced'], $debit, 2);
                    $key = $kind === 'credited' ? 'credited' : 'paid';
                    $row[$key] = bcadd($row[$key], $credit, 2);
                }
            }
            unset($row);
        }
        foreach ($out as &$row) {
            $row['due'] = bcsub(bcsub(bcadd($row['opening_due'], $row['invoiced'], 2), $row['paid'], 2), $row['credited'], 2);
            $row['available_credit'] = bcsub($row['credit_limit'], $row['due'], 2);
            $row['over_limit'] = bccomp($row['due'], $row['credit_limit'], 2) > 0;
        }
        unset($row);

        return $out;
    }

    /** @return array{opening:string, rows:list<array{entry:LedgerEntry, running:string}>, closing:string} */
    public function ledger(Retailer $r, Carbon $from, Carbon $to, bool $showVoid = false): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $all = [];
        foreach ($this->sources->all() as $s) {
            foreach ($s->entries($r->id, Carbon::create(1970, 1, 1), $to) as $e) {
                $all[] = $e;
            }
        }
        usort($all, fn (LedgerEntry $a, LedgerEntry $b) => [$a->date, $a->createdAt] <=> [$b->date, $b->createdAt]);

        $running = '0.00';
        $opening = null;
        $rows = [];
        foreach ($all as $e) {
            if ($opening === null && $e->date->gte($from)) {
                $opening = $running;
            }
            if (! $e->isVoid) {
                $running = bcsub(bcadd($running, $e->debit, 2), $e->credit, 2);
            }
            if ($e->date->gte($from) && ($showVoid || ! $e->isVoid)) {
                $rows[] = ['entry' => $e, 'running' => $running];
            }
        }

        return ['opening' => $opening ?? $running, 'rows' => $rows, 'closing' => $running];
    }
}
