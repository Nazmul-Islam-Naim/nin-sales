<?php

namespace App\Domain\Suppliers;

use App\Domain\Retailers\RetailerService;
use App\Models\Cheque;
use App\Models\Supplier;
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
use Illuminate\Validation\ValidationException;

class SupplierService
{
    private const FIELDS = ['name', 'contact_person', 'phone', 'address', 'opening_due', 'opening_date', 'is_active'];

    public function __construct(private AuditService $audit, private SupplierBalance $balance, private SupplierBalanceSourceRegistry $sources) {}

    /** $code is given by the import only (spec 026); everyone else gets the next number. */
    public function create(array $data, User $by, ?string $code = null): Supplier
    {
        $this->authorize($by);
        $d = $this->validated($data + ['opening_due' => '0', 'is_active' => true]);

        return DB::transaction(function () use ($d, $code) {
            $s = Supplier::create($d + ['code' => $code ?? $this->nextCode()]);
            $this->audit->record(AuditAction::SUPPLIER_CREATED, $s, [], $d + ['code' => $s->code]);

            return $s;
        });
    }

    public function update(Supplier $s, array $data, ?string $openingDueReason, User $by): Supplier
    {
        $this->authorize($by);
        $before = $this->snapshot($s);
        $d = $this->validated(array_merge($before, $data), $s->id);

        $dueChanged = bccomp($d['opening_due'], $before['opening_due'], 2) !== 0;
        $reason = trim((string) $openingDueReason);
        if ($dueChanged && $reason === '') {
            throw ValidationException::withMessages(['opening_due_reason' => __('suppliers.errors.reason_required')]);
        }

        return DB::transaction(function () use ($s, $d, $before, $dueChanged, $reason) {
            $s->update($d);
            $plain = fn (array $a) => array_diff_key($a, ['opening_due' => 1]);
            if ($plain($d) != $plain($before)) {
                $this->audit->record(AuditAction::SUPPLIER_UPDATED, $s, $plain($before), $plain($d));
            }
            if ($dueChanged) {
                $this->audit->record(AuditAction::OPENING_DUE_CHANGED, $s, ['opening_due' => $before['opening_due']], ['opening_due' => $d['opening_due']], $reason);
            }

            return $s;
        });
    }

    public function setActive(Supplier $s, bool $active, User $by): void
    {
        $this->authorize($by);
        DB::transaction(function () use ($s, $active) {
            $s->update(['is_active' => $active]);
            $this->audit->record($active ? AuditAction::SUPPLIER_REACTIVATED : AuditAction::SUPPLIER_DEACTIVATED, $s, ['is_active' => ! $active], ['is_active' => $active]);
        });
    }

    public function delete(Supplier $s, User $by): void
    {
        $this->authorize($by);
        foreach ($this->sources->all() as $src) {
            if ($src->hasActivity($s->id)) {
                throw new SupplierRuleException('suppliers.errors.has_activity');
            }
        }
        if (Cheque::where('supplier_id', $s->id)->where('status', 'pending')->exists()) {
            throw new SupplierRuleException('suppliers.errors.has_activity');
        }
        DB::transaction(function () use ($s) {
            $s->delete();
            $this->audit->record(AuditAction::SUPPLIER_DELETED, $s, ['code' => $s->code, 'name' => $s->name]);
        });
    }

    /** Warning only: a live supplier whose name matches after dropping spaces and case, but not exactly. */
    public function similarHint(string $name, ?int $ignoreId = null): ?Supplier
    {
        $exact = $this->exactKey($name);
        $loose = $this->looseKey($name);
        if ($loose === '') {
            return null;
        }

        // ponytail: scans names in PHP; fine for hundreds of suppliers, add a normalised column if it grows.
        return Supplier::query()->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get(['id', 'name', 'code'])
            ->first(fn ($x) => $this->looseKey($x->name) === $loose && $this->exactKey($x->name) !== $exact);
    }

    public function find(int $id): Supplier
    {
        return Supplier::findOrFail($id);
    }

    /** Each item carries `->balance` (SupplierBalance::for once for the page, or for all matches when filtering/sorting by due). */
    public function search(array $filters, int $perPage = 50): Paginated
    {
        $term = trim((string) ($filters['q'] ?? ''));
        $q = Supplier::query()
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->when(isset($filters['active']) && $filters['active'] !== '', fn ($q) => $q->where('is_active', (bool) $filters['active']));

        $dir = strtolower((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $sort = in_array($filters['sort'] ?? 'code', ['due', 'code', 'name'], true) ? ($filters['sort'] ?? 'code') : 'code';
        $hasDue = ! empty($filters['has_due']);

        if (! $hasDue && $sort !== 'due') {
            $p = $q->orderBy($sort, $dir)->orderBy('id')->paginate($perPage);
            $bal = $this->balance->for($p->getCollection()->pluck('id')->all());
            $p->getCollection()->each(fn ($s) => $s->balance = $bal[$s->id]);

            return $p;
        }

        // Due is computed, so filter/sort in memory over all matches (still one query per source).
        // ponytail: hundreds of suppliers only; push into SQL with a cached due column if it grows.
        $all = $q->orderBy('code')->get();
        $bal = $this->balance->for($all->pluck('id')->all());
        $all->each(fn ($s) => $s->balance = $bal[$s->id]);
        $all = $all->filter(fn ($s) => ! $hasDue || bccomp($s->balance['due'], '0', 2) > 0);
        if ($sort === 'due') {
            $all = $all->sort(fn ($a, $b) => (bccomp($a->balance['due'], $b->balance['due'], 2) ?: $a->id <=> $b->id) * ($dir === 'desc' ? -1 : 1));
        } else {
            $all = $all->sortBy($sort, SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc');
        }
        $page = Paginator::resolveCurrentPage();

        return new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
    }

    /** Active, non-deleted suppliers only. */
    public function picker(string $term, int $limit = 20): Collection
    {
        $like = '%'.addcslashes(trim($term), '\\%_').'%';

        return Supplier::query()->where('is_active', true)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('code', 'like', $like))
            ->orderBy('name')->limit($limit)->get(['id', 'code', 'name', 'contact_person', 'phone']);
    }

    public static function normalizePhone(string $raw): string
    {
        return RetailerService::normalizePhone($raw);
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('supplier.update');
    }

    private function snapshot(Supplier $s): array
    {
        $a = $s->only(self::FIELDS);
        $a['opening_date'] = $a['opening_date']?->format('Y-m-d');
        $a['opening_due'] = bcadd((string) $a['opening_due'], '0', 2);

        return $a;
    }

    /** @return array<string, mixed> clean, normalised fields */
    private function validated(array $data, ?int $ignoreId = null): array
    {
        $d = array_intersect_key($data, array_flip(self::FIELDS)) + array_fill_keys(self::FIELDS, null);
        $d['phone'] = self::normalizePhone((string) $d['phone']);
        foreach (['name', 'contact_person', 'address'] as $k) {
            $d[$k] = ($t = trim((string) $d[$k])) === '' ? null : $t;
        }
        $d['phone'] = $d['phone'] === '' ? null : $d['phone'];
        $d['opening_due'] = ($d['opening_due'] === null || $d['opening_due'] === '') ? '0' : (string) $d['opening_due'];
        $d['is_active'] = $d['is_active'] === null ? true : $d['is_active'];
        if ($d['opening_date'] instanceof CarbonInterface) {
            $d['opening_date'] = $d['opening_date']->format('Y-m-d');
        }
        $d['opening_date'] = $d['opening_date'] ?: null;

        Validator::make($d, [
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'regex:/^01\d{9}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'opening_due' => ['required', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/'],
            'opening_date' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['boolean'],
        ])->validate();

        // The unique index covers soft-deleted rows, so look at them too and name the owner.
        $taken = Supplier::withTrashed()->whereRaw('lower(trim(name)) = ?', [$this->exactKey($d['name'])])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->first();
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('suppliers.errors.name_taken', ['name' => $taken->name])]);
        }
        $d['opening_due'] = bcadd($d['opening_due'], '0', 2);
        $d['is_active'] = (bool) $d['is_active'];

        return $d;
    }

    private function exactKey(string $s): string
    {
        return mb_strtolower(trim($s));
    }

    private function looseKey(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $s));
    }

    /** Next S-000001; counter row is locked inside the caller's transaction and never reused. */
    private function nextCode(): string
    {
        if (DB::table('counters')->where('name', 'supplier')->doesntExist()) { // see NumberAllocator: INSERT IGNORE on an existing row invites a deadlock
            DB::table('counters')->upsert(['name' => 'supplier', 'value' => 0], ['name'], ['name']);
        }
        $v = (int) DB::table('counters')->where('name', 'supplier')->lockForUpdate()->value('value');
        do { // an imported code may already hold this number
            $code = sprintf('S-%06d', ++$v);
        } while (Supplier::withTrashed()->where('code', $code)->exists());
        DB::table('counters')->where('name', 'supplier')->update(['value' => $v]);

        return $code;
    }
}
