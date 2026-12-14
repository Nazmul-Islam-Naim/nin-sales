<?php

namespace App\Livewire\Audit;

// contract: 005-audit-log v1

use Livewire\WithPagination;

/** Shared by Activity and Logins: pagination reset, clean filter values, reset button. Read-only pages. */
trait Filters
{
    use WithPagination;

    public function updated(string $name): void
    {
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->authorize('audit.view');
        $this->reset($this->filterNames);
        $this->resetPage();
    }

    /** Only well-formed values reach AuditQuery; empty ones are dropped. */
    protected function clean(): array
    {
        $out = [];
        foreach ($this->filterNames as $n) {
            $v = trim((string) $this->{$n});
            if ($v === '' || (in_array($n, ['from', 'to'], true) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v))
                || (in_array($n, ['user_id', 'entity_id'], true) && ! ctype_digit($v))) {
                continue;
            }
            $out[$n] = $v;
        }

        return $out;
    }
}
