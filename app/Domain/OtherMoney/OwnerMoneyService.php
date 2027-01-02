<?php

namespace App\Domain\OtherMoney;

use App\Domain\Accounts\AccountBalance;
use App\Models\OwnerTransaction;
use App\Models\User;
use App\Support\AuditAction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

/** Money the owner puts in or takes out: moves account balances, never profit. No update or delete method exists on purpose. */
class OwnerMoneyService
{
    public function __construct(private MoneyEntryWriter $writer, private AccountBalance $balance) {}

    public function create(OwnerData $d, User $by): OwnerMoneyResult
    {
        Gate::forUser($by)->authorize('owner.manage');
        if ($existing = $this->writer->byToken(OwnerTransaction::class, $d->token)) {
            return new OwnerMoneyResult($existing, false); // double submit
        }
        $known = in_array($d->type, ['capital', 'withdrawal'], true);
        $v = $this->writer->validated($d->accountId, $d->amount, $d->date, $d->note, $known ? [] : ['type' => __('other_money.errors.type_required')]);
        $low = $d->type === 'withdrawal' && $this->exceedsBalance($v['account_id'], $v['amount']); // before the insert

        $txn = $this->writer->create(OwnerTransaction::class, 'txn_no', 'owner', 'OWN', [
            'type' => $d->type, 'account_id' => $v['account_id'], 'amount' => $v['amount'], 'txn_date' => $v['date'], 'note' => $v['note'],
        ], $d->token, $d->type === 'capital' ? AuditAction::OWNER_CAPITAL : AuditAction::OWNER_WITHDRAWAL, $by);

        return new OwnerMoneyResult($txn, $low);
    }

    public function void(OwnerTransaction $txn, string $reason, User $by): OwnerTransaction
    {
        Gate::forUser($by)->authorize('owner.manage');

        return $this->writer->void($txn, $reason, AuditAction::OWNER_VOIDED, $by);
    }

    /** filters: see OwnerTransaction::scopeFiltered. */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('owner.manage');

        return OwnerTransaction::with(['account', 'voider:id,name'])->filtered($filters)->orderByDesc('txn_date')->orderByDesc('id')->paginate($perPage);
    }

    /** @return array{capital: string, withdrawal: string} active rows only */
    public function totals(array $filters, User $by): array
    {
        Gate::forUser($by)->authorize('owner.manage');
        $sums = OwnerTransaction::filtered($filters)->where('status', 'active')->groupBy('type')->selectRaw('type, sum(amount) as t')->toBase()->pluck('t', 'type');

        return ['capital' => bcadd((string) ($sums['capital'] ?? '0'), '0', 2), 'withdrawal' => bcadd((string) ($sums['withdrawal'] ?? '0'), '0', 2)];
    }

    private function exceedsBalance(int $accountId, string $amount): bool
    {
        return bccomp((string) ($this->balance->for([$accountId])[$accountId]['balance'] ?? '0'), $amount, 2) < 0;
    }
}
