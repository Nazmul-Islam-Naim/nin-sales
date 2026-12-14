version: 1

# Contract 002: Authentication and login history

Spec: docs/specs/specs/002-authentication-login-history.md। Depends on contract 001 v1 (layout `layouts.app`, `POST /locale`, `Numeric`, `config/navigation.php`)।
Plain Blade forms + controllers (কোনো Livewire form নেই); Livewire শুধু লাগলে frontend ঠিক করবে।

## Layer ownership
| Layer | মালিক |
|---|---|
| backend | `app/Domain/Auth/**`, `app/Models/**`, `app/Http/**` (controllers, middleware, requests), `app/Console/**`, `app/Providers/**`, `routes/**`, `config/**` (navigation.php বাদে), `bootstrap/**`, `database/**` (migration, factory, seeder), `.env.example`, `docs/deploy.md`, `tests/**` (spec 001-এর test আপডেটসহ: guest এখন `/login`-এ redirect হয়) |
| frontend | `resources/**`, `lang/**`, `config/navigation.php`, `app/Livewire/**`, `app/View/**`, `package.json` |

## Routes (backend, `routes/web.php`)
`/health` ও `/locale` public থাকে। `/login` guest-only। বাকি সব panel route (`/`, `/account`, `/dev/components`, `/session/ping`, `/logout`) `auth` middleware group-এ।

| Method | Path | Auth | Request | Response | Status |
|---|---|---|---|---|---|
| GET | `/login` | guest (logged-in হলে 302 `/`) | — | view `auth.login`, variables: none | 200 |
| POST | `/login` | guest, CSRF | `identifier` (string, required), `password` (string, required), `remember` (bool, optional) | সফল: 302 intended বা `/`। ব্যর্থ: 302 back with errors `identifier` = `__('auth.failed')` (সব ব্যর্থতায় একই বার্তা, locked-এও), old `identifier` | 302 / 422 নয় (redirect-with-errors) |
| POST | `/logout` | auth, CSRF | — | 302 `/login` | 302 |
| GET | `/account` | auth | — | view `account`, variables: `$user` (App\Models\User) | 200 |
| PUT | `/account/password` | auth, CSRF | `current_password`, `password`, `password_confirmation` (min 8) | 302 back, flash `status` = `password-updated`; ভুল হলে errors (bag default) | 302 |
| PUT | `/account/preferences` | auth, CSRF | `language` in `bn,en`, `density` in `comfort,compact` | 302 back, flash `status` = `preferences-updated` | 302 |
| GET | `/session/ping` | auth | — | session lifetime নবায়ন; empty body | 204 |
| any (guest, panel URL) | — | — | — | 302 `/login`, intended URL সংরক্ষিত | 302 |
| any (expired session, XHR/Livewire) | — | — | — | 401 (পাতা না হলে) | 401 |

## Backend → frontend
- `auth()->user()` সব panel view-এ আছে (`name`, `language`, `density`, `is_super_admin`)।
- `SetLocale` middleware: logged-in user থাকলে `user->language`, নইলে cookie `locale`, নইলে `config('app.locale')`। (Login-এর পর user-এর পছন্দ জেতে।)
- Panel layout `<html data-density>` ডিফল্ট: frontend `auth()->user()->density ?? 'comfort'`, তবে `localStorage` মান (থাকলে) আগের মতোই জেতে। Account পাতায় preferences সংরক্ষণের পর localStorage-এর `density` মুছে দেবে frontend (ফর্ম submit-এ), যাতে সংরক্ষিত মান কার্যকর হয়।
- Login view: ফর্ম `POST /login` fields ঠিক উপরের নামে; error `$errors->first('identifier')`।
- Session timeout warning: layout `<meta name="session-lifetime" content="{{ config('session.lifetime') }}">` (frontend লেখে), Alpine ১২০−২ মিনিটে সতর্কতা, "stay signed in" = `fetch('/session/ping', {method:'GET', credentials:'same-origin'})`, মেয়াদ শেষে `/login`-এ নিয়ে যাওয়া + বার্তা key `auth.session_expired`।
- Logout: layout-এর user menu-তে `<form method="POST" action="/logout">@csrf`।

## Language keys (frontend দেয়: `lang/{bn,en}/auth.php`, backend ব্যবহার করে)
`auth.failed`, `auth.session_expired`, `auth.throttle` নয় (locked-এও `auth.failed`)। অন্য UI label frontend নিজে ঠিক করে।

## Models / data (backend, data-dictionary অনুযায়ী)
`users` (+ `density`, `remember_token`, `must_change_password` default false), `login_logs` (`event` enum login|logout|password_changed|password_reset, insert-only, `$timestamps=false`, শুধু `created_at`, update/delete block)। Phone normalise `01XXXXXXXXX` (`+880`, বাংলা অঙ্ক ঠিক করে)। Throttle key = lower(identifier)+IP, ডিফল্ট ৫ বার / ১৫ মিনিট (`config('auth_login.max_attempts'|'lock_minutes')`, spec 025-এ Setting থেকে আসবে)।

## Artisan
`php artisan app:create-admin {--force}`: name, email/phone, password জিজ্ঞেস; Super Admin থাকলে `--force` ছাড়া অস্বীকার।

## Error format
Validation-এ Laravel standard redirect-with-errors (web), JSON চাইলে 422 `{message, errors}`।

## Changelog
- v1: initial
