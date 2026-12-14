<?php

namespace App\Support;

use App\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class AuditService
{
    /**
     * Insert one audit row. Must run inside the business transaction so a failed insert rolls the action back.
     *
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('AuditService::record must be called inside a DB transaction.');
        }

        [$old, $new] = $this->diff($before, $after);
        $type = $subject ? $this->entityType($subject) : 'system';

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $subject?->getKey(),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Run $work and record in one transaction. $subject / $after may be closures taking $work's result.
     *
     * @param  Model|Closure(mixed):?Model|null  $subject
     * @param  array<string,mixed>|Closure(mixed):array<string,mixed>  $after
     */
    public function within(callable $work, string $action, Model|Closure|null $subject = null, array $before = [], array|Closure $after = [], ?string $reason = null): mixed
    {
        return DB::transaction(function () use ($work, $action, $subject, $before, $after, $reason) {
            $result = $work();
            $this->record(
                $action,
                $subject instanceof Closure ? $subject($result) : $subject,
                $before,
                $after instanceof Closure ? $after($result) : $after,
                $reason,
            );

            return $result;
        });
    }

    /** @return array{0: array<string,mixed>, 1: array<string,mixed>} changed keys only, secrets removed */
    private function diff(array $before, array $after): array
    {
        $before = $this->scrub($before);
        $after = $this->scrub($after);
        $old = $new = [];
        foreach (array_keys($before + $after) as $k) {
            if (array_key_exists($k, $before) && array_key_exists($k, $after) && $before[$k] === $after[$k]) {
                continue;
            }
            array_key_exists($k, $before) && $old[$k] = $before[$k];
            array_key_exists($k, $after) && $new[$k] = $after[$k];
        }

        return [$old, $new];
    }

    /** Drops password / remember_token / *token* / *password* keys at any depth. */
    private function scrub(array $values): array
    {
        $clean = [];
        foreach ($values as $k => $v) {
            if (is_string($k) && Str::contains(strtolower($k), ['password', 'token'])) {
                continue;
            }
            $clean[$k] = is_array($v) ? $this->scrub($v) : $v;
        }

        return $clean;
    }

    private function entityType(Model $m): string
    {
        $alias = Relation::getMorphAlias($m::class);

        return $alias === $m::class ? Str::snake(class_basename($m)) : $alias;
    }
}
