<?php

namespace App\Domain\Users;

use App\Domain\Auth\Identifier;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UserService
{
    private const SORTS = ['name' => 'name', 'last_login' => 'last_login_at', 'created' => 'created_at'];

    // No 0/O/1/l/I and similar lookalikes.
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private AuditService $audit) {}

    /** @param array{search?:?string,role_id?:?int,status?:?string,sort?:?string} $filters */
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $q = User::with('roles');
        if ($s = trim((string) ($filters['search'] ?? ''))) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('phone', 'like', '%'.(Identifier::phone($s) ?? "\0").'%'));
        }
        if (! empty($filters['role_id'])) {
            $q->whereHas('roles', fn ($r) => $r->where('roles.id', $filters['role_id']));
        }
        if (in_array($filters['status'] ?? null, ['active', 'inactive'], true)) {
            $q->where('is_active', $filters['status'] === 'active');
        }
        $sort = (string) ($filters['sort'] ?? 'name');
        $col = self::SORTS[ltrim($sort, '-')] ?? 'name';
        $q->orderBy($col, str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id');

        return $q->paginate($perPage);
    }

    public function find(int $id): User
    {
        return User::with('roles')->findOrFail($id);
    }

    /** Roles the actor may hand out (UI helper; the service enforces the same rule). */
    public function assignableRoles(User $actor): Collection
    {
        $q = Role::orderBy('name');
        if (! $actor->hasPermission('role.manage')) {
            $q->whereDoesntHave('permissions', fn ($p) => $p->whereIn('key', ['role.manage', 'user.manage']));
        }

        return $q->get();
    }

    /** @return array{user: User, password: string} */
    public function create(User $actor, array $data): array
    {
        $this->authorizeActor($actor);
        $wantsFlag = ! empty($data['is_super_admin']);
        if ($wantsFlag && ! $actor->is_super_admin) {
            throw new UserRuleException('users.super_admin_only');
        }
        $v = $this->validate($data + ['language' => 'bn', 'role_ids' => []], null, true);
        $this->guardRoles($actor, $v['role_ids']);
        $password = $v['password'] ?? $this->generatePassword();

        $active = (bool) ($data['is_active'] ?? true);
        $user = DB::transaction(function () use ($v, $wantsFlag, $password, $active) {
            $user = new User;
            $user->forceFill([
                'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'], 'language' => $v['language'],
                'password' => $password, 'is_active' => $active,
                'is_super_admin' => $wantsFlag, 'must_change_password' => true,
            ])->save();
            $user->roles()->sync($v['role_ids']);
            $this->audit->record(AuditAction::USER_CREATED, $user, [], [
                'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'language' => $user->language,
                'is_active' => $user->is_active, 'is_super_admin' => $user->is_super_admin,
                'roles' => $this->roleNames($v['role_ids']),
            ], null);

            return $user;
        });

        return ['user' => $user->load('roles'), 'password' => $password];
    }

    public function update(User $actor, User $user, array $data): User
    {
        $this->authorizeActor($actor);
        $this->guardTarget($actor, $user);
        $current = $user->roles()->pluck('roles.id')->all();
        $v = $this->validate($data + [
            'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'language' => $user->language ?? 'bn', 'role_ids' => $current,
        ], $user->id);

        $flag = array_key_exists('is_super_admin', $data) ? (bool) $data['is_super_admin'] : $user->is_super_admin;
        if ($flag !== $user->is_super_admin) {
            if (! $actor->is_super_admin) {
                throw new UserRuleException('users.super_admin_only');
            }
            if (! $flag) {
                $this->guardLastSuperAdmin($user);
            }
        }
        $added = array_values(array_diff($v['role_ids'], $current));
        $removed = array_values(array_diff($current, $v['role_ids']));
        $this->guardRoles($actor, $added);

        return DB::transaction(function () use ($user, $v, $flag, $added, $removed) {
            $before = $user->only(['name', 'email', 'phone', 'language', 'is_super_admin']);
            $user->forceFill([
                'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'],
                'language' => $v['language'], 'is_super_admin' => $flag,
            ])->save();
            $user->roles()->sync($v['role_ids']);
            $this->audit->record(AuditAction::USER_UPDATED, $user, $before,
                $user->only(array_keys($before)) + ['roles_added' => $this->roleNames($added), 'roles_removed' => $this->roleNames($removed)], null);

            return $user->load('roles');
        });
    }

    public function deactivate(User $actor, User $user, string $reason): void
    {
        $this->authorizeActor($actor);
        $reason = trim($reason);
        if ($reason === '') {
            throw new UserRuleException('users.reason_required');
        }
        $this->guardTarget($actor, $user, true);
        $this->guardLastSuperAdmin($user);

        DB::transaction(function () use ($user, $reason) {
            $user->forceFill(['is_active' => false, 'remember_token' => null])->save();
            $this->purgeSessions($user);
            $this->audit->record(AuditAction::USER_DEACTIVATED, $user, ['is_active' => true], ['is_active' => false], $reason);
        });
    }

    public function reactivate(User $actor, User $user): void
    {
        $this->authorizeActor($actor);
        $this->guardTarget($actor, $user);

        DB::transaction(function () use ($user) {
            $user->forceFill(['is_active' => true])->save();
            $this->audit->record(AuditAction::USER_REACTIVATED, $user, ['is_active' => false], ['is_active' => true], null);
        });
    }

    /** Returns the new temporary password (plain, once). */
    public function resetPassword(User $actor, User $user, ?string $password = null): string
    {
        $this->authorizeActor($actor);
        $this->guardTarget($actor, $user, true);
        if ($password === null || $password === '') {
            $password = $this->generatePassword();
        } else {
            Validator::make(['password' => $password], ['password' => ['string', 'min:8', 'max:100']])->validate();
        }

        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'must_change_password' => true, 'remember_token' => null])->save();
            $this->purgeSessions($user);
            LoginLog::create([
                'user_id' => $user->id, 'identifier' => $user->email ?? $user->phone, 'success' => true,
                'failure_reason' => null, 'event' => 'password_reset',
                'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 255),
            ]);
            $this->audit->record(AuditAction::USER_PASSWORD_RESET, $user, [], [], null);
        });

        return $password;
    }

    private function authorizeActor(User $actor): void
    {
        if (! $actor->hasPermission('user.manage')) {
            throw new AuthorizationException;
        }
    }

    /** Non-super-admins may not touch Super Admins (reset = takeover); $noSelf blocks self-targeting. */
    private function guardTarget(User $actor, User $user, bool $noSelf = false): void
    {
        if ($noSelf && $actor->is($user)) {
            throw new UserRuleException('users.cannot_target_self');
        }
        if ($user->is_super_admin && ! $actor->is_super_admin) {
            throw new UserRuleException('users.super_admin_only');
        }
    }

    private function guardLastSuperAdmin(User $user): void
    {
        if ($user->is_super_admin && $user->is_active
            && ! User::where('is_super_admin', true)->where('is_active', true)->whereKeyNot($user->id)->exists()) {
            throw new UserRuleException('users.last_super_admin');
        }
    }

    /** @param list<int> $ids role ids being newly given */
    private function guardRoles(User $actor, array $ids): void
    {
        if ($ids && ! $actor->hasPermission('role.manage')
            && Role::whereIn('id', $ids)->whereHas('permissions', fn ($p) => $p->whereIn('key', ['role.manage', 'user.manage']))->exists()) {
            throw new UserRuleException('users.role_escalation');
        }
    }

    private function purgeSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    /** @return list<string> */
    private function roleNames(array $ids): array
    {
        return $ids ? Role::whereIn('id', $ids)->orderBy('name')->pluck('name')->all() : [];
    }

    private function generatePassword(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $p = '';
        for ($i = 0; $i < 12; $i++) {
            $p .= self::ALPHABET[random_int(0, $max)];
        }

        return $p;
    }

    private function validate(array $d, ?int $ignore, bool $creating = false): array
    {
        $email = isset($d['email']) && trim($d['email']) !== '' ? mb_strtolower(trim($d['email'])) : null;
        $phone = isset($d['phone']) && trim($d['phone']) !== '' ? (Identifier::phone($d['phone']) ?? trim($d['phone'])) : null;
        $in = [
            'name' => isset($d['name']) ? trim((string) $d['name']) : null, 'email' => $email, 'phone' => $phone,
            'language' => $d['language'] ?? null, 'role_ids' => array_values(array_unique(array_map('intval', (array) ($d['role_ids'] ?? [])))),
            'password' => $d['password'] ?? null,
        ];
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:150', Rule::unique('users', 'email')->ignore($ignore)],
            'phone' => ['nullable', 'required_without:email', 'regex:/^01\d{9}$/', Rule::unique('users', 'phone')->ignore($ignore)],
            'language' => ['required', Rule::in(['bn', 'en'])],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::exists('roles', 'id')->whereNull('deleted_at')],
            'password' => $creating ? ['nullable', 'string', 'min:8', 'max:100'] : ['prohibited'],
        ];
        if (! $creating) {
            unset($in['password']);
        }

        return Validator::make($in, $rules)->validate();
    }
}
