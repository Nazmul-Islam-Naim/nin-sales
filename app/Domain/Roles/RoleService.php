<?php

namespace App\Domain\Roles;

use App\Models\Permission;
use App\Models\Role;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function __construct(private AuditService $audit) {}

    /** @return Collection<int, object{id:int,name:string,is_system:bool,permissions_count:int,users_count:int}> */
    public function list(): Collection
    {
        return Role::withCount(['permissions', 'users'])->orderByDesc('is_system')->orderBy('name')->get()
            ->map(fn ($r) => (object) $r->only(['id', 'name', 'is_system', 'permissions_count', 'users_count']));
    }

    public function find(int $id): Role
    {
        $role = Role::findOrFail($id);
        $role->setAttribute('permission_keys', $role->permissions()->pluck('key')->sort()->values()->all());

        return $role;
    }

    /** @param list<string> $keys */
    public function create(string $name, array $keys): Role
    {
        $name = $this->validName($name);
        $ids = $this->ids($keys);

        return DB::transaction(function () use ($name, $ids, $keys) {
            $role = Role::create(['name' => $name]);
            $role->permissions()->sync($ids);
            $this->audit->record(AuditAction::ROLE_CREATED, $role, [], ['name' => $name, 'added' => array_values(array_unique($keys))], null);

            return $role;
        });
    }

    public function rename(Role $r, string $name): Role
    {
        if ($r->isAdmin()) {
            throw new DomainException('roles.admin_readonly');
        }
        $name = $this->validName($name, $r->id);

        return DB::transaction(function () use ($r, $name) {
            $before = $r->name;
            $r->update(['name' => $name]);
            $this->audit->record(AuditAction::ROLE_RENAMED, $r, ['name' => $before], ['name' => $name], null);

            return $r;
        });
    }

    /** @param list<string> $keys */
    public function syncPermissions(Role $r, array $keys): Role
    {
        if ($r->isAdmin()) {
            throw new DomainException('roles.admin_readonly');
        }
        $ids = $this->ids($keys);

        return DB::transaction(function () use ($r, $ids, $keys) {
            $before = $r->permissions()->pluck('key')->sort()->values()->all();
            $r->permissions()->sync($ids);
            $keys = array_values(array_unique($keys));
            $this->audit->record(AuditAction::ROLE_PERMISSIONS_CHANGED, $r, ['keys' => $before],
                ['added' => array_values(array_diff($keys, $before)), 'removed' => array_values(array_diff($before, $keys))], null);
            Permissions::flush();

            return $r;
        });
    }

    public function delete(Role $r): void
    {
        if ($r->is_system) {
            throw new RoleInUseException('roles.cannot_delete_system');
        }
        if ($r->users()->exists()) {
            throw new RoleInUseException('roles.cannot_delete_in_use');
        }
        DB::transaction(function () use ($r) {
            $r->delete();
            $this->audit->record(AuditAction::ROLE_DELETED, $r, ['name' => $r->name], [], null);
        });
    }

    private function validName(string $name, ?int $ignore = null): string
    {
        $name = trim($name);
        Validator::make(['name' => $name], ['name' => [
            'required', 'string', 'max:60', Rule::unique('roles', 'name')->whereNull('deleted_at')->ignore($ignore),
        ]])->validate();

        return $name;
    }

    /** @return list<int> */
    private function ids(array $keys): array
    {
        $keys = array_values(array_unique($keys));
        $ids = Permission::whereIn('key', $keys)->pluck('id', 'key');
        if ($ids->count() !== count($keys)) {
            throw ValidationException::withMessages(['keys' => 'Unknown permission key: '.implode(', ', array_diff($keys, $ids->keys()->all()))]);
        }

        return $ids->values()->all();
    }
}
