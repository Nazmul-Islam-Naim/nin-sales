<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

class AuditService
{
    /**
     * Record an audit entry. Skeleton only: storage and the same-transaction rule arrive in REQ-005.
     *
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    public function record(string $action, ?Model $subject, array $before, array $after, ?string $reason): void
    {
        //
    }
}
