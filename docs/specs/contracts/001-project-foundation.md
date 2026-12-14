version: 1

# Contract 001: Project foundation

একটাই Laravel 13 + Livewire 4 project (repo root)। Livewire action ও Blade view-ই "API"; plain route কয়েকটা। Auth নেই (REQ-002), সব route এখন খোলা।

## Layer ownership (এক layer অন্যের ফাইল ছোঁবে না)
| Layer | মালিক |
|---|---|
| backend | `app/Support/**`, `app/Http/**`, `app/Console/**`, `routes/**`, `config/**` (navigation.php বাদে), `bootstrap/**`, `.env.example`, `docs/deploy.md`, `tests/**`, `database/**` |
| frontend | `resources/**`, `lang/**`, `public/fonts/**`, `vite.config.js`, `package.json`, `config/navigation.php`, `app/Livewire/**`, `app/View/**` |

## Routes (backend লেখে, `routes/web.php`)
| Method | Path | Auth | Request | Response | Status |
|---|---|---|---|---|---|
| GET | `/` | none | — | view `dashboard` (frontend-এর `resources/views/dashboard.blade.php`, layout `layouts.app`) | 200 |
| GET | `/health` | none | — | JSON `{status:"ok"\|"fail", app:true, db:bool, storage:bool, last_backup_at:string\|null}`, secret নেই | 200 (সব ঠিক), 503 (db বা storage ব্যর্থ) |
| POST | `/locale` | none, CSRF | `locale` = `bn`\|`en` | redirect back, cookie `locale` (১ বছর) | 302; ভুল মানে 422 |
| GET | `/dev/components` | none, শুধু `APP_ENV=local` | — | view `dev.components` (frontend) | 200; অন্য env-এ 404 |

## Backend → frontend (PHP API)
- Middleware `SetLocale`: cookie `locale` → `app()->setLocale()`; নইলে `config('app.locale')` (`.env APP_LOCALE=bn`, fallback `en`)।
- `App\Support\Numeric::format(int|float|string $n, string $style = 'number'): string`; style: `number`, `money` (`৳` সহ, ২ দশমিক), `date` (d M Y), `datetime`। অঙ্ক বর্তমান locale অনুযায়ী (bn → ০-৯, en → 0-9)।
- `App\Support\Money`: `Money::format(string|float $amount): string` = `Numeric::format($amount,'money')`।
- `App\Support\AuditService::record(string $action, ?Illuminate\Database\Eloquent\Model $subject, array $before, array $after, ?string $reason): void`, শুধু signature ও docblock, শরীর খালি (REQ-005)।
- Blade global: `@php($locale = app()->getLocale())` ছাড়া আর কিছু ধরে নেবে না।

## Frontend → backend
- Locale বোতাম: `<form method="POST" action="/locale">` + `@csrf` + `locale` field।
- Nav: `config('navigation')` array, প্রতি item `['key','label' (lang key),'route'|'url','icon','group','permission']`।
- Lang key: `lang/{bn,en}/common.php`, `nav.php`, `validation.php`।

## Artisan (backend)
| Command | কাজ |
|---|---|
| `backup:run` | MySQL dump (`mysqldump` থাকলে, নইলে PHP fallback) + zip `storage/app/uploads` → `storage/backups/`, ৭ দিনের পুরনো মোছা, ফল log-এ, ব্যর্থ হলে cache key `backup.failed=true`। Schedule: daily (`routes/console.php`) |

## Error format
Validation: Laravel standard 422 JSON `{message, errors:{field:[...]}}` বা redirect-with-errors। 404/500: custom view লাগবে না।

## Changelog
- v1: initial
