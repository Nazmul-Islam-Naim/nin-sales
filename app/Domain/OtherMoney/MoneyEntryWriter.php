<?php

namespace App\Domain\OtherMoney;

use App\Domain\Invoices\NumberAllocator;
use App\Models\Account;
use App\Models\OtherIncome;
use App\Models\OwnerTransaction;
use App\Models\User;
use App\Support\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The rules both ledgers share: validation, gapless number, audit in the same transaction, void. Permissions are the caller's job. */
class MoneyEntryWriter
{
    public function __construct(private AuditService $audit) {}

    /**
     * @param  array<string, string>  $errors  the caller's own field errors, reported together with the shared ones
     * @return array{account_id: int, amount: string, date: string, note: ?string}
     */
    public function validated(int $accountId, string $amount, string $date, ?string $note, array $errors = []): array
    {
        $amount = trim($amount);
        $note = trim((string) $note);
        if (! Account::where('is_active', true)->whereKey($accountId)->exists()) {
            $errors['accountId'] = __('other_money.errors.account_inactive');
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            $errors['amount'] = __('other_money.errors.amount_invalid');
        }
        if (Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            $errors['date'] = __('other_money.errors.date_invalid');
        } elseif ($date > today()->toDateString()) {
            $errors['date'] = __('other_money.errors.date_future');
        }
        if (mb_strlen($note) > 255) {
            $errors['note'] = __('other_money.errors.note_too_long');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['account_id' => $accountId, 'amount' => bcadd($amount, '0', 2), 'date' => $date, 'note' => $note === '' ? null : $note];
    }

    /**
     * @template T of OtherIncome|OwnerTransaction
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $values
     * @return T
     */
    public function create(string $model, string $numberColumn, string $counter, string $prefix, array $values, ?string $token, string $auditAction, User $by): OtherIncome|OwnerTransaction
    {
        try {
            return DB::transaction(function () use ($model, $numberColumn, $counter, $prefix, $values, $token, $auditAction, $by) {
                $values = [$numberColumn => sprintf('%s-%06d', $prefix, NumberAllocator::next($counter))] + $values;
                $row = $model::create($values + ['status' => 'active', 'created_by' => $by->id, 'idempotency_token' => $token ?: null]);
                $this->audit->record($auditAction, $row, [], $values);

                return $row;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->byToken($model, $token) ?? throw $e; // lost the race to a parallel click
        }
    }

    /** @param class-string<OtherIncome|OwnerTransaction> $model */
    public function byToken(string $model, ?string $token): OtherIncome|OwnerTransaction|null
    {
        return $token ? $model::where('idempotency_token', $token)->first() : null;
    }

    public function void(OtherIncome|OwnerTransaction $row, string $reason, string $auditAction, User $by): OtherIncome|OwnerTransaction
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('other_money.errors.'.($reason === '' ? 'reason_required' : 'reason_too_long'))]);
        }

        return DB::transaction(function () use ($row, $reason, $auditAction, $by) {
            $fresh = $row::lockForUpdate()->findOrFail($row->id);
            if ($fresh->status === 'void') {
                throw new OtherMoneyRuleException('other_money.errors.already_void');
            }
            $fresh->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);
            $this->audit->record($auditAction, $fresh, ['status' => 'active'], ['status' => 'void', 'account_id' => $fresh->account_id, 'amount' => (string) $fresh->amount], $reason);

            return $fresh;
        });
    }
}
