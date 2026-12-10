---
id: 022
title: Staff and salary
date: 2026-12-10
status: frozen
---

# Instruction 022: Staff and salary

## Original request
Sheet requirement REQ-023 (source: PRD 3.11, data dictionary group 8, screens I1 to I4):
"Staff and salary: staff list with monthly salary, entries for salary, advance, bonus and deduction, salary history, only Admin and Accountant"

User: "ok" to the card for REQ-023, which restated the salary rule for confirmation.

## Assumptions & corrections
1. Salary rule (confirmed): `salary` is the cash actually paid (after the advance has been deducted), `advance` is money given early, `bonus` is extra, `deduction` is information only (an advance taken back from salary) and moves no money.
   - `salary`, `advance` and `bonus` leave an account and count as salary cost in profit.
   - `deduction` has no account, moves no money and is not a cost.
   - Example: monthly salary 20,000, advance 5,000 during the month, then salary paid 15,000 with a 5,000 deduction note. Cash out 20,000, salary cost 20,000.
2. Amounts are always positive; the type tells the meaning. `deduction` has no account.
3. Entries cannot be edited or deleted, only reversed with a reason.
4. A staff member with entries cannot be deleted, only deactivated.
5. Changing a monthly salary is logged as `salary.changed` with old and new values; past entries are unchanged.
6. For a month, a helper shows `monthly_salary + bonus - (salary + deduction)` as information only, never enforced.
7. A second `salary` entry in the same month shows a warning only (instalments are allowed).
8. A balance lower than the amount shows a warning, not a block.
9. Linking a staff member to a login user is optional (`staff.user_id`). Staff and user stay separate records.
10. Only users with `salary.*` permissions see these screens. Manager does not have them by default.
11. Monthly pay only. No attendance, leave or overtime.
12. `for_month` is `YYYY-MM`; advances may carry a month too.
13. Profit counts salary cost as salary + bonus + advance (deduction excluded), as a separate "salary" line. The calculation lives in REQ-027; this requirement exposes a query service.

## Agreed scope
- Migrations and models for `staff` and `salary_payments`.
- Staff list (I1) and form (I2), salary entry (I3), staff salary history (I4).
- Account balance source for salary payments; query service for salary cost by period.
- Audit: `salary.changed`, `salary.paid`, `salary.reversed`.

## Out of scope
- Attendance, leave, overtime, tax, payslip printing, bank salary files, profit report.
