version: 1

# Contract 003: Dynamic roles and permissions

Spec: docs/specs/specs/003-dynamic-roles-permissions.md। Depends on contracts 001 v1, 002 v1। কোনো REST API নেই: backend PHP service + route + Gate; frontend role screens Livewire component (সার্ভার-সাইড authorize সহ)।

## Layer ownership
| Layer | মালিক |
|---|---|
| backend | `app/Domain/Roles/**`, `app/Models/{Role,Permission}.php`, `app/Models/User.php` (roles relation, `hasPermission`), `app/Support/Permissions.php`, `app/Http/**` (middleware, 403 handling), `app/Providers/**`, `routes/**`, `bootstrap/**`, `config/**` (navigation.php বাদে), `database/**` (migrations, seeders, `role_defaults.php`), `docs/deploy.md`, `tests/**` |
| frontend | `resources/**`, `lang/**`, `config/navigation.php`, `app/Livewire/**`, `app/View/**` |

## Backend → frontend (PHP API)
- Gate: প্রতিটা permission key একটা Gate (`@can('invoice.view')`, `$this->authorize('role.manage')`, middleware `can:role.manage`)। `is_super_admin` সব পায় (`Gate::before`)।
- `App\Support\Permissions`:
  - `Permissions::for(?User $user): array` (key তালিকা, per-request memo)
  - `Permissions::allows(?User $user, string $key): bool`
  - `Permissions::catalogue(): Collection` গ্রুপ করা `module => [ {key, module, label_bn, label_en, sensitive:bool} ]` (`sensitive` সত্য: `*.view_cost`, `invoice.change_price`, `stock.adjust`, `retailer.credit_limit`, `*.void`, `payment.reverse`, `salary.*`, `account.*`, `owner.manage`, `user.manage`, `role.manage`)।
- `App\Domain\Roles\RoleService` (frontend Livewire শুধু এটা ডাকে):
  - `list(): Collection` of `{id, name, is_system, permissions_count, users_count}` (soft-deleted বাদ)
  - `find(int $id): Role` (with `permission_keys` array)
  - `create(string $name, array $keys): Role`
  - `rename(Role $r, string $name): Role` (default role-ও rename হয়, log)
  - `syncPermissions(Role $r, array $keys): Role`: Admin role হলে `DomainException`; সব এক transaction, `AuditService::record('role.permissions_changed', $role, ['keys'=>$before], ['added'=>[...],'removed'=>[...]], null)`
  - `delete(Role $r): void`: default role বা ব্যবহারে থাকলে `App\Domain\Roles\RoleInUseException` (message key `roles.cannot_delete_system` | `roles.cannot_delete_in_use`); নইলে soft delete
  - Validation: নাম বাধ্যতামূলক, unique (soft-deleted বাদে), max 60। ব্যর্থ হলে `Illuminate\Validation\ValidationException`।
- 403: `abort(403)` / Gate denial → app layout-এ `errors.403` view (frontend লেখে, ভেরিয়েবল নেই, `$exception->getMessage()` দেখাবে না) status 403। Backend exception handler `403` view `errors::403` নয় `errors.403` ধরে।
- Nav filter: layout `config('navigation.items')` কে `Gate::allows($item['permission'])` দিয়ে ছাঁকে; `permission === null` সবসময় দেখায়; খালি group লুকায়। Frontend এ কাজ করে।

## Routes (backend)
| Method | Path | Gate | Response | Status |
|---|---|---|---|---|
| GET | `/roles` | `can:role.manage` | view `roles.index` (frontend: Livewire `<livewire:roles.index/>` ধারক) | 200, না থাকলে 403 |
| GET | `/roles/create` | `can:role.manage` | view `roles.edit` (ধারক, role নেই) | 200 / 403 |
| GET | `/roles/{role}` | `can:role.manage` | view `roles.edit` (variable `$role` id বা null) | 200 / 403 / 404 (soft-deleted/অজানা) |
Livewire components (frontend): `App\Livewire\Roles\Index`, `App\Livewire\Roles\Edit`। প্রতিটা `mount()` ও প্রতিটা action-এ `$this->authorize('role.manage')`।
Query: কোনো পাতায় 404 নয়, শুধু ওপরেরগুলো।

## Frontend → backend
- Nav `config/navigation.php`: Account item-এর `permission` হবে `null` (সবার জন্য); "Roles" item যোগ (`/roles`, `role.manage`, group admin)। অন্য সব item-এর key ঠিক রাখা এবং catalogue-তে থাকতে হবে (backend test এটা যাচাই করে)।
- Sidebar ও action বোতামে `@can`।
- Role edit grid: module অনুযায়ী section, প্রতি permission checkbox (label locale অনুযায়ী `label_bn`/`label_en`), "select all/clear module", search, sensitive-এ shield আইকন + লেখা, Admin role read-only ব্যাখ্যাসহ।

## Data (backend, data-dictionary অনুযায়ী)
`permissions`, `roles` (`deleted_at`), `role_permission` (composite pk), `user_role` (composite pk)। Seeders: `PermissionSeeder`, `RoleSeeder` (idempotent, upsert by key/name), ম্যাট্রিক্স `database/seeders/role_defaults.php`। Keys আসে `docs/screens.md` থেকে; কোনো key screens.md-এ না থাকলেও nav বা spec-এ আছে (`order.create`, `deposit.view`, `cashbook.view`, `report.view`, `settings.view`) সেগুলো যোগ করা backend-এর দায়িত্ব এবং report-এ জানানো।

## Language keys (frontend `lang/{bn,en}/roles.php`; `errors.php` 403 বার্তা)
`roles.cannot_delete_system`, `roles.cannot_delete_in_use`, `roles.admin_readonly`, plus UI label।

## Error format
Validation: Livewire inline error। 403: view। JSON চাইলে 403 `{message}`।

## Changelog
- v1: initial
