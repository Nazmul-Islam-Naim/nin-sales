<?php

namespace App\Models;

use App\Domain\Auth\Identifier;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'email', 'phone', 'password', 'language', 'density', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $v) => $v === null || $v === '' ? null : (Identifier::phone($v) ?? trim($v)));
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $v) => $v === null || trim($v) === '' ? null : mb_strtolower(trim($v)));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role')->whereNull('roles.deleted_at');
    }

    public function hasPermission(string $key): bool
    {
        return Permissions::allows($this, $key);
    }
}
