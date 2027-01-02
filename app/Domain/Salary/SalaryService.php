<?php

namespace App\Domain\Salary;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Invoices\NumberAllocator;
use App\Models\Account;
use App\Models\SalaryPayment;
use App\Models\Staff;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * salary = cash paid after any advance is taken back, advance = paid early, bonus = extra: all three leave an account.
 * deduction = the advance taken back, information only: no account, no money, no cost.
 * No update or delete method exists on purpose.
 */
class SalaryService
{
    public const TYPES = ['salary', 'advance', 'bonus', 'deduction'];

    public function __construct(private AuditService $audit, private AccountBalance $balance) {}

    public function pay(SalaryData $d, User $by): SalaryResult
    {
        Gate::forUser($by)->authorize('salary.pay');
        if ($existing = $this->byToken($d->token)) {
            return $existing; // double submit
        }
        $v = $this->validated($d);

        try {
            return DB::transaction(function () use ($v, $d, $by) {
                $no = sprintf('SAL-%06d', NumberAllocator::next('salary'));
                $warnings = $this->warnings($v['staff_id'], $v['type'], $v['for_month'], $v['amount'], $v['account_id']); // before the insert
                $values = ['entry_no' => $no] + $v;
                $payment = SalaryPayment::create($values + ['status' => 'active', 'created_by' => $by->id, 'idempotency_token' => $d->token ?: null]);
                $this->audit->record(AuditAction::SALARY_PAID, $payment, [], $values);

                return new SalaryResult($payment, $warnings['low_balance'], $warnings['second_salary']);
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->byToken($d->token) ?? throw $e; // lost the race to a parallel click
        }
    }

    public function reverse(SalaryPayment $payment, string $reason, User $by): SalaryPayment
    {
        Gate::forUser($by)->authorize('salary.pay');
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => $reason === '' ? __('salary.errors.reason_required') : __('salary.errors.too_long', ['max' => Numeric::format(255)])]);
        }

        return DB::transaction(function () use ($payment, $reason, $by) {
            $fresh = SalaryPayment::lockForUpdate()->findOrFail($payment->id);
            if ($fresh->status === 'reversed') {
                throw new SalaryRuleException('salary.errors.already_reversed');
            }
            $fresh->update(['status' => 'reversed', 'reversed_by' => $by->id, 'reversed_at' => now(), 'reverse_reason' => $reason]);
            $this->audit->record(AuditAction::SALARY_REVERSED, $fresh, ['status' => 'active'], ['status' => 'reversed'], $reason);

            return $fresh;
        });
    }

    /**
     * For the live notice too: never throws on half-typed input.
     *
     * @return array{low_balance: bool, second_salary: bool, balance: ?string}
     */
    public function warnings(?int $staffId, string $type, string $month, string $amount, ?int $accountId): array
    {
        $balance = $accountId && $type !== 'deduction' ? ($this->balance->for([$accountId])[$accountId]['balance'] ?? null) : null;

        return [
            'low_balance' => $balance !== null && preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) === 1 && bccomp((string) $balance, $amount, 2) < 0,
            'second_salary' => $type === 'salary' && $staffId !== null
                && SalaryPayment::where('staff_id', $staffId)->where('for_month', $month)->where('type', 'salary')->where('status', 'active')->exists(),
            'balance' => $balance,
        ];
    }

    private function byToken(?string $token): ?SalaryResult
    {
        $payment = $token ? SalaryPayment::where('idempotency_token', $token)->first() : null;

        return $payment ? new SalaryResult($payment, false, false) : null;
    }

    /** @return array{staff_id: int, type: string, for_month: string, amount: string, account_id: ?int, paid_on: string, note: ?string} */
    private function validated(SalaryData $d): array
    {
        $amount = trim($d->amount);
        $note = trim((string) $d->note);
        $err = [];
        if (! Staff::where('is_active', true)->whereKey($d->staffId)->exists()) {
            $err['staffId'] = __('salary.errors.staff_inactive');
        }
        if (! in_array($d->type, self::TYPES, true)) {
            $err['type'] = __('salary.errors.type_invalid');
        }
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $d->month)) {
            $err['month'] = __('salary.errors.month_invalid');
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            $err['amount'] = __('salary.errors.amount_invalid');
        }
        if ($d->type === 'deduction' && $d->accountId !== null) {
            $err['accountId'] = __('salary.errors.deduction_account');
        } elseif ($d->type !== 'deduction' && ! Account::where('is_active', true)->whereKey($d->accountId)->exists()) {
            $err['accountId'] = __('salary.errors.account_inactive');
        }
        if (Validator::make(['d' => $d->paidOn], ['d' => 'required|date_format:Y-m-d'])->fails()) {
            $err['date'] = __('salary.errors.date_invalid');
        } elseif ($d->paidOn > today()->toDateString()) {
            $err['date'] = __('salary.errors.date_future');
        }
        if (mb_strlen($note) > 255) {
            $err['note'] = __('salary.errors.too_long', ['max' => Numeric::format(255)]);
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return [
            'staff_id' => $d->staffId, 'type' => $d->type, 'for_month' => $d->month, 'amount' => bcadd($amount, '0', 2),
            'account_id' => $d->accountId, 'paid_on' => $d->paidOn, 'note' => $note === '' ? null : $note,
        ];
    }
}
