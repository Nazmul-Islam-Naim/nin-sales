<?php

namespace App\Domain\Accounts;

use App\Models\Account;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AccountService
{
    private const FIELDS = ['name', 'bank_name', 'account_no', 'opening_balance', 'opening_date', 'is_active'];

    public function __construct(private AuditService $audit, private AccountBalance $balance, private AccountBalanceSourceRegistry $sources) {}

    /** Bank and mobile accounts; the single Cash account comes from the migration. */
    public function create(array $data, User $by): Account
    {
        $this->authorize($by);
        $type = $data['type'] ?? 'bank';
        if (! in_array($type, ['bank', 'mobile'], true)) {
            throw ValidationException::withMessages(['type' => __('validation.in', ['attribute' => 'type'])]);
        }
        $d = $this->validated($data + ['opening_balance' => '0', 'is_active' => true]);

        return DB::transaction(function () use ($d, $type) {
            $a = Account::create($d + ['type' => $type]);
            $this->audit->record(AuditAction::ACCOUNT_CREATED, $a, [], $d + ['type' => $type]);

            return $a;
        });
    }

    /** type and is_default never change here. */
    public function update(Account $a, array $data, ?string $openingReason, User $by): Account
    {
        $this->authorize($by);
        $before = $this->snapshot($a);
        $d = $this->validated(array_merge($before, $data), $a->id);

        $openingChanged = bccomp($d['opening_balance'], $before['opening_balance'], 2) !== 0 || $d['opening_date'] !== $before['opening_date'];
        $reason = trim((string) $openingReason);
        if ($openingChanged && $reason === '' && $this->hasActivity($a->id)) {
            throw ValidationException::withMessages(['opening_reason' => __('accounts.errors.reason_required')]);
        }
        if (! $d['is_active'] && $a->is_default) {
            throw new AccountRuleException('accounts.errors.cash_protected');
        }

        return DB::transaction(function () use ($a, $d, $before, $openingChanged, $reason) {
            $a->update($d);
            $activeChanged = $d['is_active'] !== $before['is_active'];
            if ($d != $before) {
                $this->audit->record(AuditAction::ACCOUNT_UPDATED, $a, $before, $d, $openingChanged && $reason !== '' ? $reason : null);
            }
            if ($activeChanged) {
                $this->audit->record($d['is_active'] ? AuditAction::ACCOUNT_REACTIVATED : AuditAction::ACCOUNT_DEACTIVATED, $a, ['is_active' => $before['is_active']], ['is_active' => $d['is_active']]);
            }

            return $a;
        });
    }

    /** A non-zero balance is allowed; the UI warns. */
    public function setActive(Account $a, bool $active, User $by): void
    {
        $this->authorize($by);
        if (! $active && ($a->is_default || $a->type === 'cash')) {
            throw new AccountRuleException('accounts.errors.cash_protected');
        }
        DB::transaction(function () use ($a, $active) {
            $a->update(['is_active' => $active]);
            $this->audit->record($active ? AuditAction::ACCOUNT_REACTIVATED : AuditAction::ACCOUNT_DEACTIVATED, $a, ['is_active' => ! $active], ['is_active' => $active]);
        });
    }

    public function delete(Account $a, User $by): void
    {
        $this->authorize($by);
        if ($a->is_default || $a->type === 'cash') {
            throw new AccountRuleException('accounts.errors.cash_protected');
        }
        if ($this->hasActivity($a->id)) {
            throw new AccountRuleException('accounts.errors.has_activity');
        }
        DB::transaction(function () use ($a) {
            $a->delete();
            $this->audit->record(AuditAction::ACCOUNT_DELETED, $a, ['name' => $a->name, 'type' => $a->type]);
        });
    }

    public function find(int $id): Account
    {
        return Account::findOrFail($id);
    }

    /** Each item carries ->balance (one AccountBalance::for call). filters: active (null|bool), type. */
    public function list(array $filters = []): Collection
    {
        $all = Account::query()
            ->when(isset($filters['active']) && $filters['active'] !== '', fn ($q) => $q->where('is_active', (bool) $filters['active']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->orderByDesc('is_default')->orderBy('name')->get();
        $bal = $this->balance->for($all->pluck('id')->all());
        $all->each(fn ($a) => $a->balance = $bal[$a->id]);

        return $all;
    }

    /** Active, non-deleted only. */
    public function picker(?string $type = null): Collection
    {
        return Account::query()->where('is_active', true)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'type', 'bank_name', 'account_no']);
    }

    /** @return array{opening:string, rows:list<array{entry:CashEntry, running:string}>, closing:string} void entries are skipped */
    public function history(Account $a, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $all = [];
        foreach ($this->sources->all() as $src) {
            foreach ($src->entries([$a->id], Carbon::create(1970, 1, 1), $to) as $e) {
                if (! $e->isVoid) {
                    $all[] = $e;
                }
            }
        }
        usort($all, fn (CashEntry $x, CashEntry $y) => [$x->date, $x->createdAt] <=> [$y->date, $y->createdAt]);

        $running = bcadd((string) $a->opening_balance, '0', 2);
        $opening = null;
        $rows = [];
        foreach ($all as $e) {
            if ($opening === null && $e->date->gte($from)) {
                $opening = $running;
            }
            $running = bcsub(bcadd($running, $e->in, 2), $e->out, 2);
            if ($e->date->gte($from)) {
                $rows[] = ['entry' => $e, 'running' => $running];
            }
        }

        return ['opening' => $opening ?? $running, 'rows' => $rows, 'closing' => $running];
    }

    private function hasActivity(int $id): bool
    {
        foreach ($this->sources->all() as $s) {
            if ($s->hasActivity($id)) {
                return true;
            }
        }

        return false;
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('account.manage');
    }

    private function snapshot(Account $a): array
    {
        $s = $a->only(self::FIELDS);
        $s['opening_date'] = $s['opening_date']?->format('Y-m-d');
        $s['opening_balance'] = bcadd((string) $s['opening_balance'], '0', 2);

        return $s;
    }

    /** @return array<string, mixed> */
    private function validated(array $data, ?int $ignoreId = null): array
    {
        $d = array_intersect_key($data, array_flip(self::FIELDS)) + array_fill_keys(self::FIELDS, null);
        foreach (['name', 'bank_name', 'account_no'] as $k) {
            $d[$k] = ($t = trim((string) $d[$k])) === '' ? null : $t;
        }
        $d['opening_balance'] = ($d['opening_balance'] === null || $d['opening_balance'] === '') ? '0' : (string) $d['opening_balance'];
        if ($d['opening_date'] instanceof CarbonInterface) {
            $d['opening_date'] = $d['opening_date']->format('Y-m-d');
        }
        $d['opening_date'] = $d['opening_date'] ?: null;
        $d['is_active'] = $d['is_active'] ?? true;

        Validator::make($d, [
            'name' => ['required', 'string', 'max:80'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'account_no' => ['nullable', 'string', 'max:40'],
            'opening_balance' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'opening_date' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['boolean'],
        ])->validate();

        // The unique index covers soft-deleted rows, so look at them too.
        $taken = Account::withTrashed()->whereRaw('lower(trim(name)) = ?', [mb_strtolower($d['name'])])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->first();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('accounts.errors.name_taken', ['name' => $taken->name])]);
        }
        $d['opening_balance'] = bcadd($d['opening_balance'], '0', 2);
        $d['is_active'] = (bool) $d['is_active'];

        return $d;
    }
}
