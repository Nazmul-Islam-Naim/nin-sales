<?php

namespace App\Livewire\Users;

// contract: 004-user-management v1

use App\Domain\Users\UserRuleException;
use App\Domain\Users\UserService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Form extends Component
{
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $language = 'bn';

    /** @var array<int, int|string> */
    public array $roleIds = [];

    public bool $isActive = true;

    public bool $isSuperAdmin = false;

    /** Optional initial password typed by the admin (create only); cleared right after save. */
    public string $password = '';

    /** Protected: exists only in the response that shows it once; never in the snapshot. */
    protected ?string $createdPassword = null;

    public bool $created = false;

    public function mount(mixed $user = null): void
    {
        $this->authorize('user.manage');
        $this->userId = $user === null ? null : (int) (is_object($user) ? $user->getKey() : $user);
        if ($this->userId !== null) {
            $u = app(UserService::class)->find($this->userId);
            $this->name = $u->name;
            $this->email = (string) $u->email;
            $this->phone = (string) $u->phone;
            $this->language = $u->language ?? 'bn';
            $this->roleIds = $u->roles->pluck('id')->map(fn ($i) => (int) $i)->all();
            $this->isActive = (bool) $u->is_active;
            $this->isSuperAdmin = (bool) $u->is_super_admin;
        }
    }

    public function save(UserService $users): void
    {
        $this->authorize('user.manage');
        $this->resetErrorBag();
        $actor = auth()->user();
        $data = [
            'name' => trim($this->name),
            'email' => trim($this->email) ?: null,
            'phone' => trim($this->phone) ?: null,
            'language' => $this->language,
            'role_ids' => array_values(array_map('intval', $this->roleIds)),
        ];
        if ($actor->is_super_admin) {
            $data['is_super_admin'] = $this->isSuperAdmin;
        }
        try {
            if ($this->userId === null) {
                $data['is_active'] = $this->isActive;
                if ($this->password !== '') {
                    $data['password'] = $this->password;
                }
                $res = $users->create($actor, $data);
                $this->createdPassword = $res['password'];
                $this->userId = $res['user']->id;
                $this->created = true;
                $this->password = '';
                $this->dispatch('toast', type: 'ok', message: __('users.created'));
            } else {
                $users->update($actor, $users->find($this->userId), $data);
                $this->dispatch('toast', type: 'ok', message: __('users.saved'));
            }
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        } catch (UserRuleException $e) {
            $this->addError('form', __($e->getMessage()));
        }
    }

    public function render(UserService $users): View
    {
        $this->authorize('user.manage');

        return view('livewire.users.form', [
            'roles' => $users->assignableRoles(auth()->user()),
            'createdPassword' => $this->createdPassword,
        ]);
    }
}
