version: 2

# Contract 004: User management

Spec: docs/specs/specs/004-user-management.md। Depends on contracts 001–003 (v1)। `must_change_password` কলাম আগেই আছে (spec 002 migration), নতুন migration লাগবে না। Session driver `database` (আছে)।
Livewire পাতা (frontend) + `UserService` (backend)।

## Layer ownership
| Layer | মালিক |
|---|---|
| backend | `app/Domain/Users/**`, `app/Models/**`, `app/Http/**` (middleware `EnsurePasswordChanged`, controllers), `app/Domain/Auth/**` (LoginService-এ inactive/forced-change, দরকার হলে), `routes/**`, `bootstrap/**`, `config/**` (navigation.php বাদে), `database/**`, `tests/**`, `docs/deploy.md` |
| frontend | `resources/**`, `lang/**`, `config/navigation.php`, `app/Livewire/**`, `app/View/**` |

## Backend → frontend (PHP API): `App\Domain\Users\UserService`
- `paginate(array $filters, int $perPage = 20): LengthAwarePaginator` filters: `search` (name/email/phone), `role_id`, `status` (`active|inactive`), `sort`। Item: `User` with `roles` loaded।
- `find(int $id): User` (roles সহ)
- `create(User $actor, array $data): array{user: User, password: string}`। `$data`: `name`, `email`?, `phone`?, `language` (bn|en), `role_ids` (int[]), `is_active` (bool, ডিফল্ট true), `is_super_admin`? (শুধু Super Admin actor), `password`? (না দিলে generate, ১২ অক্ষর, বিভ্রান্তিকর অক্ষর বাদে)। `must_change_password=true`। রিটার্ন করা `password` plain, **একবারই**, কোথাও সংরক্ষণ বা log নয়।
- `update(User $actor, User $user, array $data): User` (name, email, phone, language, role_ids, is_super_admin?)
- `deactivate(User $actor, User $user, string $reason): void` (reason আবশ্যক)
- `reactivate(User $actor, User $user): void`
- `resetPassword(User $actor, User $user, ?string $password = null): string` (নতুন temporary password রিটার্ন, একবার)
- Exceptions (সবই `App\Domain\Users\UserRuleException extends DomainException`, `getMessage()` একটা lang key): `users.cannot_target_self`, `users.last_super_admin`, `users.super_admin_only`, `users.role_escalation`, `users.reason_required`। Validation ব্যর্থ হলে `ValidationException` (email/phone: কমপক্ষে একটা, unique, phone normalise `01XXXXXXXXX`)।
- Authorization-এ service নিজেও `$actor` যাচাই করে (`user.manage`); না থাকলে `Illuminate\Auth\Access\AuthorizationException`।
- সব write: এক `DB::transaction`, প্রতিটায় ঠিক একটা `AuditService::record`: `user.created`, `user.updated` (role যোগ/বাদ নামসহ), `user.deactivated` (reason), `user.reactivated`, `user.password_reset` (password কখনো নয়)। `resetPassword` একটা `LoginLog` সারিও লেখে `event=password_reset`।
- Deactivate/reset: ওই user-এর `sessions` সারি মুছে, `remember_token` null।
- Role assign নিয়ম: actor-এর `role.manage` না থাকলে এমন role দেওয়া যাবে না যেটায় `role.manage` বা `user.manage` আছে (`users.role_escalation`)। শুধু Super Admin `is_super_admin` বদলাতে পারে।
- Helpers: `UserService::assignableRoles(User $actor): Collection` (UI-তে শুধু দেওয়া যায় এমন role দেখাতে)।

## Middleware (backend): `EnsurePasswordChanged`
`must_change_password=true` হলে `/account`, `PUT /account/password`, `/logout`, `/locale`, `/session/ping`, `/livewire/*` ছাড়া সব panel request 302 `/account` + flash `must_change` (key `users.must_change_notice`)। সফল password বদলের পর flag false (`AccountController`, LoginLog `password_changed` আগের মতো)। Frontend `/account` view `session('must_change')` থাকলে বা `auth()->user()->must_change_password` সত্য হলে ব্যাখ্যা-বার্তা দেখাবে ও sidebar ছোট রাখবে (শুধু form)।

## Routes (backend, `auth` + `can:user.manage` group)
| Method | Path | Response | Status |
|---|---|---|---|
| GET | `/users` | view `users.index` (ধারক, Livewire `App\Livewire\Users\Index`) | 200 / 403 |
| GET | `/users/create` | view `users.form` (`$user` null) | 200 / 403 |
| GET | `/users/{user}/edit` | view `users.form` (`$user` id) | 200 / 403 / 404 |
Livewire (frontend): `App\Livewire\Users\Index` (তালিকা, search, ফিল্টার, row action, deactivate/reset dialog), `App\Livewire\Users\Form` (create/edit)। প্রতিটা `mount()` ও প্রতিটা action-এ `$this->authorize('user.manage')`; service-ও আবার যাচাই করে।

## Frontend → backend
- Nav: Users item (`/users`, `user.manage`, group admin, icon `user`/অন্য)। 
- Dialog-এ temporary password একবার দেখানো, copy বোতাম, বন্ধ করলে component state থেকে মুছে ফেলা (wire property null; page source-এ থাকবে না)। Password কোনো `wire:model` বা URL/flash-এ নয়, `$this->tempPassword` property (dehydrate-এ খেয়াল: public property Livewire payload-এ যায়, তাই `#[Locked]` নয় বরং শুধু এক-render এর জন্য `session()->now`/local property ব্যবহার করে বন্ধ হলে null) ।
- `UserRuleException` message key → `__()` দিয়ে inline দেখানো। Super Admin checkbox শুধু `auth()->user()->is_super_admin` হলে দেখায়।
- Self row-এ deactivate/reset বোতাম লুকানো (service-ও আটকায়)।
- Language keys `lang/{bn,en}/users.php` (identical keys): `users.cannot_target_self`, `users.last_super_admin`, `users.super_admin_only`, `users.role_escalation`, `users.reason_required`, `users.must_change_notice`, প্লাস UI label।

## Error format
Validation: Livewire inline। Rule exception: inline error বা toast (error)। 403: view।

## Changelog
- v1: initial
- v2: (non-breaking) non-Super-Admin actor কোনো Super Admin user-কে update/deactivate/reactivate/resetPassword করতে পারে না (`users.super_admin_only`); update-এ role-escalation guard শুধু নতুন যোগ হওয়া role-এ; `sort` = name|last_login|created (`-` প্রিফিক্সে উল্টো); flash `must_change` মান lang key string।
