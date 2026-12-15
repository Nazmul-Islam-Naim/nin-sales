<?php

namespace App\Domain\CreditNotes;

use App\Domain\Retailers\BalanceSource;
use App\Domain\Retailers\LedgerEntry;
use App\Models\CreditNote;
use Carbon\Carbon;

/** Credit = active credit note totals (lowers what the retailer owes). Voided notes are excluded from totals. */
class CreditNoteSource implements BalanceSource
{
    public function kind(): string
    {
        return 'credited';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = CreditNote::where('status', 'active')->whereIn('retailer_id', $ids)->groupBy('retailer_id')->selectRaw('retailer_id, sum(total) as t')->get();
        foreach ($rows as $r) {
            $out[$r->retailer_id] = ['debit' => '0.00', 'credit' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $retailerId): bool
    {
        return CreditNote::where('retailer_id', $retailerId)->exists();
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        $rows = CreditNote::where('retailer_id', $retailerId)
            ->whereDate('note_date', '>=', $from->toDateString())->whereDate('note_date', '<=', $to->toDateString())
            ->orderBy('note_date')->orderBy('id')->get();

        foreach ($rows as $n) {
            yield new LedgerEntry($n->note_date->copy()->startOfDay(), $n->created_at->copy(), 'Credit note '.$n->credit_note_no, '0.00', bcadd((string) $n->total, '0', 2), 'credit_note', $n->id, $n->status === 'void');
        }
    }
}
