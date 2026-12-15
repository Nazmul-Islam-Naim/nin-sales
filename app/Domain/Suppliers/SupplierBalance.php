<?php

namespace App\Domain\Suppliers;

use App\Domain\Retailers\LedgerEntry;
use App\Models\Supplier;
use Carbon\Carbon;

class SupplierBalance
{
    public function __construct(private SupplierBalanceSourceRegistry $sources) {}

    /**
     * Constant query count: 1 per source, whatever the number of ids.
     * due: positive = we owe the supplier (payable), negative = advance with the supplier.
     *
     * @param  int[]  $supplierIds
     * @return array<int, array{opening_due:string, purchased:string, paid:string, returned:string, due:string}>
     */
    public function for(array $supplierIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $supplierIds)));
        $z = '0.00';
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['opening_due' => $z, 'purchased' => $z, 'paid' => $z, 'returned' => $z];
        }
        if (! $ids) {
            return [];
        }
        foreach ($this->sources->all() as $s) {
            $totals = $s->totals($ids);
            $kind = $s instanceof SupplierOpeningDueSource ? 'opening' : (method_exists($s, 'kind') ? $s->kind() : null);
            foreach ($out as $id => &$row) {
                $debit = $totals[$id]['debit'] ?? $z;
                $credit = $totals[$id]['credit'] ?? $z;
                if ($kind === 'opening') {
                    $row['opening_due'] = bcsub(bcadd($row['opening_due'], $debit, 2), $credit, 2);
                } else {
                    $row['purchased'] = bcadd($row['purchased'], $debit, 2);
                    $key = $kind === 'returned' ? 'returned' : 'paid';
                    $row[$key] = bcadd($row[$key], $credit, 2);
                }
            }
            unset($row);
        }
        foreach ($out as &$row) {
            $row['due'] = bcsub(bcsub(bcadd($row['opening_due'], $row['purchased'], 2), $row['paid'], 2), $row['returned'], 2);
        }
        unset($row);

        return $out;
    }

    /** @return array{opening:string, rows:list<array{entry:LedgerEntry, running:string}>, closing:string} */
    public function ledger(Supplier $s, Carbon $from, Carbon $to, bool $showVoid = false): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $all = [];
        foreach ($this->sources->all() as $src) {
            foreach ($src->entries($s->id, Carbon::create(1970, 1, 1), $to) as $e) {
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
