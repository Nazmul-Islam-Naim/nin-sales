<?php

namespace App\Domain\Audit;

/** Screen URL for an audited record, or null when no screen exists (UI then shows "type #id"). */
class AuditEntityLink
{
    public static function url(string $entityType, ?int $entityId): ?string
    {
        if ($entityId === null) {
            return null;
        }

        return match ($entityType) {
            'role' => "/roles/{$entityId}",
            'user' => "/users/{$entityId}/edit",
            default => null,
        };
    }
}
