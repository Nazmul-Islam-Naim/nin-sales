version: 1

# Contract 005: Audit log

Spec: docs/specs/specs/005-audit-log.md। Depends on contracts 001–004। Livewire পাতা (frontend) + `AuditService` ও query স্তর (backend)।

## Layer ownership
| Layer | মালিক |
|---|---|
| backend | `app/Support/AuditService.php`, `app/Support/AuditAction.php`, `app/Models/AuditLog.php`, `app/Domain/Audit/**`, আগের সব `AuditService` ব্যবহারকারী Domain/Controller (call site ঠিক করা), `app/Http/**`, `routes/**`, `config/**` (navigation.php বাদে; timezone), `.env.example`, `database/**`, `tests/**`, `docs/deploy.md` |
| frontend | `resources/**`, `lang/**` (`audit.php`), `config/navigation.php`, `app/Livewire/**`, `app/View/**` |

## Backend → frontend (PHP API)
### `App\Support\AuditAction` (string constants + helpers)
- সব ধ্রুবক data-dictionary-র action তালিকা থেকে + `role.permissions_changed`, `role.created`, `role.renamed`, `role.deleted`, `user.reactivated`, `user.updated`, `user.password_changed` ইত্যাদি যা spec 002–004 ইতিমধ্যে লেখে। কোড আজ যে string ব্যবহার করে সব constant-এ আছে কি না test দিয়ে যাচাই।
- `AuditAction::grouped(): array` → `['module' => ['action.key', ...]]` (module = action-এর প্রথম অংশ: invoice, product, stock, role, user, ...)
- `AuditAction::all(): array`
### `App\Models\AuditLog`
Read-only। `user` relation (nullable)। Accessor `changes(): array` → `[ ['field'=>string,'old'=>mixed,'new'=>mixed], ... ]` (old/new JSON থেকে union, শুধু যেগুলো আলাদা)। `update/delete/forceDelete/truncate`, mass update/delete → `LogicException`। `LoginLog`-ও একই ঢাল (আছে)।
### `App\Domain\Audit\AuditQuery`
- `activity(array $filters, int $perPage = 100): LengthAwarePaginator<AuditLog>` — filters: `user_id`, `from` (Y-m-d), `to` (Y-m-d, দিনের শেষ পর্যন্ত, app timezone), `action` (একটা key অথবা `module.*`), `entity_type`, `entity_id`, `q` (reason LIKE)। নতুন আগে। `user` eager loaded।
- `logins(array $filters, int $perPage = 100): LengthAwarePaginator<LoginLog>` — filters: `result` (`success` | `failure` | নির্দিষ্ট `failure_reason`), `event`, `user_id`, `from`, `to`, `ip`। `user` eager loaded।
- `users(): Collection` (id, name) — filter dropdown-এর জন্য, `entityTypes(): array` (audit_logs-এ থাকা distinct)।
- `AuditEntityLink::url(string $entityType, ?int $entityId): ?string` — স্ক্রিন থাকলে URL (`role`→`/roles/{id}`, `user`→`/users/{id}/edit`), নইলে null (UI শুধু "type #id" দেখায়)।
### `AuditService`
- `record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void` (আগের skeleton-এর সাথে সামঞ্জস্য রেখে default মান)। `DB::transactionLevel() === 0` হলে `LogicException`। before/after diff শুধু বদলানো key, `password`, `remember_token`, `*token*`, `*password*` বাদ। ব্যর্থ হলে exception propagate।
- `within(callable $work, string $action, ...)` helper।
- সব আগের call site (Roles, Users, AccountController, ইত্যাদি) transaction-এর ভিতরে আছে কি না যাচাই ও ঠিক করা backend-এর দায়িত্ব।
- Timezone: `config('app.timezone')` = `env('APP_TIMEZONE','Asia/Dhaka')`; DB-তে UTC নয়, app timezone-এ `created_at` (সরল)।

## Routes (backend, `auth` + `can:audit.view`)
| Method | Path | Response | Status |
|---|---|---|---|
| GET | `/audit-log` | view `audit.index` (ধারক `<livewire:audit.activity/>`) | 200 / 403 |
| GET | `/audit-log/logins` | view `audit.logins` (ধারক `<livewire:audit.logins/>`) | 200 / 403 |
কোনো POST/PUT/DELETE route নেই। Livewire component-এ update/delete action নেই।

## Frontend → backend
- `App\Livewire\Audit\Activity`, `App\Livewire\Audit\Logins`: `mount()`-এ `$this->authorize('audit.view')`; ফিল্টার `#[Url]` property (উপরের filter নামে); `AuditQuery` ডাকে; পাতা ১০০টা; নতুন আগে।
- Activity টেবিল: সময় (Numeric::format datetime, app timezone), ব্যবহারকারী (null হলে "সিস্টেম"), action label (`lang/{bn,en}/audit.php` → `audit.actions.<key>`, অনুপস্থিত হলে key দেখায়), entity (link হলে `AuditEntityLink::url`), সংক্ষিপ্ত সারাংশ, প্রসারিত করলে পাশাপাশি আগের/নতুন মান, বদলানো ক্ষেত্র রঙ + চিহ্ন (আইকন/`+`/`−`) দিয়ে, শুধু রঙে নয়।
- Logins টেবিল: সময়, identifier, ব্যবহারকারী, ফল (সফল/কারণ label), event, IP, user agent (ছোট করে, hover/title-এ পুরো)।
- `lang/{bn,en}/audit.php`: `audit.actions.<key>` সব `AuditAction::all()`-এর জন্য (দুই ভাষা), `audit.modules.<module>`, `audit.failure.<reason>` (unknown_user, wrong_password, inactive, locked), `audit.events.<event>`, UI label। দুই ভাষায় key একই।
- Nav: "Audit log" item (`/audit-log`, `audit.view`, group admin) এবং Logins-এর জন্য পাতার ভিতরে tab/লিংক (আলাদা nav item নয়)।
- কোনো export/edit/delete বোতাম নেই।

## Error format
Livewire inline; 403 view (spec 003)।

## Changelog
- v1: initial
