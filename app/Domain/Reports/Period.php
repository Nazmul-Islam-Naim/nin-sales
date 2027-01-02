<?php

namespace App\Domain\Reports;

use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Builder;

/** Calendar days, both ends included. */
final readonly class Period
{
    public function __construct(public string $from, public string $to) {}

    /** today, week (Saturday to Friday), month, last_month; week and month stop at their real end, not at today. */
    public static function preset(string $name): self
    {
        $t = today();

        return match ($name) {
            'week' => new self($t->copy()->startOfWeek(Carbon::SATURDAY)->toDateString(), $t->copy()->startOfWeek(Carbon::SATURDAY)->addDays(6)->toDateString()),
            'month' => new self($t->copy()->startOfMonth()->toDateString(), $t->copy()->endOfMonth()->toDateString()),
            'last_month' => new self($t->copy()->startOfMonth()->subMonth()->toDateString(), $t->copy()->startOfMonth()->subDay()->toDateString()),
            default => new self($t->toDateString(), $t->toDateString()),
        };
    }

    /** Index-friendly for date and datetime columns alike. */
    public function on(Builder $q, string $column): Builder
    {
        return $q->where($column, '>=', $this->from)->where($column, '<', Carbon::parse($this->to)->addDay()->toDateString());
    }

    /** @return list<string> every day, oldest first */
    public function days(): array
    {
        $out = [];
        for ($d = Carbon::parse($this->from), $end = Carbon::parse($this->to); $d->lte($end); $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }
}
