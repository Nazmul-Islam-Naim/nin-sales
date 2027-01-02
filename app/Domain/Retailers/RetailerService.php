<?php

namespace App\Domain\Retailers;

use App\Models\Cheque;
use App\Models\Retailer;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as Paginated;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RetailerService
{
    private const FIELDS = ['shop_name', 'owner_name', 'phone', 'address', 'bin', 'area_id', 'credit_limit', 'opening_due', 'opening_date', 'is_active'];

    public function __construct(private AuditService $audit, private RetailerBalance $balance, private BalanceSourceRegistry $sources) {}

    /** $code is given by the import only (spec 026); everyone else gets the next number. */
    public function create(array $data, User $by, ?string $code = null): Retailer
    {
        $this->authorize($by);
        $d = $this->validated($data + ['credit_limit' => '0', 'opening_due' => '0', 'is_active' => true]);
        if (! Gate::forUser($by)->allows('retailer.credit_limit')) {
            $d['credit_limit'] = '0.00';
        }

        return DB::transaction(function () use ($d, $code) {
            $r = Retailer::create($d + ['code' => $code ?? $this->nextCode()]);
            $this->audit->record(AuditAction::RETAILER_CREATED, $r, [], $d + ['code' => $r->code]);

            return $r;
        });
    }

    public function update(Retailer $r, array $data, ?string $openingDueReason, User $by): Retailer
    {
        $this->authorize($by);
        $before = $this->snapshot($r);
        $d = $this->validated(array_merge($before, $data), $r->id);

        $limitChanged = bccomp($d['credit_limit'], $before['credit_limit'], 2) !== 0;
        if ($limitChanged) {
            Gate::forUser($by)->authorize('retailer.credit_limit'); // forged requests end here
        }
        $dueChanged = bccomp($d['opening_due'], $before['opening_due'], 2) !== 0;
        $reason = trim((string) $openingDueReason);
        if ($dueChanged && $reason === '') {
            throw ValidationException::withMessages(['opening_due_reason' => __('retailers.errors.reason_required')]);
        }

        return DB::transaction(function () use ($r, $d, $before, $limitChanged, $dueChanged, $reason) {
            $r->update($d);
            $plain = fn (array $a) => array_diff_key($a, ['credit_limit' => 1, 'opening_due' => 1]);
            if ($plain($d) != $plain($before)) {
                $this->audit->record(AuditAction::RETAILER_UPDATED, $r, $plain($before), $plain($d));
            }
            if ($limitChanged) {
                $this->audit->record(AuditAction::CREDIT_LIMIT_CHANGED, $r, ['credit_limit' => $before['credit_limit']], ['credit_limit' => $d['credit_limit']]);
            }
            if ($dueChanged) {
                $this->audit->record(AuditAction::OPENING_DUE_CHANGED, $r, ['opening_due' => $before['opening_due']], ['opening_due' => $d['opening_due']], $reason);
            }

            return $r;
        });
    }

    public function setActive(Retailer $r, bool $active, User $by): void
    {
        $this->authorize($by);
        DB::transaction(function () use ($r, $active) {
            $r->update(['is_active' => $active]);
            $this->audit->record($active ? AuditAction::RETAILER_REACTIVATED : AuditAction::RETAILER_DEACTIVATED, $r, ['is_active' => ! $active], ['is_active' => $active]);
        });
    }

    public function delete(Retailer $r, User $by): void
    {
        $this->authorize($by);
        foreach ($this->sources->all() as $s) {
            if ($s->hasActivity($r->id)) {
                throw new RetailerRuleException('retailers.errors.has_activity');
            }
        }
        if (Cheque::where('retailer_id', $r->id)->where('status', 'pending')->exists()) {
            throw new RetailerRuleException('retailers.errors.has_activity');
        }
        DB::transaction(function () use ($r) {
            $r->delete();
            $this->audit->record(AuditAction::RETAILER_DELETED, $r, ['code' => $r->code, 'shop_name' => $r->shop_name]);
        });
    }

    /** Warning only: a live retailer with the same normalised name in the same area. */
    public function duplicateHint(string $shopName, ?int $areaId, ?int $ignoreId = null): ?Retailer
    {
        $key = $this->normName($shopName);
        if ($key === '') {
            return null;
        }
        // ponytail: scans one area's names in PHP; fine for hundreds of shops, add a normalised column if it grows.
        $q = Retailer::query()->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId));
        $areaId ? $q->where('area_id', $areaId) : $q->whereNull('area_id');

        return $q->get(['id', 'shop_name', 'code'])->first(fn ($r) => $this->normName($r->shop_name) === $key);
    }

    public function find(int $id): Retailer
    {
        return Retailer::with('area')->findOrFail($id);
    }

    /** Each item carries `->balance` (RetailerBalance::for once for the page, or for all matches when filtering/sorting by due). */
    public function search(array $filters, int $perPage = 50): Paginated
    {
        $term = trim((string) ($filters['q'] ?? ''));
        $q = Retailer::query()->with('area')
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $q->where(fn ($w) => $w->where('shop_name', 'like', $like)->orWhere('owner_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->when(! empty($filters['area_id']), fn ($q) => $q->where('area_id', $filters['area_id']))
            ->when(isset($filters['active']) && $filters['active'] !== '', fn ($q) => $q->where('is_active', (bool) $filters['active']));

        $dir = strtolower((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $sort = in_array($filters['sort'] ?? 'code', ['due', 'code', 'shop_name'], true) ? ($filters['sort'] ?? 'code') : 'code';
        $hasDue = ! empty($filters['has_due']);
        $over = ! empty($filters['over_limit']);
        $min = $filters['min_due'] ?? null;

        if (! $hasDue && ! $over && $min === null && $sort !== 'due') {
            $p = $q->orderBy($sort, $dir)->orderBy('id')->paginate($perPage);
            $bal = $this->balance->for($p->getCollection()->pluck('id')->all());
            $p->getCollection()->each(fn ($r) => $r->balance = $bal[$r->id]);

            return $p;
        }

        // Due is computed, so filter/sort in memory over all matches (still one query per source).
        // ponytail: hundreds of shops only; push into SQL with a cached due column if it grows.
        $all = $q->orderBy('code')->get();
        $bal = $this->balance->for($all->pluck('id')->all());
        $all->each(fn ($r) => $r->balance = $bal[$r->id]);
        $all = $all->filter(fn ($r) => (! $hasDue || bccomp($r->balance['due'], '0', 2) > 0) && (! $over || $r->balance['over_limit']) && ($min === null || bccomp($r->balance['due'], (string) $min, 2) >= 0));
        if ($sort === 'due') {
            $all = $all->sort(fn ($a, $b) => (bccomp($a->balance['due'], $b->balance['due'], 2) ?: $a->id <=> $b->id) * ($dir === 'desc' ? -1 : 1));
        } else {
            $all = $all->sortBy($sort, SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc');
        }
        $page = Paginator::resolveCurrentPage();

        return new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
    }

    /** Active, non-deleted retailers only. */
    public function picker(string $term, int $limit = 20): Collection
    {
        $like = '%'.addcslashes(trim($term), '\\%_').'%';

        return Retailer::query()->where('is_active', true)
            ->where(fn ($w) => $w->where('shop_name', 'like', $like)->orWhere('owner_name', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('code', 'like', $like))
            ->orderBy('shop_name')->limit($limit)->get(['id', 'code', 'shop_name', 'owner_name', 'phone']);
    }

    /** 01XXXXXXXXX form: Bangla digits to English, separators and +88/880 prefix dropped. Shared with the import (spec 026). */
    public static function normalizePhone(string $raw): string
    {
        $s = strtr($raw, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $s = preg_replace('/\D+/', '', $s);
        if (str_starts_with($s, '880') && strlen($s) === 13) {
            $s = substr($s, 2);
        }

        return $s;
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('retailer.update');
    }

    private function snapshot(Retailer $r): array
    {
        $a = $r->only(self::FIELDS);
        $a['opening_date'] = $a['opening_date']?->format('Y-m-d');
        $a['credit_limit'] = bcadd((string) $a['credit_limit'], '0', 2);
        $a['opening_due'] = bcadd((string) $a['opening_due'], '0', 2);

        return $a;
    }

    /** @return array<string, mixed> clean, normalised fields */
    private function validated(array $data, ?int $ignoreId = null): array
    {
        $d = array_intersect_key($data, array_flip(self::FIELDS)) + array_fill_keys(self::FIELDS, null);
        $d['phone'] = self::normalizePhone((string) $d['phone']);
        foreach (['shop_name', 'owner_name', 'address', 'bin'] as $k) {
            $d[$k] = ($t = trim((string) $d[$k])) === '' ? null : $t;
        }
        foreach (['credit_limit', 'opening_due'] as $k) {
            $d[$k] = ($d[$k] === null || $d[$k] === '') ? '0' : (string) $d[$k];
        }
        $d['area_id'] = $d['area_id'] ?: null;
        $d['is_active'] = $d['is_active'] === null ? true : $d['is_active'];
        if ($d['opening_date'] instanceof CarbonInterface) {
            $d['opening_date'] = $d['opening_date']->format('Y-m-d');
        }
        $d['opening_date'] = $d['opening_date'] ?: null;

        Validator::make($d, [
            'shop_name' => ['required', 'string', 'max:150'],
            'owner_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^01\d{9}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'bin' => ['nullable', 'digits_between:9,13'],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->whereNull('deleted_at')],
            'credit_limit' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'opening_due' => ['required', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/'],
            'opening_date' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['boolean'],
        ])->validate();

        // The unique index covers soft-deleted rows, so look at them too and name the owner.
        $taken = Retailer::withTrashed()->where('phone', $d['phone'])->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->first();
        if ($taken) {
            throw ValidationException::withMessages(['phone' => __('retailers.errors.phone_taken', ['name' => $taken->shop_name])]);
        }
        $d['credit_limit'] = bcadd($d['credit_limit'], '0', 2);
        $d['opening_due'] = bcadd($d['opening_due'], '0', 2);
        $d['is_active'] = (bool) $d['is_active'];

        return $d;
    }

    private function normName(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($s)));
    }

    /** Next R-000001; counter row is locked inside the caller's transaction and never reused. */
    private function nextCode(): string
    {
        if (DB::table('counters')->where('name', 'retailer')->doesntExist()) { // see NumberAllocator: INSERT IGNORE on an existing row invites a deadlock
            DB::table('counters')->upsert(['name' => 'retailer', 'value' => 0], ['name'], ['name']);
        }
        $v = (int) DB::table('counters')->where('name', 'retailer')->lockForUpdate()->value('value');
        do { // an imported code may already hold this number
            $code = sprintf('R-%06d', ++$v);
        } while (Retailer::withTrashed()->where('code', $code)->exists());
        DB::table('counters')->where('name', 'retailer')->update(['value' => $v]);

        return $code;
    }
}
