<?php

namespace App\Livewire\Roles;

// contract: 003-dynamic-roles-permissions v1

use App\Domain\Roles\RoleInUseException;
use App\Domain\Roles\RoleService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Index extends Component
{
    public ?int $renamingId = null;

    public string $renameName = '';

    /** @var array<int, string> inline delete errors keyed by role id */
    public array $deleteErrors = [];

    public function mount(): void
    {
        $this->authorize('role.manage');
    }

    public function startRename(int $id, string $name): void
    {
        $this->authorize('role.manage');
        $this->resetErrorBag();
        $this->renamingId = $id;
        $this->renameName = $name;
    }

    public function cancelRename(): void
    {
        $this->renamingId = null;
        $this->resetErrorBag();
    }

    public function rename(RoleService $roles): void
    {
        $this->authorize('role.manage');
        abort_if($this->renamingId === null, 422);
        try {
            $roles->rename($roles->find($this->renamingId), $this->renameName);
        } catch (ValidationException $e) {
            $this->addError('renameName', $e->validator->errors()->first());

            return;
        }
        $this->renamingId = null;
        $this->dispatch('toast', type: 'ok', message: __('roles.renamed'));
    }

    public function delete(int $id, RoleService $roles): void
    {
        $this->authorize('role.manage');
        $this->deleteErrors = [];
        try {
            $roles->delete($roles->find($id));
        } catch (RoleInUseException $e) {
            $this->deleteErrors[$id] = __($e->getMessage());

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('roles.deleted'));
    }

    public function render(RoleService $roles): View
    {
        return view('livewire.roles.index', ['roles' => $roles->list()]);
    }
}
