<?php

namespace App\Domain\Invoices;

use App\Domain\Retailers\BalanceSource;
use App\Domain\Retailers\LedgerEntry;
use App\Models\Invoice;
use Carbon\Carbon;

/** Debit = active invoice totals (what the retailer owes). Payments and credit notes are credit-side sources of their own. */
class InvoiceSource implements BalanceSource
{
    public function kind(): string
    {
        return 'invoiced';
    }

    public function totals(array $ids): array
    {
        $out = [];
        $rows = Invoice::where('status', 'active')->whereIn('retailer_id', $ids)->groupBy('retailer_id')->selectRaw('retailer_id, sum(total) as t')->get();
        foreach ($rows as $r) {
            $out[$r->retailer_id] = ['debit' => bcadd((string) $r->t, '0', 2), 'credit' => '0.00'];
        }

        return $out;
    }

    public function hasActivity(int $retailerId): bool
    {
        return Invoice::where('retailer_id', $retailerId)->exists();
    }

    public function entries(int $retailerId, Carbon $from, Carbon $to): iterable
    {
        $rows = Invoice::where('retailer_id', $retailerId)
            ->whereDate('invoice_date', '>=', $from->toDateString())->whereDate('invoice_date', '<=', $to->toDateString())
            ->orderBy('invoice_date')->orderBy('id')->get();

        foreach ($rows as $i) {
            yield new LedgerEntry($i->invoice_date->copy()->startOfDay(), $i->created_at->copy(), 'Invoice '.$i->invoice_no, bcadd((string) $i->total, '0', 2), '0.00', 'invoice', $i->id, $i->status === 'void');
        }
    }
}
