version: 2

# Contract 025: Settings and company profile

Spec: docs/specs/specs/025-settings-and-company-profile.md। এক Laravel project, Livewire; আলাদা API নেই।

## Scope এই build-এ
In: `settings` table, `SettingService`, hub, K1 company profile, thresholds, K11 backup, login throttle service থেকে পড়া, tests।
পরে (spec 011/013/015/017/024 build হলে): invoice-এ footer/logo, expiry/old-date warning, VAT ও Printer card। Hub-এ এই card-গুলো "শীঘ্রই" ধূসর, link নেই।

## Ownership
| Layer | ফাইল |
|---|---|
| backend | `database/migrations/*_create_settings_table.php`, `app/Models/Setting.php`, `app/Domain/Settings/*`, `app/Domain/Auth/LoginService.php` (throttle), `app/Http/Controllers/BackupController.php`, `app/Http/Middleware/CanAny.php`, `routes/web.php`, `config/app.php` (media disk যদি লাগে), `app/Support/AuditAction.php`, `AppServiceProvider` morph map, `tests/` |
| frontend | `app/Livewire/Settings/*`, `resources/views/settings/*`, `resources/views/livewire/settings/*`, `lang/{bn,en}/settings.php`, `lang/*/nav.php`, `config/navigation.php` |

## Data
Table `settings`: `key` varchar(80) PK, `value` text null, `updated_by` bigint null FK users, timestamps। কোনো নতুন কলাম নেই।
Morph map-এ `setting` → `App\Models\Setting` (audit entity_id নয়, entity_type=`setting`, entity_id=0 নয়; key `reason` ফিল্ডে নয়, `new_values`-এ `{key: ...}`)। Backend ঠিক করবে audit-এ key কীভাবে ধরা হবে; AuditAction-এ `SETTINGS_CHANGED='settings.changed'`, `BACKUP_DOWNLOADED='backup.downloaded'`।

## Registry (SettingService)
| key | type | default | validation | secret |
|---|---|---|---|---|
| company_name | string | `''` | required সংরক্ষণে, max 150 | no |
| company_address | string | `''` | max 300 | no |
| company_phone | string | `''` | max 30 | no |
| logo_path | string/null | null | শুধু service লেখে | no |
| bin | string/null | null | digits 9–13, শুধু tax_mode≠off হলে | no |
| tax_mode | string | `off` | off/registered/turnover (spec 024-এর জন্য, এই build-এ UI নেই) | no |
| currency_symbol | string | `৳` | 1–5 অক্ষর | no |
| invoice_footer | string | `''` | max 500 | no |
| invoice_language | string | `bn` | bn/en | no |
| default_language | string | `bn` | bn/en | no |
| login_max_attempts | int | 5 | 3–10 | no |
| login_lock_minutes | int | 15 | 5–60 | no |
| expiry_warning_days | int | 30 | 1–180 | no |
| old_date_warning_days | int | 30 | 1–365 | no |

## Backend API (PHP)
```php
namespace App\Domain\Settings;
class SettingService {
  public function get(string $key, mixed $default = null): mixed;   // missing/invalid → registry default
  public function int(string $key): int; public function string(string $key): string; public function bool(string $key): bool;
  public function set(string $key, mixed $value, User $by): void;   // InvalidArgumentException unknown key; ValidationException invalid value
  public function setMany(array $values, User $by): void;           // এক transaction, শুধু বদলানো key-এ audit
  public function reset(string $key, User $by): void;               // default-এ ফেরে (row মুছে বা default লিখে)
  public static function registry(): array;                          // key => [type, default, rules, secret]
}
class CompanyService { public function save(array $data, ?UploadedFile $logo, bool $removeLogo, User $by): void; }  // logo re-encode GD, max 400px, random name, public disk `logos/`, পুরনো ফাইল মুছে
class BackupService {
  public function list(): array;                 // [{name,type(db|uploads),size,time}] শেষ ৭ দিন, নতুন আগে
  public function run(): array;                  // ['ok'=>bool,'message'=>string]; Artisan backup:run; ব্যর্থ হলে অর্ধেক ফাইল listed হয় না
  public function path(string $name): string;    // শুধু list()-এ থাকা নাম, নইলে 404
  public function lastFailed(): bool;            // Cache 'backup.failed'
}
```
- `set()` transaction-এ `settings` লেখে ও `AuditService::record('settings.changed', ...)`; secret key হলে values নেই, শুধু key।
- Request-লোকাল cache; write-এ মোছে।
- `LoginService` `max_attempts` ও `lock_minutes` `SettingService` থেকে পড়ে (ব্যর্থ হলে `config/auth_login.php` default)। Lock-window আচরণ অপরিবর্তিত।

## Routes (auth + permission)
| Method | Path | Name | Permission | ফল |
|---|---|---|---|---|
| GET | /settings | settings.index | settings.view বা settings.manage | hub |
| GET | /settings/company | settings.company | settings.manage | K1 |
| GET | /settings/security | settings.security | settings.manage | thresholds |
| GET | /settings/backup | settings.backup | settings.backup | K11 |
| GET | /settings/backup/{name}/download | settings.backup.download | settings.backup | stream, `backup.downloaded` audit (name,size) |

Livewire প্রতিটা action-এ permission আবার যাচাই (crafted request ঠেকাতে)। অননুমোদিত → 403 (spec 003 view)। অজানা backup নাম → 404।
Livewire components: `App\Livewire\Settings\{Hub,Company,Security,Backup}`।

## Frontend
- Hub: card grid; প্রতিটা card permission অনুযায়ী লুকানো; এক লাইন status (tax mode, শেষ backup সময়)। অনুপস্থিত spec-এর card ধূসর "শীঘ্রই"।
- Company: ক্ষেত্রসমূহ উপরের registry মতো, logo upload + preview + সরান, BIN শুধু `tax_mode != off` হলে, সংরক্ষণে toast।
- Security: ৪টা number ক্ষেত্র, প্রতিটার পাশে default ও "রিসেট" লিংক, range error inline।
- Backup: read-only তথ্য (schedule দৈনিক, retention ৭ দিন, ফোল্ডার), তালিকা, "এখনই ব্যাকআপ" (loading → ফলাফল), ডাউনলোড লিংক, ব্যর্থ হলে লাল banner।
- Nav: `settings` item url `/settings`, permission `settings.view`; (Admin বা `settings.manage` যার আছে সে-ও দেখবে — navigation filter অনুযায়ী `settings.view` রাখুন, role default-এ Admin সব পায়)।
- Lang: `lang/{bn,en}/settings.php` (parity), validation attribute নাম `validation.php`-এ।
- Layout/components আগের spec-এর (`x-ui.*`, toast, density)।

## Error format
Validation: Livewire inline। 403/404: view। JSON চাইলে 403/404 `{message}`।

## Changelog
- v1: initial
- v2: backend যোগ করেছে `CanAny` middleware (hub: settings.view বা settings.manage); non-breaking। Audit shape: entity_type=setting, entity_id=null, key = values-এর field নাম, প্রতি key-এ একটা row
