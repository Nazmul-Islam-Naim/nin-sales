<?php

namespace App\Domain\Expenses;

use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\RecurringExpense;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Monthly costs set up once. Nothing is charged automatically: a person always calls pay(). No delete method on purpose. */
class RecurringExpenseService
{
    public function __construct(private AuditService $audit, private ExpenseService $expenses) {}

    /** @return Collection<int, RecurringExpense> */
    public function list(User $by, ?bool $active = null): Collection
    {
        Gate::forUser($by)->authorize('expense.view');

        return RecurringExpense::with(['category', 'account'])
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->orderByDesc('is_active')->orderBy('day_of_month')->orderBy('id')->get();
    }

    public function create(RecurringExpenseData $d, User $by): RecurringExpense
    {
        Gate::forUser($by)->authorize('expense.manage');
        $values = $this->validated($d);

        return DB::transaction(function () use ($values) {
            $item = RecurringExpense::create($values + ['is_active' => true]);
            $this->audit->record(AuditAction::RECURRING_EXPENSE_CREATED, $item, [], $values);

            return $item;
        });
    }

    /** Changes the defaults only; expenses already made keep their own values. */
    public function update(RecurringExpense $item, RecurringExpenseData $d, User $by): RecurringExpense
    {
        Gate::forUser($by)->authorize('expense.manage');

        return $this->change($item, $this->validated($d));
    }

    public function deactivate(RecurringExpense $item, User $by): void
    {
        Gate::forUser($by)->authorize('expense.manage');
        $this->change($item, ['is_active' => false]);
    }

    public function reactivate(RecurringExpense $item, User $by): void
    {
        Gate::forUser($by)->authorize('expense.manage');
        $this->change($item, ['is_active' => true]);
    }

    /** Null means the item's default (account, amount) or today (date). */
    public function pay(RecurringExpense $item, User $by, ?string $amount = null, ?string $date = null, ?int $accountId = null, ?UploadedFile $receipt = null, ?string $note = null): ExpenseResult
    {
        Gate::forUser($by)->authorize('expense.create');
        $date ??= today()->toDateString();

        return DB::transaction(function () use ($item, $by, $amount, $date, $accountId, $receipt, $note) {
            $fresh = RecurringExpense::lockForUpdate()->findOrFail($item->id);
            if (! $fresh->is_active) {
                throw new ExpenseRuleException('recurring.errors.inactive');
            }
            if (Carbon::hasFormat($date, 'Y-m-d') && $fresh->last_paid_month === substr($date, 0, 7)) {
                throw new ExpenseRuleException('expenses.errors.recurring_paid_this_month');
            }
            $result = $this->expenses->create(
                new ExpenseData($fresh->expense_category_id, $accountId ?? $fresh->account_id, $amount ?? (string) $fresh->amount, $date, $note ?? $fresh->title),
                $by, $receipt, new ExpenseLink(recurringExpenseId: $fresh->id),
            );
            $this->refreshLastPaid($fresh);

            return $result;
        });
    }

    /** Called by ExpenseService::void() inside its transaction. */
    public function onExpenseVoided(Expense $expense): void
    {
        if ($expense->recurring_expense_id) {
            $this->refreshLastPaid(RecurringExpense::lockForUpdate()->findOrFail($expense->recurring_expense_id));
        }
    }

    /** The latest month with an active expense, so a late entry for an old month never makes a newer paid month due again. */
    private function refreshLastPaid(RecurringExpense $locked): void
    {
        $latest = Expense::where('recurring_expense_id', $locked->id)->where('status', 'active')->max('expense_date');
        $locked->update(['last_paid_month' => $latest ? substr((string) $latest, 0, 7) : null]);
    }

    /** @param array<string, mixed> $values */
    private function change(RecurringExpense $item, array $values): RecurringExpense
    {
        return DB::transaction(function () use ($item, $values) {
            $fresh = RecurringExpense::lockForUpdate()->findOrFail($item->id);
            $before = $fresh->only(array_keys($values));
            $fresh->fill($values);
            if ($fresh->isDirty()) {
                $fresh->save();
                $this->audit->record(AuditAction::RECURRING_EXPENSE_UPDATED, $fresh, $before, $values);
            }

            return $fresh;
        });
    }

    /** @return array{title: string, expense_category_id: int, account_id: int, amount: string, day_of_month: int} */
    private function validated(RecurringExpenseData $d): array
    {
        $title = trim($d->title);
        $amount = trim($d->amount);
        $err = [];
        if ($title === '') {
            $err['title'] = __('recurring.errors.title_required');
        } elseif (mb_strlen($title) > 100) {
            $err['title'] = __('recurring.errors.title_too_long');
        }
        if (! ExpenseCategory::where('is_active', true)->whereKey($d->categoryId)->exists()) {
            $err['categoryId'] = __('expenses.errors.category_inactive');
        }
        if (! Account::where('is_active', true)->whereKey($d->accountId)->exists()) {
            $err['accountId'] = __('expenses.errors.account_inactive');
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            $err['amount'] = __('expenses.errors.amount_invalid');
        }
        if ($d->dayOfMonth < 1 || $d->dayOfMonth > 28) {
            $err['day'] = __('recurring.errors.day_invalid');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['title' => $title, 'expense_category_id' => $d->categoryId, 'account_id' => $d->accountId, 'amount' => bcadd($amount, '0', 2), 'day_of_month' => $d->dayOfMonth];
    }
}
