<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Insert-only, permanent. Updates and deletes are blocked. */
class LoginLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->created_at ??= now());
        static::updating(fn () => throw new LogicException('login_logs is insert-only'));
        static::deleting(fn () => throw new LogicException('login_logs is insert-only'));
    }
}
