---
id: 022
title: Staff and salary
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/022-staff-and-salary.md
---

# Spec 022: Staff and salary

## Summary
A staff register with monthly salary, and salary entries of four kinds (salary, advance, bonus, deduction) tied to an account, with a per-staff history and a reversal path. Visible only to users with salary permissions.

## Problem & Goal
Salary is a large, sensitive cost. The owner wants to record what each person is paid, advances and bonuses, keep the cash trail, and make sure profit includes salary cost exactly once. Goal: simple monthly pay records that match account balances, with strong access control and a permanent audit trail.

## Scope
In: tables, models, services, screens I1 to I4, balance source, salary cost query, audit, tests.
Out: attendance, leave, overtime, payslips, bank files, profit report.

## Analysis
- **Existing work:** specs 001 to 021. Users (004), account and balance sources (009), audit (005), number counters (012), permissions `salary.view`, `salary.manage`, `salary.pay` (003). No staff code exists. Spec 004 left open whether `User` and `Staff` are linked; this spec links them optionally through `staff.user_id`.
- **Data:** `Staff` and `SalaryPayment` as in `docs/specs/data-dictionary.md` group 8. No schema change except that `salary_payments` gains `reversed_by`, `reversed_at`, `reverse_reason` (dictionary v5) because `status` already has `reversed`.
- **Risks:**
  1. Salary data seen by the wrong people. Mitigation: all salary routes and queries need `salary.*`; salary amounts are never included in other screens or reports unless the viewer has `salary.view`; tests check HTML and component state.
  2. Double counting cost (advance then salary). Mitigation: the documented rule: salary is the cash paid after deduction, deduction is information only and has no account and no cost; tests cover the example.
  3. Wrong monthly attribution. Mitigation: `for_month` is explicit with a default of the entry's month; history is grouped by it.
  4. Edits rewriting history. Mitigation: no edit or delete, only reversal; salary changes are logged and never rewrite old entries.
  5. A reversed deduction affecting cash. Mitigation: deductions never touch accounts, reversal likewise.

## Design

### Data
- `staff(id, user_id null unique, name, phone null, designation null, monthly_salary, joined_on null, is_active, deleted_at)`.
- `salary_payments(id, staff_id, type enum salary|advance|bonus|deduction, for_month char(7) null, amount, account_id null, paid_on, status active|reversed, note, created_by, reversed_by null, reversed_at null, reverse_reason null)`. A check rule in the service: `account_id` is required for `salary`, `advance` and `bonus`, and must be null for `deduction`.
- Entry number `SAL-000001` from the shared counters (added for traceability).
- Indexes: `salary_payments(staff_id, for_month)`, `salary_payments(paid_on)`, `salary_payments(account_id)`.

### Services
- `StaffService::create/update` (need `salary.manage`): validate, optional link to a user (a user can link to one staff member only); a change in `monthly_salary` writes `AuditService::record('salary.changed', ...)` with old and new values in the same transaction; deactivation instead of deletion when entries exist.
- `SalaryService::pay(staff, type, month, amount, account, paidOn, note)` (needs `salary.pay`): validates amount > 0, active staff, for money types an active account; deduction has no account; allocates the number; inserts; writes `AuditService::record('salary.paid', ...)` with type, month, amount, account; returns warnings (`lowBalance`, `secondSalaryThisMonth`).
- `SalaryService::reverse(payment, reason)` (needs `salary.pay`): refused if already reversed; sets reversal fields; writes `salary.reversed`.
- `SalaryQuery`: `monthSummary(staff, month)` returns monthly salary, paid salary, advances, bonus, deductions, and the helper figure; `costTotal(from, to)` = salary + bonus + advance of active entries (deduction excluded); used by the profit report. Both callable only through code paths that check `salary.view`.

### Balance source (spec 009)
`SalaryAccountSource`: out = active `salary`, `advance`, `bonus` entries per account; `deduction` entries never counted; reversed entries excluded.

### Screens
- **I1 Staff list** (`salary.view`): name, designation, phone, monthly salary, linked user (yes or no), status; search; add for `salary.manage`.
- **I2 Staff form** (`salary.manage`): name, phone, designation, monthly salary, joining date, linked user (optional picker), active switch.
- **I3 Salary entry** (`salary.pay`): staff, type (salary, advance, bonus, deduction), month (default current), amount, account (hidden for deduction, shows balance for others), date, note; shows a small summary of the month (monthly salary, paid so far, advances, balance helper); warning chips for low balance and second salary entry; `F2` saves.
- **I4 Staff history** (`salary.view`): per staff by month, every entry with type badge (icon plus text), amount, account, status; monthly totals; reverse button for `salary.pay` with a reason dialog.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; month names per language.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## Acceptance & Test criteria
1. Paying 15,000 `salary`, 5,000 `advance` and a 5,000 `deduction` for a 20,000 staff reduces accounts by 20,000 in total, the deduction moves no money, and `costTotal` returns 20,000 for the period.
2. A deduction with an account is rejected; a money type without an account is rejected.
3. Amounts must be greater than 0; inactive staff and inactive accounts are rejected.
4. Reversing an entry restores the account balance (for money types), changes `costTotal`, writes `salary.reversed`, and cannot be repeated.
5. Entries cannot be edited or deleted (no route or action; test scans).
6. Changing a monthly salary writes `salary.changed` with old and new values and leaves past entries unchanged.
7. A second `salary` entry for the same staff and month shows a warning and saves; a low balance shows a warning and saves.
8. A staff member with entries cannot be deleted but can be deactivated and then is not offered in the entry form.
9. A user can be linked to only one staff record; the link is optional.
10. Users without the needed `salary.*` permission get 403 on every salary URL, see no menu entry, and salary figures never appear in other pages or exports (tests check HTML and component state, including the dashboard and reports stubs).
11. Any failure in the audit write rolls the entry back (test forces it); double-click save creates one entry.
12. Entry numbers `SAL-` are gapless under 20 parallel creations.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run migrations. No extra settings. Seed default role permissions so only Admin and Accountant have `salary.*`.

## Open questions
- Is a printed payslip or a signed receipt needed? Not in Phase 1.
- Does salary ever go to a bank account? Yes, any account can be chosen; no bank salary file is produced.
