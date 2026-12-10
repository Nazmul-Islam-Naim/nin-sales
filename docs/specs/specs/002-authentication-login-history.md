---
id: 002
title: Authentication and login history
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/002-authentication-login-history.md
---

# Spec 002: Authentication and login history

## Summary
Session-based login for the admin panel using email or phone plus password, with logout, own password change, inactivity timeout, brute-force protection and a permanent, insert-only `LoginLog` of every attempt.

## Problem & Goal
Staff must sign in before using the panel, and the owner must be able to see who tried to sign in, when and from where. Goal: secure, simple authentication that works on shared hosting without email or queues, and a login history that cannot be edited from the app.

## Scope
In: `User` and `LoginLog` tables, login/logout, own password change, own preferences (language, density), timeout, throttling, first Super Admin creation.
Out: roles and permissions (REQ-003), user management and admin reset (REQ-004), audit storage (REQ-005), email reset, 2FA.

## Analysis
- **Existing work:** spec 001 provides the layout, components, locale switch and `AuditService` skeleton. This spec depends on it.
- **Data:** `User` and `LoginLog` exactly as in `docs/specs/data-dictionary.md` (group 1 and System). No schema changes proposed.
- **Risks:**
  1. Lockout can be abused to block a real user. Mitigation: lock by identifier + IP pair, not by identifier alone; the Super Admin can still log in from another IP.
  2. Shared hosting may sit behind a proxy and hide the real IP. Mitigation: trusted-proxy setting documented in deploy notes; log the resolved IP.
  3. `LoginLog` grows forever (kept permanently by decision). Mitigation: indexed by `created_at` and `user_id`; size is small for 2-5 staff.
  4. Appending to `LoginLog` must never be blocked by a failure elsewhere. Mitigation: write the log row before returning the response and swallow only logging exceptions after reporting them.

## Design

### Data
- `users` table per dictionary: `name`, `email` (unique, nullable), `phone` (unique, nullable), `password`, `is_super_admin`, `language`, `is_active`, `last_login_at`, plus `density` (comfort/compact, default comfort) and `remember_token`.
  - `density` is added here because the per-user preference is part of this scope; the dictionary gets a matching line in v5.
  - Validation: at least one of `email` or `phone`. Bangladesh phone normalised to `01XXXXXXXXX` before storing and comparing.
- `login_logs` table per dictionary. No update or delete route, no model delete method used anywhere. Model sets `$timestamps = false` and only `created_at`.

### Flow
1. `GET /login` shows the form (identifier, password, remember me, language switch). Authenticated users are redirected to `/`.
2. Submit: normalise the identifier, look up the user, check `is_active`, verify the password.
3. Every outcome writes one `LoginLog` row: `success`, or `failure_reason` in {`unknown_user`, `wrong_password`, `inactive`, `locked`}, with `ip_address`, `user_agent`, `identifier`, and `user_id` when known.
4. Throttle: key = lowercase identifier + IP. 5 failures lock the key for 15 minutes using Laravel's rate limiter (database or file cache, no Redis). Locked attempts return the same generic message as a wrong password to avoid user enumeration, but are logged as `locked`.
5. Success: regenerate the session, set `last_login_at`, apply the user's `language` to the session locale, redirect to the intended URL or `/`.
6. Logout: `POST /logout`, invalidate session, regenerate CSRF token.
7. Inactivity timeout: `SESSION_LIFETIME=120` (minutes). A small Alpine heartbeat warns 2 minutes before expiry with a "stay signed in" button; expiry redirects to `/login` with a message.
8. Guests are redirected to `/login` by a single `auth` middleware group around all panel routes. `/health` and `/login` stay public.

### Own account page (`/account`)
- Change password: current password, new password (min 8, confirmation). On success, invalidate other sessions (`logoutOtherDevices`) and write a `LoginLog` row of type `password_changed`; also call `AuditService::record('user.password_changed', ...)` (a no-op until REQ-005).
- Preferences: language (bn/en) and density, saved on the user and applied immediately.
- `LoginLog` gets a nullable `event` column (default `login`; values `login`, `logout`, `password_changed`) so logout and password change are traceable without a second table.

### First Super Admin
- `php artisan app:create-admin` asks for name, email or phone and password, creates a user with `is_super_admin = true`. Refuses to run if a Super Admin already exists unless `--force` is given. A `DatabaseSeeder` entry reads `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` from `.env` for local development only.

### Screens (from `docs/screens.md`)
Login, Account (password and preferences). The Super Admin's own page for viewing login history is part of REQ-005's log pages.

### UI notes
Per `docs/design-system.md`: centred card on the light background, visible labels, inline errors under fields, show/hide password toggle, `Enter` submits, focus on first field, Bangla and English labels, no emoji.

## Settings support (spec 025)
The attempt limit and lock minutes are read through `SettingService` (spec 025) with defaults 5 and 15, so behaviour is unchanged until the owner edits them in Settings.

## Acceptance & Test criteria
1. A user with valid email or phone and password signs in and lands on `/`; `last_login_at` is updated; a success row exists in `login_logs`.
2. Wrong password, unknown identifier and inactive user each show the same generic message and each create a failure row with the right `failure_reason`.
3. The 6th attempt for the same identifier and IP within 15 minutes is refused, logged as `locked`, and succeeds again after the lock expires.
4. Phone login works with `01XXXXXXXXX`, `+8801XXXXXXXXX` and Bangla digits, all normalised to one stored form.
5. Logout ends the session; the back button does not reveal protected pages; a `logout` event row is written.
6. After 120 minutes of inactivity the next request redirects to `/login`; the warning appears 2 minutes earlier.
7. Password change requires the current password, enforces minimum length, signs out other sessions and writes a `password_changed` event.
8. Language and density saved on the account apply on the next login.
9. Direct visit to any panel URL as a guest redirects to `/login`; after login the user returns to that URL.
10. No route or UI can edit or delete `login_logs` rows (a test asserts there is no such route and the model blocks updates and deletes).
11. `php artisan app:create-admin` creates a Super Admin and refuses a second one without `--force`.
12. Feature tests cover items 1 to 11; passwords are never logged or shown.

## Deploy notes
Set `APP_KEY`, `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE=true` on HTTPS, trusted proxies if the hosting uses a proxy, and run `php artisan app:create-admin` once after the first migration. Use the database or file cache for the rate limiter.

## Open questions
- Is phone-only login (no email) needed for any staff member? Assumed yes, handled.
- RESOLVED in spec 025: attempt limit and lock minutes are editable in Settings (defaults 5 and 15).
