<?php

namespace App\Domain\CashBook;

use App\Domain\Accounts\AccountBalance;
use App\Models\Account;
use App\Models\CashCount;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** One count per account per day, permanent. Real differences are fixed with a normal expense, income or owner entry. */
class CashCountService
{
    public function __construct(private AuditService $audit, private AccountBalance $balance) {}

    public function record(int $accountId, string $date, string $counted, ?string $note, User $by): CashCount
    {
        Gate::forUser($by)->authorize('account.cash_count');
        $counted = trim($counted);
        $note = trim((string) $note);
        $err = [];
        if (! Account::where('is_active', true)->whereKey($accountId)->exists()) {
            $err['accountId'] = __('cash_book.errors.account_inactive');
        }
        if (Validator::make(['d' => $date], ['d' => 'required|date_format:Y-m-d'])->fails()) {
            $err['date'] = __('cash_book.errors.date_invalid');
        } elseif ($date > today()->toDateString()) {
            $err['date'] = __('cash_book.errors.date_future');
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $counted)) {
            $err['counted'] = __('cash_book.errors.counted_invalid');
        }
        if (mb_strlen($note) > 255) {
            $err['note'] = __('cash_book.errors.note_too_long');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        try {
            return DB::transaction(function () use ($accountId, $date, $counted, $note, $by) {
                if (CashCount::where('account_id', $accountId)->whereDate('count_date', $date)->exists()) {
                    throw new CashCountException('cash_book.errors.already_counted');
                }
                $system = $this->systemBalance($accountId, $date);
                $difference = bcsub($counted, $system, 2);
                if (bccomp($difference, '0', 2) !== 0 && $note === '') {
                    throw ValidationException::withMessages(['note' => __('cash_book.errors.note_required')]);
                }
                $count = CashCount::create([
                    'account_id' => $accountId, 'count_date' => $date, 'system_balance' => $system, 'counted_balance' => bcadd($counted, '0', 2),
                    'difference' => $difference, 'note' => $note === '' ? null : $note, 'created_by' => $by->id,
                ]);
                if (bccomp($difference, '0', 2) !== 0) {
                    $this->audit->record(AuditAction::CASH_DIFFERENCE, $count, [], ['account_id' => $accountId, 'date' => $date, 'system' => $system, 'counted' => bcadd($counted, '0', 2), 'difference' => $difference], $note);
                }

                return $count;
            });
        } catch (UniqueConstraintViolationException) {
            throw new CashCountException('cash_book.errors.already_counted'); // lost the race to a parallel save
        }
    }

    /** Balance at the end of that day. */
    public function systemBalance(int $accountId, string $date): string
    {
        return $this->balance->for([$accountId], Carbon::parse($date))[$accountId]['balance'];
    }

    /** filters: account_id, from, to. */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('account.cash_count');

        return CashCount::with(['account', 'user:id,name'])
            ->when(! empty($filters['account_id']), fn ($q) => $q->where('account_id', $filters['account_id']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('count_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('count_date', '<=', $filters['to']))
            ->orderByDesc('count_date')->orderByDesc('id')->paginate($perPage);
    }
}
