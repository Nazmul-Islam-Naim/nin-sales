---
id: 005
title: Audit log
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/005-audit-log.md
---

# Spec 005: Audit log

## Summary
Permanent, insert-only history of sensitive business actions, written by an `AuditService` inside the same database transaction as the action itself, plus read-only pages to browse the Activity Log and the Login History.

## Problem & Goal
The owner needs proof of who changed prices, stock, due, credit limits, roles, voids and salaries, and when. Goal: a log nobody can edit from the app, that cannot silently miss an event, and that is easy to filter.

## Scope
In: table, model, service, action constants, two read-only pages, safeguards and tests.
Out: export, notifications, per-module call sites (each later spec adds its own).

## Analysis
- **Existing work:** spec 001 has the empty `AuditService` skeleton and the `Support/` folder. Specs 002 to 004 already call it (password changed, role updated, user created and so on) and spec 002 created `login_logs`. Spec 003 defines `audit.view` in the permission seeder.
- **Data:** `audit_logs` exactly as in `docs/specs/data-dictionary.md` (System group). No schema change.
- **Risks:**
  1. Someone changes rows directly in phpMyAdmin. Mitigation: cannot be blocked on shared hosting; keep the database password with the owner and take regular backups (PRD non-functional).
  2. A module forgets to call the service. Mitigation: a test lists every sensitive action in the data dictionary and asserts a matching `record()` call exists in the code of the owning module as that module is built.
  3. Secrets leak into old/new values. Mitigation: exclusion list (`password`, `remember_token`, tokens) applied inside the service, with a test.
  4. Log table becomes large (kept forever). Mitigation: indexes plus pagination; expected volume for 2 to 5 staff is small.

## Design

### Data
`audit_logs(id, user_id null, action, entity_type, entity_id null, old_values json null, new_values json null, reason null, ip_address null, created_at)`. No `updated_at`. Indexes: (`entity_type`,`entity_id`), `action`, `created_at`, `user_id`. Foreign key to `users` with no cascade (a user is never deleted anyway).

### Model
`App\Models\AuditLog` with `$timestamps = false`, `const UPDATED_AT = null`. `save()` is allowed only when the model does not exist yet; `update()`, `delete()`, `forceDelete()`, `truncate()` and mass `update`/`delete` on the query builder throw a `LogicException`. No route, controller or Livewire action ever calls them.

### Action names
`App\Support\AuditAction` holds string constants for every action listed in the dictionary (invoice.price_changed, product.price_changed, product.cost_changed, stock.adjusted, invoice.voided, payment.reversed, purchase.voided, credit_limit.changed, opening_due.changed, salary.changed, salary.paid, expense.created, expense.voided, transfer.created, transfer.voided, owner.capital, owner.withdrawal, account.updated, cash.difference, vat.rate_changed, vat.mode_changed, vat.product_category_changed, user.created, user.updated, user.deactivated, user.reactivated, user.password_reset, user.password_changed, role.updated, invoice.printed). Specs 003 and 004 name `role.permissions_changed` and `user.*`; those names are added to the constants and the dictionary list in v5 so there is one vocabulary. A Bangla label and English label for each action is kept in `lang/*/audit.php` for display.

### Service
`AuditService::record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void`
1. Must be called inside a `DB::transaction`. If `DB::transactionLevel() === 0` it throws, so a caller cannot log outside the unit of work.
2. Diffs `$before` and `$after` to keep only changed keys; removes excluded keys.
3. Takes `user_id` from `Auth::id()` (null for console or system work), `ip_address` from the request, `entity_type` from the subject's morph alias and `entity_id` from its key.
4. Inserts one row. Any exception propagates, so the surrounding business transaction rolls back.
Helper `AuditService::within(callable $work, ...)` wraps a transaction and the record call, used by services so a call site is two lines.

### Activity Log page (K9, `audit.view`)
- Filters: user, date range, action (grouped by module with Bangla labels), entity type, entity id, free text in reason.
- Table: time, user, action label, entity (type plus a link to the record when its screen exists), short summary of the change, expand to show old and new values side by side with changed fields highlighted (colour plus symbol, not colour alone).
- 100 per page, newest first, URL keeps the filters so a view can be shared.
- Read-only; no buttons that change data; no export.

### Login History page (K10, `audit.view`)
- Reads `login_logs` (spec 002): time, identifier, user, result (success or failure reason), event, IP, user agent.
- Filters: result, user, date range, IP. Same pagination and read-only rules.

### Localisation and display
Times shown in the business time zone (default Asia/Dhaka), dates and digits per the user's language and format preference.

## Acceptance & Test criteria
1. `AuditService::record` inserts exactly one row with the correct user, IP, action, entity and changed-only values.
2. Calling it outside a transaction throws.
3. If the business change succeeds but the insert fails, the whole transaction rolls back and the business data is unchanged (test forces a failing insert).
4. Updating or deleting an `AuditLog` or `LoginLog` model or running a mass update or delete on them throws; no route or Livewire action exists for either (a test scans the route list and component actions).
5. `password`, `remember_token` and token fields never appear in any stored `old_values` or `new_values`.
6. Specs 003 and 004 call sites (role changes, user created, deactivated, password reset) produce rows that appear on the Activity Log page.
7. Every filter on both pages narrows the result correctly and survives a page reload through the URL.
8. A user without `audit.view` gets 403 on both pages and sees no menu entry; the Super Admin always has access.
9. Expanded detail shows old and new values side by side with changes marked by colour and an icon.
10. The pages are usable with 100000 rows (queries use indexes; page load under one second on the target hosting, measured).
11. Feature tests cover items 1 to 10.

## Deploy notes
Run the migration. Keep database credentials private and schedule regular backups (spec 001 backup job). Document that phpMyAdmin or direct SQL access can bypass the application's protection.

## Open questions
- Should `report.viewed` and `report.exported` be logged earlier than "phase 2" of logging? Kept for later as decided.
- Display name for entities that have no screen yet: show type and id only.
