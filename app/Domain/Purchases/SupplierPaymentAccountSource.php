<?php

namespace App\Domain\Purchases;

use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\CashEntry;
use App\Models\SupplierPayment;
use Carbon\Carbon;

/** Active supplier payments are money out of their account. */
class SupplierPaymentAccountSource implements AccountBalanceSource
{
    public function totals(array $ids, ?Carbon $until = null): array
    {
        $out = array_fill_keys($ids, ['in' => '0.00', 'out' => '0.00']);
        $rows = SupplierPayment::where('status', 'active')->whereIn('account_id', $ids)
            ->when($until, fn ($q) => $q->whereDate('paid_on', '<=', $until->toDateString()))
            ->groupBy('account_id')->selectRaw('account_id, sum(amount) as t')->get();
        foreach ($rows as $r) {
            $out[$r->account_id] = ['in' => '0.00', 'out' => bcadd((string) $r->t, '0', 2)];
        }

        return $out;
    }

    public function hasActivity(int $accountId): bool
    {
        return SupplierPayment::where('account_id', $accountId)->exists();
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $rows = SupplierPayment::with('supplier')->whereIn('account_id', $ids)
            ->whereDate('paid_on', '>=', $from->toDateString())->whereDate('paid_on', '<=', $to->toDateString())
            ->orderBy('paid_on')->orderBy('id')->get();

        foreach ($rows as $p) {
            yield new CashEntry($p->account_id, Carbon::parse($p->paid_on->toDateString()), $p->created_at->copy(), __('accounts.entry_supplier_payment', ['no' => $p->payment_no, 'name' => $p->supplier->name]), '0.00', bcadd((string) $p->amount, '0', 2), 'supplier_payment', $p->id, $p->status === 'reversed', '/supplier-payments?supplier='.$p->supplier_id.'&dateFrom='.$p->paid_on->toDateString().'&dateTo='.$p->paid_on->toDateString(), 'supplier_payment.view');
        }
    }
}
