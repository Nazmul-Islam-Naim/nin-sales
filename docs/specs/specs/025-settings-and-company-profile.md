---
id: 025
title: Settings and company profile
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/025-settings-and-company-profile.md
---

# Spec 025: Settings and company profile

## Summary
One Settings area: a hub that gathers every configuration screen, the company profile (name, address, phone, logo, BIN, currency symbol, invoice footer and language), backup download, and a few editable thresholds. All changes go through one service that audits each change.

## Problem & Goal
Configuration is spread over several specs. The owner needs one place to find it, to keep the business details printed on documents correct, and to take a backup without a developer. Goal: a simple hub, a trustworthy `SettingService`, and a safe backup page, with nothing hard-coded that the owner may need to change.

## Scope
In: `SettingService`, hub page, K1 company profile, K11 backup, login security and threshold settings, audit, tests.
Out: backup schedule or retention editing, off-site backup, restore, currency change, import and dashboard cards.

## Analysis
- **Existing work:** specs 001 to 024. The `settings` table and a small company form exist (015). Login throttle uses fixed 5 and 15 (002). `backup:run`, the 7-day retention and `/health` exist (001). VAT screens (024), printer profiles (015), users and roles (003, 004) exist as separate pages. No hub, no backup page and no `SettingService`.
- **Data:** the `Setting` table exactly as in `docs/specs/data-dictionary.md` group 9. No schema change. New keys: `currency_symbol` (existing key, default `৳`), `invoice_footer`, `invoice_language`, `default_language`, `login_max_attempts` (5), `login_lock_minutes` (15), `expiry_warning_days` (30), `old_date_warning_days` (30).
- **Risks:**
  1. A backup file leaking the whole database. Mitigation: download only through a permission-checked route, `settings.backup` for Admin by default, every download audited, no public URL, files stay in `storage/backups/` outside the web root.
  2. Settings changing silently. Mitigation: all writes go through `SettingService::set()` which audits in the same transaction.
  3. "Back up now" timing out on shared hosting. Mitigation: a clear failure message and reliance on the scheduled backup.
  4. Bad values breaking other modules (zero login attempts, negative days). Mitigation: typed validation with allowed ranges, defaults on read when a value is missing or invalid.
  5. Logo upload abuse. Mitigation: type and size checks, re-encode the image, random file name.

## Design

### SettingService
`get(string $key, mixed $default = null)`, typed getters (`int`, `bool`, `string`), `set(string $key, mixed $value, User $by)`; reads are cached for the request and the cache is cleared on write; keys not in the registry are rejected. A registry lists each key with type, default, validation and `secret` flag. `set()` runs in a transaction, updates `settings.value` and `updated_by`, and calls `AuditService::record('settings.changed', ..., old, new)`; a secret key logs the key name only, never the values. Other modules (login throttle, stock expiry warning, payment and expense old-date warning) read their thresholds through this service with the documented defaults, so they behave as before when nothing is set.

### Screens
- **Settings hub** (`settings.manage` or any settings permission): cards for Company profile, VAT, Printer profiles, Users, Roles, Backup, Login security and thresholds; each card shows a one-line status (for example "tax mode: off", "last backup: today 02:00") and is hidden when the user lacks its permission.
- **K1 Company profile** (`settings.manage`): name (required), address, phone, logo upload with preview and remove, BIN (shown only when tax mode is not off, validated per spec 024), currency symbol, invoice footer text, invoice language (bn or en), default language. Saving writes one `settings.changed` record per changed key. The small company form of spec 015 is replaced by this screen.
- **Login security and thresholds** (`settings.manage`): failed-attempt limit (3 to 10), lock minutes (5 to 60), expiry warning days (1 to 180), old-date warning days (1 to 365). Each field shows its default and a reset link.
- **K11 Backup** (`settings.backup`): read-only facts (schedule, retention, backup folder), a list of available backups (file name, time, size, status), "back up now" (runs `backup:run`, shows progress then the result), per-file download, and a red banner when the latest scheduled backup failed (using the flag from spec 001). Download streams the file after checking the permission and writes `backup.downloaded` (file name, size).

### Logo handling
Accepts JPG, PNG, WebP up to 1 MB; re-encoded to at most 400 px wide; stored on the public disk under a random name; the old file is deleted after the new one is saved; `logo_path` updated through the service.

### Permissions
`settings.manage` (hub, K1, thresholds), `settings.backup` (K11, Admin only by default). The existing `settings.vat` and `settings.printer` keep guarding their own screens.

## Acceptance & Test criteria
1. `SettingService::set()` rejects an unknown key and an invalid value, and applies the default when a stored value is missing or invalid.
2. Every change writes one `settings.changed` audit record with old and new values in the same transaction; a failed audit write rolls the change back; secret keys never log their values.
3. The hub shows only the cards the user may open; opening a hidden card's URL returns 403.
4. K1 saves company details and the printed invoice (spec 015) reflects the new name, footer and logo.
5. Logo: a non-image, a file over 1 MB and a disguised file are refused; accepted images are re-encoded and renamed; the old logo file is removed.
6. BIN is hidden when tax mode is off and validated as digits, 9 to 13 long, when shown.
7. Changing login limits changes the throttle of spec 002 (the Nth attempt locks per the new values); out-of-range values are refused.
8. Changing expiry and old-date warning days changes the warnings in specs 011, 013 and 017.
9. K11 lists the last 7 days of backups; "back up now" creates a new file and shows the result; a failure shows a clear message and leaves no half-written file listed.
10. Backup download works only with `settings.backup`; other users get 403; there is no public URL; each download writes `backup.downloaded`.
11. A failed scheduled backup shows the red banner on the page.
12. A user without `settings.manage` cannot change company data through crafted requests (server-side check, not only hidden buttons).

## Deploy notes
- Seeder adds permissions `settings.manage` and `settings.backup` (Admin only by default; the Manager default of spec 003 excludes `settings.*` except printer).
- Run `php artisan storage:link` so the public logo is reachable.
- Confirm on the host that the web root cannot serve `storage/backups/` and that `mysqldump` or the PHP fallback works for "back up now".

## Open questions
1. Should Manager be allowed the thresholds form (not backup)? Assumed no.
2. Do you want email or notification when a scheduled backup fails? Assumed no, the page banner and dashboard flag only.
3. Is a hosting-provided backup also available, in addition to this one? Worth confirming with the host.
