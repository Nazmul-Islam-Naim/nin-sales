---
id: 025
title: Settings and company profile
date: 2026-12-10
status: frozen
---

# Instruction 025: Settings and company profile

## Original request
Sheet requirement REQ-006 (source: PRD 3.14, screens K1 and K11):
"Company info, logo, invoice language/footer, currency, manual backup download"

User: "ok" to the card for REQ-006, and "ok" to the question on who may download backups (default: Admin only).

## Assumptions & corrections
1. No new table: the `settings` key-value table from spec 015 is reused; this requirement adds keys, a `SettingService`, and screens.
2. The Settings area is a hub page of cards that link to the existing screens (VAT K2 and K3 from spec 024, Printer K4 from spec 015, Users K5 and Roles K6 from specs 003 and 004). A card is visible only to users holding its permission. The hub stores no data itself.
3. Every setting change writes `settings.changed` (key, old, new) in the same transaction. Secret values are never written to the audit log or shown on screen; none exist today, the rule is built in.
4. Logo: JPG, PNG or WebP, at most 1 MB, resized, stored on the public disk because print and the login page need it.
5. Backup (K11): list of the last 7 days of backups, a "back up now" button that runs `backup:run`, and a download link per file checked by permission (no direct URL). Backups hold the whole database, so `settings.backup` is for Admin only by default and every download is audited (`backup.downloaded`). A failed latest backup shows a red warning.
6. Shared hosting has execution time limits: when "back up now" fails or times out the page says so and points to the automatic cron backup.
7. UI language is each user's own choice (spec 002). "Default language" applies to new users and the login page; "invoice language" applies only to printed documents.
8. Currency: the symbol is editable (default `৳`); the currency itself is not.
9. Login security settings: failed-attempt limit (default 5, allowed 3 to 10) and lock minutes (default 15, allowed 5 to 60); spec 002's throttle reads them with those defaults.
10. Backup schedule and retention are not editable here (cron and `.env`, as in spec 001); the page only shows them.
11. Two warning thresholds become editable here: expiry warning days (default 30, used by spec 011) and "old date" warning days (default 30, used by specs 013 and 017).
12. Excel import (REQ-025) and Dashboard (REQ-026) cards are added to the hub when those requirements are built.

## Agreed scope
- `SettingService` (typed get and set, cache, audit in transaction).
- Settings hub, company profile (K1), backup page (K11), login security and thresholds form.
- New keys, defaults and validation; `settings.changed` and `backup.downloaded` audit actions.
- Fold the company details form of spec 015 into K1.

## Out of scope
- Changing backup schedule or retention, off-site backup, currency change, multi-company settings, import and dashboard cards, restore from backup.
