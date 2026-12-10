---
id: 017
title: Expense
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/017-expense.md
---

# Spec 017: Expense

## Summary
Record business expenses by category and account, attach a receipt image or PDF, and void mistakes. Expenses lower the account balance and feed the profit and loss report.

## Problem & Goal
Rent, electricity, fuel, courier and small daily costs are paid from cash or bank. The owner needs each cost recorded with proof, tied to the right account, and visible in profit. Goal: quick entry with optional receipt, a permanent trail, and numbers that always match the account balances.

## Scope
In: tables, models, services, screens L5 to L8, receipt storage, balance source, totals query, audit, tests.
Out: recurring expense (REQ-021), courier link (REQ-019), other income and owner money (REQ-022), salary (REQ-023), Cash Book (REQ-024), P&L report (REQ-027).

## Analysis
- **Existing work:** specs 001 to 016. Account and `AccountBalanceSource` (009), audit (005), number counters (012), permissions `expense.view`, `expense.create`, `expense.void`, `expense.manage` (003). No expense code exists.
- **Data:** `ExpenseCategory` and `Expense` exactly as in `docs/specs/data-dictionary.md` (Accounts group). The dictionary row for `Expense` lists `voided_by` but not `voided_at`; `voided_at` (nullable datetime) is added in dictionary v5.
- **Risks:**
  1. Receipts exposed by a guessable URL. Mitigation: private disk and a download route that checks `expense.view` and the expense's existence.
  2. Large or unsafe uploads. Mitigation: MIME and extension whitelist, size cap, random file names, images re-encoded with GD (strips metadata), PDFs only checked by type and size.
  3. Double counting with courier cost or recurring items. Mitigation: optional `delivery_id` and `recurring_expense_id` links; a unique constraint on `delivery_id` (one expense per delivery) and on the pair (`recurring_expense_id`, month) enforced in the service.
  4. Disk space on shared hosting. Mitigation: 2 MB cap, resized images, and the backup job (spec 001) includes the receipts folder.
  5. Back-dated entries distorting reports. Mitigation: no future dates, warning when older than 30 days.

## Design

### Data
- `expense_categories(id, name_bn null, name_en unique, is_system, is_active)`.
- `expenses` per dictionary plus `voided_at`. Indexes: `expenses(expense_date)`, `expenses(expense_category_id, expense_date)`, `expenses(account_id)`, unique `expense_no`, unique `delivery_id` where not null.
- Seeder creates the six starting categories with Bangla and English names; `courier` has `is_system = true`.

### Services
- `ExpenseService::create(ExpenseData, ?UploadedFile $receipt, ?ExpenseLink $link)`, one transaction:
  1. Validate: active category and account, amount > 0, date not in the future.
  2. Allocate `expense_no`.
  3. Store the receipt (if any) on the private disk with a random name; images resized.
  4. Insert the expense with the optional links.
  5. Write `AuditService::record('expense.created', ...)`.
  6. A warning flag `lowBalance` is returned when the account balance is below the amount (UI shows a red notice).
- `ExpenseService::void(expense, reason)`: requires `expense.void` and a reason; refused if already void; sets `status = void`, `void_reason`, `voided_by`, `voided_at`; writes `expense.voided`; the file stays. No edit or delete path exists.
- `ExpenseCategoryService`: create, rename, deactivate and reactivate (needs `expense.manage`); system categories cannot be deleted or deactivated; a category with expenses cannot be deleted, only deactivated.
- `ExpenseQuery`: `total(from, to, ?categoryId, ?accountId)` and `byCategory(from, to)` over active expenses, used by reports and the dashboard.

### Balance source
`ExpenseAccountSource` (spec 009): out = sum of active expenses per account; `hasActivity` true when any expense exists. Voided rows are excluded.

### Receipt handling
Private disk path `receipts/{year}/{month}/{random}.{ext}`. Download route `/expenses/{id}/receipt` checks `expense.view`, streams the file inline with the right content type and `Content-Disposition` headers, and sets `X-Content-Type-Options: nosniff`.

### Screens
- **L5 Expense list** (`expense.view`): number, date, category, account, amount, receipt icon (with text "receipt" or "none"), status badge (icon plus text), note preview; filters: category, account, date range, status, with receipt only; a total row for active expenses in the filter; "Add expense" for `expense.create`.
- **L6 Add expense** (`expense.create`): category (select with search), account (shows balance), amount, date (default today), receipt upload with image preview, note; a red notice when the balance would go negative; `F2` saves; after saving a toast and "add another" button.
- **L7 Detail** (`expense.view`): all fields, receipt viewer, void banner when voided; "Void" for `expense.void` with a reason dialog.
- **L8 Categories** (`expense.manage`): list with usage count, add, rename (Bangla and English), deactivate and reactivate, system badge.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## Settings support (spec 025)
The old-date warning threshold (default 30 days) is read through `SettingService` key `old_date_warning_days` (spec 025).

## Acceptance & Test criteria
1. Creating an expense generates a gapless `EXP-` number, lowers the chosen account balance by the amount and writes `expense.created` in the same transaction.
2. Zero or negative amounts, future dates, inactive categories and inactive accounts are rejected; an old date (over 30 days) shows a warning but saves.
3. An amount higher than the account balance shows the warning and still saves.
4. Receipt upload accepts JPG, PNG, WebP and PDF up to 2 MB and rejects other types and larger files; images are resized; stored names are random; the file is not reachable by a public URL.
5. The receipt download route returns the file only to users with `expense.view`.
6. Void needs `expense.void` and a reason, restores the account balance, writes `expense.voided`, cannot be repeated, and keeps the receipt file.
7. Expenses cannot be edited or deleted (no route or action; test scans).
8. Categories: seeded six exist; `courier` cannot be deleted or deactivated; a category with expenses cannot be deleted but can be deactivated, after which it is not offered in the form.
9. A second expense linked to the same `delivery_id`, or the same recurring item in the same month, is rejected (links tested with fake ids).
10. `ExpenseQuery::byCategory` returns correct totals for crafted data and excludes voided expenses.
11. Failure in the audit write or file storage rolls the whole creation back (test forces each failure).
12. Double-clicking save creates one expense.
13. Users without the matching permission get 403 and see no menu entry or button.
14. Feature tests cover items 1 to 13.

## Deploy notes
Run migrations and the category seeder. Ensure `storage/app/private` is writable and included in backups.

## Open questions
- Should a category have a monthly budget with a warning? Assumed no for Phase 1.
- Is a single receipt per expense enough? Assumed yes.
