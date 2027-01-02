<?php

namespace App\Domain\Accounts;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** No update or delete method exists on purpose: a transfer is created, then at most voided. */
class TransferService
{
    public function __construct(private AuditService $audit, private AccountBalance $balance) {}

    /** @return array{transfer: AccountTransfer, warning: ?string} */
    public function create(array $data, User $by): array
    {
        Gate::forUser($by)->authorize('account.transfer');
        $d = $this->validated($data);
        $warning = null;

        $t = DB::transaction(function () use ($d, $by, &$warning) {
            $from = Account::find($d['from_account_id']);
            $to = Account::find($d['to_account_id']);
            foreach (['from_account_id' => $from, 'to_account_id' => $to] as $field => $acc) {
                if (! $acc || ! $acc->is_active) {
                    throw ValidationException::withMessages([$field => __('accounts.errors.inactive_account')]);
                }
            }
            $after = bcsub($this->balance->for([$from->id])[$from->id]['balance'], $d['amount'], 2);
            $warning = bccomp($after, '0', 2) < 0 ? 'accounts.warnings.negative_balance' : null;

            $t = AccountTransfer::create($d + ['transfer_no' => $this->nextNo(), 'status' => 'active', 'created_by' => $by->id]);
            $this->audit->record(AuditAction::TRANSFER_CREATED, $t, [], $d + ['transfer_no' => $t->transfer_no]);

            return $t;
        });

        return ['transfer' => $t, 'warning' => $warning];
    }

    public function void(AccountTransfer $t, string $reason, User $by): AccountTransfer
    {
        Gate::forUser($by)->authorize('account.transfer');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('accounts.errors.void_reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('validation.attributes.reason'), 'max' => Numeric::format(255)])]);
        }

        return DB::transaction(function () use ($t, $reason, $by) {
            $fresh = AccountTransfer::lockForUpdate()->findOrFail($t->id);
            if ($fresh->status === 'void') {
                throw new AccountRuleException('accounts.errors.already_void');
            }
            $fresh->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);
            $this->audit->record(AuditAction::TRANSFER_VOIDED, $fresh, ['status' => 'active'], ['status' => 'void'], $reason);
            $t->setRawAttributes($fresh->getAttributes(), true);

            return $t;
        });
    }

    /** @return array{from: array{balance:string, after:string}, to: array{balance:string, after:string}, would_go_negative: bool} */
    public function preview(int $fromId, int $toId, string $amount): array
    {
        $amt = preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) ? bcadd($amount, '0', 2) : '0.00';
        $b = $this->balance->for([$fromId, $toId]);
        $fb = $b[$fromId]['balance'] ?? '0.00';
        $tb = $b[$toId]['balance'] ?? '0.00';
        $fa = bcsub($fb, $amt, 2);

        return [
            'from' => ['balance' => $fb, 'after' => $fa],
            'to' => ['balance' => $tb, 'after' => bcadd($tb, $amt, 2)],
            'would_go_negative' => bccomp($fa, '0', 2) < 0,
        ];
    }

    /** filters: account_id (from or to), date_from, date_to, status. */
    public function search(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $aid = $filters['account_id'] ?? null;

        return AccountTransfer::with(['from', 'to', 'creator:id,name'])
            ->when($aid, fn ($q) => $q->where(fn ($w) => $w->where('from_account_id', $aid)->orWhere('to_account_id', $aid)))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('transfer_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('transfer_date', '<=', $filters['date_to']))
            ->when(in_array($filters['status'] ?? '', ['active', 'void'], true), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('transfer_date')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int $id): AccountTransfer
    {
        return AccountTransfer::with(['from', 'to', 'creator:id,name', 'voider:id,name'])->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(array $data): array
    {
        $d = array_intersect_key($data, array_flip(['from_account_id', 'to_account_id', 'amount', 'transfer_date', 'note'])) + array_fill_keys(['from_account_id', 'to_account_id', 'amount', 'transfer_date', 'note'], null);
        if ($d['transfer_date'] instanceof CarbonInterface) {
            $d['transfer_date'] = $d['transfer_date']->format('Y-m-d');
        }
        $d['note'] = ($n = trim((string) $d['note'])) === '' ? null : $n;
        $d['amount'] = is_string($d['amount']) || is_int($d['amount']) ? trim((string) $d['amount']) : $d['amount'];

        Validator::make($d, [
            'from_account_id' => ['required', 'integer'],
            'to_account_id' => ['required', 'integer', 'different:from_account_id'],
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/', fn ($a, $v, $fail) => bccomp((string) $v, '0', 2) > 0 ?: $fail(__('validation.gt.numeric', ['attribute' => $a, 'value' => 0]))],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $d['from_account_id'] = (int) $d['from_account_id'];
        $d['to_account_id'] = (int) $d['to_account_id'];
        $d['amount'] = bcadd($d['amount'], '0', 2);

        return $d;
    }

    /** Next TRF-000001; counter row is locked inside the caller's transaction and never reused. */
    private function nextNo(): string
    {
        if (DB::table('counters')->where('name', 'transfer')->doesntExist()) { // see NumberAllocator: INSERT IGNORE on an existing row invites a deadlock
            DB::table('counters')->upsert(['name' => 'transfer', 'value' => 0], ['name'], ['name']);
        }
        $v = DB::table('counters')->where('name', 'transfer')->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('name', 'transfer')->update(['value' => $v]);

        return sprintf('TRF-%06d', $v);
    }
}
