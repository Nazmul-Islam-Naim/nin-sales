<?php

namespace App\Domain\Expenses;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Invoices\NumberAllocator;
use App\Domain\Settings\SettingService;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** No update or delete method exists on purpose: an expense is created, then at most voided. */
class ExpenseService
{
    private const AMOUNT = '/^\d{1,12}(\.\d{1,2})?$/';

    public function __construct(
        private AuditService $audit,
        private AccountBalance $balance,
        private SettingService $settings,
        private ReceiptStore $receipts,
    ) {}

    public function create(ExpenseData $d, User $by, ?UploadedFile $receipt = null, ?ExpenseLink $link = null): ExpenseResult
    {
        Gate::forUser($by)->authorize('expense.create');
        if ($existing = $this->byToken($d->token)) {
            return $existing; // double submit
        }
        $v = $this->validated($d);
        $path = null;

        try {
            return DB::transaction(function () use ($v, $d, $by, $receipt, $link, &$path) {
                // First on purpose: the locked counter row serialises creations, so the link checks below cannot race.
                $no = sprintf('EXP-%06d', NumberAllocator::next('expense'));
                $this->assertLinkFree($link, $v['expense_date']);
                $path = $receipt ? $this->receipts->store($receipt) : null;
                $warnings = $this->warnings($v['account_id'], $v['amount'], $v['expense_date']); // before the insert

                $values = $v + [
                    'expense_no' => $no, 'receipt_path' => $path,
                    'delivery_id' => $link?->deliveryId, 'recurring_expense_id' => $link?->recurringExpenseId,
                ];
                $e = Expense::create($values + ['status' => 'active', 'created_by' => $by->id, 'idempotency_token' => $d->token ?: null]);
                $this->audit->record(AuditAction::EXPENSE_CREATED, $e, [], $values);

                return new ExpenseResult($e, $warnings['low_balance'], $warnings['old_date']);
            });
        } catch (Throwable $e) {
            if ($path) {
                $this->receipts->remove($path); // the row rolled back, so must the file
            }
            if ($e instanceof UniqueConstraintViolationException && ($existing = $this->byToken($d->token))) {
                return $existing; // lost the race to a parallel click
            }
            throw $e;
        }
    }

    /**
     * For the live red notice: never throws on half-typed input.
     *
     * @return array{low_balance: bool, old_date: bool, balance: ?string}
     */
    public function warnings(?int $accountId, string $amount, string $date): array
    {
        $balance = $accountId ? ($this->balance->for([$accountId])[$accountId]['balance'] ?? null) : null;

        return [
            'low_balance' => $balance !== null && preg_match(self::AMOUNT, $amount) === 1 && bccomp($balance, $amount, 2) < 0,
            'old_date' => Carbon::hasFormat($date, 'Y-m-d') && $date < today()->subDays($this->settings->int('old_date_warning_days'))->toDateString(),
            'balance' => $balance,
        ];
    }

    public function void(Expense $e, string $reason, User $by): Expense
    {
        Gate::forUser($by)->authorize('expense.void');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('expenses.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('expenses.errors.reason_too_long')]);
        }

        return DB::transaction(function () use ($e, $reason, $by) {
            $fresh = Expense::lockForUpdate()->findOrFail($e->id);
            if ($fresh->status === 'void') {
                throw new ExpenseRuleException('expenses.errors.already_void');
            }
            $fresh->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);
            $this->audit->record(AuditAction::EXPENSE_VOIDED, $fresh, ['status' => 'active'], ['status' => 'void'], $reason);
            app(RecurringExpenseService::class)->onExpenseVoided($fresh); // resolved here: that service depends on this one
            $e->setRawAttributes($fresh->getAttributes(), true);

            return $e;
        });
    }

    /** filters: see Expense::scopeFiltered. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return Expense::with(['category', 'account'])->filtered($filters)
            ->orderByDesc('expense_date')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int|string $idOrNo, User $by): Expense
    {
        Gate::forUser($by)->authorize('expense.view');
        $column = str_starts_with((string) $idOrNo, 'EXP-') ? 'expense_no' : 'id';
        abort_if($column === 'id' && ! ctype_digit((string) $idOrNo), 404);

        return Expense::with(['category', 'account', 'creator:id,name', 'voider:id,name'])->where($column, $idOrNo)->firstOrFail();
    }

    private function byToken(?string $token): ?ExpenseResult
    {
        $e = $token ? Expense::where('idempotency_token', $token)->first() : null;
        if (! $e) {
            return null;
        }
        $w = $this->warnings($e->account_id, '0', $e->expense_date->toDateString()); // already deducted: low only if negative

        return new ExpenseResult($e, $w['low_balance'], $w['old_date']);
    }

    private function assertLinkFree(?ExpenseLink $link, string $date): void
    {
        // Voided rows count too: delivery_id is unique in the table.
        if ($link?->deliveryId && Expense::where('delivery_id', $link->deliveryId)->exists()) {
            throw new ExpenseRuleException('expenses.errors.delivery_linked');
        }
        if ($link?->recurringExpenseId) {
            $month = Carbon::parse($date);
            $paid = Expense::where('recurring_expense_id', $link->recurringExpenseId)->where('status', 'active')
                ->whereDate('expense_date', '>=', $month->copy()->startOfMonth()->toDateString())
                ->whereDate('expense_date', '<=', $month->copy()->endOfMonth()->toDateString())
                ->exists();
            if ($paid) {
                throw new ExpenseRuleException('expenses.errors.recurring_paid_this_month');
            }
        }
    }

    /** @return array{expense_category_id:int, account_id:int, amount:string, expense_date:string, note:?string} */
    private function validated(ExpenseData $d): array
    {
        $amount = trim($d->amount);
        $note = trim((string) $d->note);
        $err = [];
        if (! ExpenseCategory::where('is_active', true)->whereKey($d->categoryId)->exists()) {
            $err['categoryId'] = __('expenses.errors.category_inactive');
        }
        if (! Account::where('is_active', true)->whereKey($d->accountId)->exists()) {
            $err['accountId'] = __('expenses.errors.account_inactive');
        }
        if (! preg_match(self::AMOUNT, $amount) || bccomp($amount, '0', 2) <= 0) {
            $err['amount'] = __('expenses.errors.amount_invalid');
        }
        if (Validator::make(['date' => $d->date], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            $err['date'] = __('expenses.errors.date_invalid');
        } elseif ($d->date > today()->toDateString()) {
            $err['date'] = __('expenses.errors.date_future');
        }
        if (mb_strlen($note) > 255) {
            $err['note'] = __('expenses.errors.note_too_long');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return [
            'expense_category_id' => $d->categoryId, 'account_id' => $d->accountId, 'amount' => bcadd($amount, '0', 2),
            'expense_date' => $d->date, 'note' => $note === '' ? null : $note,
        ];
    }
}
