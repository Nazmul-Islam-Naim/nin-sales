<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Read-only queries for the Activity Log and Login History pages. */
class AuditQuery
{
    /** @param array{user_id?:mixed,from?:?string,to?:?string,action?:?string,entity_type?:?string,entity_id?:mixed,q?:?string} $filters */
    public function activity(array $filters, int $perPage = 100): LengthAwarePaginator
    {
        $q = $this->readable()->with('user');
        $this->when($filters, 'user_id', fn ($v) => $q->where('user_id', (int) $v));
        $this->when($filters, 'entity_type', fn ($v) => $q->where('entity_type', $v));
        $this->when($filters, 'entity_id', fn ($v) => $q->where('entity_id', (int) $v));
        $this->when($filters, 'action', fn ($v) => str_ends_with($v, '.*')
            ? $q->whereRaw("action LIKE ? ESCAPE '!'", [$this->like(substr($v, 0, -1)).'%'])
            : $q->where('action', $v));
        $this->when($filters, 'q', fn ($v) => $q->whereRaw("reason LIKE ? ESCAPE '!'", ['%'.$this->like(trim($v)).'%']));
        $this->range($q, $filters);

        return $q->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    /** @param array{result?:?string,event?:?string,user_id?:mixed,from?:?string,to?:?string,ip?:?string} $filters */
    public function logins(array $filters, int $perPage = 100): LengthAwarePaginator
    {
        $q = LoginLog::with('user');
        $this->when($filters, 'result', fn ($v) => match ($v) {
            'success' => $q->where('success', true),
            'failure' => $q->where('success', false),
            default => $q->where('failure_reason', $v),
        });
        $this->when($filters, 'event', fn ($v) => $q->where('event', $v));
        $this->when($filters, 'user_id', fn ($v) => $q->where('user_id', (int) $v));
        $this->when($filters, 'ip', fn ($v) => $q->where('ip_address', trim($v)));
        $this->range($q, $filters);

        return $q->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    /** @return Collection<int, User> id and name only */
    public function users(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }

    /** @return list<string> */
    public function entityTypes(): array
    {
        return $this->readable()->distinct()->orderBy('entity_type')->pluck('entity_type')->all();
    }

    /** Salary entries carry names and amounts, so only readers with salary.view get them (spec 022, item 10). */
    private function readable(): Builder
    {
        return AuditLog::query()->unless(Gate::allows('salary.view'), fn (Builder $q) => $q->where('action', 'not like', 'salary.%'));
    }

    private function when(array $filters, string $key, callable $apply): void
    {
        $v = $filters[$key] ?? null;
        if ($v !== null && $v !== '') {
            $apply($v);
        }
    }

    /** from / to are Y-m-d in the app timezone; `to` runs to the end of that day. */
    private function range(Builder $q, array $filters): void
    {
        $tz = config('app.timezone');
        $this->when($filters, 'from', fn ($v) => $q->where('created_at', '>=', Carbon::parse($v, $tz)->startOfDay()));
        $this->when($filters, 'to', fn ($v) => $q->where('created_at', '<=', Carbon::parse($v, $tz)->endOfDay()));
    }

    private function like(string $s): string
    {
        return preg_replace('/[%_!]/', '!$0', $s); // paired with ESCAPE '!' (works on MySQL and SQLite)
    }
}
