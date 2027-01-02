<?php

namespace App\Domain\OtherMoney;

use App\Models\OtherIncome;
use App\Models\User;
use App\Support\AuditAction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

/** Income that is not a sale. No update or delete method exists on purpose. */
class OtherIncomeService
{
    public function __construct(private MoneyEntryWriter $writer) {}

    public function create(IncomeData $d, User $by): OtherIncome
    {
        Gate::forUser($by)->authorize('income.manage');
        if ($existing = $this->writer->byToken(OtherIncome::class, $d->token)) {
            return $existing; // double submit
        }
        $title = trim($d->title);
        $errors = match (true) {
            $title === '' => ['title' => __('other_money.errors.title_required')],
            mb_strlen($title) > 120 => ['title' => __('other_money.errors.title_too_long')],
            default => [],
        };
        $v = $this->writer->validated($d->accountId, $d->amount, $d->date, $d->note, $errors);

        return $this->writer->create(OtherIncome::class, 'income_no', 'income', 'INC', [
            'title' => $title, 'account_id' => $v['account_id'], 'amount' => $v['amount'], 'income_date' => $v['date'], 'note' => $v['note'],
        ], $d->token, AuditAction::INCOME_CREATED, $by);
    }

    public function void(OtherIncome $income, string $reason, User $by): OtherIncome
    {
        Gate::forUser($by)->authorize('income.manage');

        return $this->writer->void($income, $reason, AuditAction::INCOME_VOIDED, $by);
    }

    /** filters: see OtherIncome::scopeFiltered. */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('income.manage');

        return OtherIncome::with(['account', 'voider:id,name'])->filtered($filters)->orderByDesc('income_date')->orderByDesc('id')->paginate($perPage);
    }
}
