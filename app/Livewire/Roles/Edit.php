<?php

namespace App\Livewire\Roles;

// contract: 003-dynamic-roles-permissions v1

use App\Domain\Roles\RoleService;
use App\Support\Permissions;
use DomainException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Edit extends Component
{
    public ?int $roleId = null;

    public string $name = '';

    /** @var array<int, string> checked permission keys */
    public array $selected = [];

    public string $search = '';

    public bool $readonly = false;

    public function mount(mixed $role = null): void
    {
        $this->authorize('role.manage');
        $this->roleId = $role === null ? null : (int) (is_object($role) ? $role->getKey() : $role);
        if ($this->roleId !== null) {
            $r = app(RoleService::class)->find($this->roleId);
            $this->name = $r->name;
            $this->selected = array_values($r->permission_keys);
            // ponytail: Admin detected by system flag + name; contract has no is_admin flag
            $this->readonly = $r->is_system && $r->name === 'Admin';
        }
    }

    public function selectModule(string $module): void
    {
        $this->authorize('role.manage');
        if ($this->readonly) {
            return;
        }
        $keys = Permissions::catalogue()->get($module, collect())->pluck('key')->all();
        $this->selected = array_values(array_unique([...$this->selected, ...$keys]));
    }

    public function clearModule(string $module): void
    {
        $this->authorize('role.manage');
        if ($this->readonly) {
            return;
        }
        $keys = Permissions::catalogue()->get($module, collect())->pluck('key')->all();
        $this->selected = array_values(array_diff($this->selected, $keys));
    }

    public function save(RoleService $roles): void
    {
        $this->authorize('role.manage');
        if ($this->readonly) {
            abort(403);
        }
        $all = Permissions::catalogue()->flatten(1)->pluck('key')->all();
        $keys = array_values(array_intersect($this->selected, $all));
        try {
            if ($this->roleId === null) {
                $role = $roles->create($this->name, $keys);
                $this->roleId = $role->id;
            } else {
                $role = $roles->find($this->roleId);
                if ($role->name !== $this->name) {
                    $role = $roles->rename($role, $this->name);
                }
                $roles->syncPermissions($role, $keys);
            }
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (DomainException) {
            $this->readonly = true;
            $this->addError('name', __('roles.admin_readonly'));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('roles.saved'));
    }

    public function render(): View
    {
        $q = mb_strtolower(trim($this->search));
        $loc = app()->getLocale() === 'bn' ? 'label_bn' : 'label_en';
        $groups = Permissions::catalogue()->map(function ($items) use ($q) {
            return collect($items)->map(fn ($p) => (array) $p)->filter(fn ($p) => $q === '' || str_contains(mb_strtolower($p['key'].' '.$p['label_bn'].' '.$p['label_en']), $q));
        })->filter(fn ($items) => $items->isNotEmpty());

        return view('livewire.roles.edit', ['groups' => $groups, 'loc' => $loc]);
    }
}
