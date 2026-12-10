---
id: 020
title: Recurring expense
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/020-recurring-expense.md
---

# Spec 020: Recurring expense

## Summary
Set up monthly costs such as rent and electricity once. When the day arrives and the month is unpaid, the system warns; one button creates the expense. Nothing is ever charged automatically.

## Problem & Goal
Fixed monthly bills are easy to forget. The owner wants a reminder and a fast way to record the payment without retyping. Goal: a small management page, a reliable "is it due" query, and a pay action that reuses the normal expense flow.

## Scope
In: table, model, management page L9, pay action, due query, audit, tests.
Out: automatic posting, other recurrence types, dashboard card (REQ-026), notifications.

## Analysis
- **Existing work:** spec 017 `ExpenseService::create()` accepts an optional `ExpenseLink` for `recurring_expense_id` and rejects a second expense for the same recurring item in the same month; expense categories, accounts and audit exist. Permissions `expense.manage` and `expense.create` from spec 003.
- **Data:** `RecurringExpense` exactly as in `docs/specs/data-dictionary.md` (Accounts group). No schema change.
- **Risks:**
  1. Paying the same item twice in a month. Mitigation: spec 017's service rule plus a locked read of `last_paid_month` inside the pay transaction.
  2. Wrong "due" logic around month ends and time zones. Mitigation: all date maths in the business time zone (Asia/Dhaka) using the date, not the timestamp; `day_of_month` limited to 1 to 28.
  3. Stale `last_paid_month` after a void. Mitigation: voiding an expense that came from a recurring item calls `RecurringExpenseService::onExpenseVoided()` which recomputes `last_paid_month` from remaining active linked expenses.
  4. Editing amount or category affecting history. Mitigation: past expenses keep their own values; the recurring item holds only defaults.

## Design

### Data
`recurring_expenses(id, title, expense_category_id, account_id, amount, day_of_month, last_paid_month char(7) null, is_active)`; index on `is_active`. `title` is not unique.

### Services
- `RecurringExpenseService::create/update/deactivate/reactivate` (need `expense.manage`): validate active category and account, amount > 0, day 1 to 28; each create or update writes `AuditService::record('recurring_expense.created' or '.updated', ...)` with old and new values in the same transaction.
- `RecurringExpenseService::pay(item, ?amount, ?date, ?receipt, ?note)`: requires `expense.create`; in one transaction locks the item, refuses when `last_paid_month` equals the month of the expense date's month (or the current month when the date is omitted); calls `ExpenseService::create()` with category and account from the item (account may be overridden in the dialog) and the link; sets `last_paid_month` to that month in `YYYY-MM` form.
- `RecurringExpenseService::onExpenseVoided(expense)`: when the voided expense has a `recurring_expense_id`, sets `last_paid_month` to the latest month among the remaining active linked expenses, or null if none.
- `RecurringExpenseQuery::due(Carbon $today)`: active items where `today.day >= day_of_month` and `last_paid_month != today.format('Y-m')` (or null); returns title, amount, category, account, days overdue (`today.day - day_of_month`, never negative).

### Screens
- **L9 Recurring expenses** (`expense.manage` to set up, `expense.view` to see): list with title, category, account, amount, day of month, status of this month (paid with date, due with days overdue, upcoming; icon plus text), active switch; add and edit in a side panel; filter by active; a "Due now" section on top listing due items with a **Pay** button (visible with `expense.create`).
- **Pay dialog:** shows title, category, account (changeable), amount (editable, default the configured amount), date (default today), receipt upload, note; confirm creates the expense and closes with a toast linking to it.

### Localisation and format
Money with `৳`, digits per user preference; month names per language; dates per preference.

## Acceptance & Test criteria
1. On the 5th of a month an item with day 5 and no payment this month is due; on the 4th it is not; an item paid this month is never due.
2. `last_paid_month` from an earlier month does not hide this month's due.
3. Pay creates exactly one expense through the expense service with the link, the chosen amount and date, and sets `last_paid_month` to the expense's month.
4. A second pay for the same item and month is refused (also under two concurrent requests).
5. Voiding that expense makes the item due again for that month (`last_paid_month` recomputed).
6. The amount, date and account in the pay dialog can differ from the item's defaults without changing the item.
7. Only users with `expense.manage` can create, edit, deactivate or reactivate items; users with only `expense.create` can pay but not edit; a forged request is rejected.
8. Create and update write the audit records with old and new values in the same transaction.
9. Deactivated items are not due and not offered for payment; items cannot be deleted.
10. `day_of_month` outside 1 to 28, a zero amount, an inactive category or an inactive account are rejected.
11. `RecurringExpenseQuery::due` returns the right items and overdue days for crafted data across month boundaries (including the 28th and a leap-year February).
12. Users without `expense.view` get 403 and see no menu entry.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run the migration. No extra settings. The dashboard (REQ-026) will call the due query.

## Open questions
- Should the warning appear a few days before the due day? Assumed no, only from the due day.
- Is a monthly budget cap per item wanted? Assumed no.
