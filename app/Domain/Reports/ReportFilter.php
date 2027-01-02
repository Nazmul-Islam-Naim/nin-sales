<?php

namespace App\Domain\Reports;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Checked input of one report run. Built only by Report::filter(). */
final readonly class ReportFilter
{
    /** @param array<string, string> $extra report's own filters, every key present */
    public function __construct(public Period $period, public array $extra, public User $by) {}

    public function get(string $key): string
    {
        return $this->extra[$key];
    }

    public function allows(string $permission): bool
    {
        return Gate::forUser($this->by)->allows($permission);
    }

    /** Link only to pages this user may open. */
    public function url(string $permission, string $url): ?string
    {
        return $this->allows($permission) ? $url : null;
    }
}
