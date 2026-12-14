<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permanent, insert-only history. Written only by App\Support\AuditService. */
class AuditLog extends Model
{
    use InsertOnly;

    public $timestamps = false;

    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->created_at ??= now());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Attribute<list<array{field:string,old:mixed,new:mixed}>, never> */
    protected function changes(): Attribute
    {
        return Attribute::get(function () {
            $old = $this->old_values ?? [];
            $new = $this->new_values ?? [];
            $rows = [];
            foreach (array_keys($old + $new) as $field) {
                $o = $old[$field] ?? null;
                $n = $new[$field] ?? null;
                if ($o !== $n) {
                    $rows[] = ['field' => (string) $field, 'old' => $o, 'new' => $n];
                }
            }

            return $rows;
        });
    }
}
