<?php

namespace App\Livewire\Users;

// contract: 004-user-management v1

use App\Domain\Roles\RoleService;
use App\Domain\Users\UserRuleException;
use App\Domain\Users\UserService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleId = '';

    public string $status = '';

    /** '' | deactivate | reset | temp */
    public string $dialog = '';

    public ?int $targetId = null;

    public string $targetName = '';

    public string $reason = '';

    public string $dialogError = '';

    /** Protected: never in the Livewire snapshot, so it exists only in the response that creates it. */
    protected ?string $tempPassword = null;

    public function mount(): void
    {
        $this->authorize('user.manage');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'roleId', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function open(string $dialog, int $id): void
    {
        $this->authorize('user.manage');
        abort_if($id === auth()->id() && in_array($dialog, ['deactivate', 'reset'], true), 403);
        $this->closeDialog();
        $this->dialog = $dialog;
        $this->targetId = $id;
        $this->targetName = app(UserService::class)->find($id)->name;
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->targetId = null;
        $this->targetName = '';
        $this->reason = '';
        $this->dialogError = '';
        $this->tempPassword = null;
        $this->resetErrorBag();
    }

    public function deactivate(UserService $users): void
    {
        $this->authorize('user.manage');
        abort_if($this->targetId === null, 422);
        try {
            $users->deactivate(auth()->user(), $users->find($this->targetId), trim($this->reason));
        } catch (UserRuleException $e) {
            $e->getMessage() === 'users.reason_required' ? $this->addError('reason', __($e->getMessage())) : $this->dialogError = __($e->getMessage());

            return;
        } catch (ValidationException $e) {
            $this->addError('reason', $e->validator->errors()->first());

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('users.deactivated'));
    }

    public function reactivate(int $id, UserService $users): void
    {
        $this->authorize('user.manage');
        try {
            $users->reactivate(auth()->user(), $users->find($id));
        } catch (UserRuleException $e) {
            $this->dispatch('toast', type: 'bad', message: __($e->getMessage()));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('users.reactivated'));
    }

    public function resetPassword(UserService $users): void
    {
        $this->authorize('user.manage');
        abort_if($this->targetId === null, 422);
        try {
            $this->tempPassword = $users->resetPassword(auth()->user(), $users->find($this->targetId));
        } catch (UserRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $this->dialog = 'temp';
        $this->dispatch('toast', type: 'ok', message: __('users.password_reset_done'));
    }

    public function render(UserService $users, RoleService $roles): View
    {
        $this->authorize('user.manage');
        $list = $users->paginate([
            'search' => trim($this->search),
            'role_id' => $this->roleId !== '' ? (int) $this->roleId : null,
            'status' => in_array($this->status, ['active', 'inactive'], true) ? $this->status : null,
        ], 20);

        // a temp dialog with no password (for example another request while open) must not render empty
        if ($this->dialog === 'temp' && $this->tempPassword === null) {
            $this->closeDialog();
        }

        return view('livewire.users.index', [
            'users' => $list,
            'roles' => $roles->list(),
            'tempPassword' => $this->tempPassword,
            'filtered' => trim($this->search) !== '' || $this->roleId !== '' || $this->status !== '',
        ]);
    }
}
