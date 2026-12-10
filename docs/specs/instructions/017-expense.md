---
id: 017
title: Expense
date: 2026-12-10
status: frozen
---

# Instruction 017: Expense

## Original request
Sheet requirement REQ-020 (source: PRD 3.15, data dictionary Accounts group, screens L5 to L8):
"Expense: categorised expenses, account chosen, receipt image or PDF attached, void on mistake"

User: "ok" to the card for REQ-020.

## Assumptions & corrections
1. An expense cannot be edited or deleted, only voided with a reason (`expense.void`). A wrong amount is fixed by voiding and entering a new expense.
2. Seed categories: shop rent, electricity, vehicle and fuel, courier, tea and snacks, repairs. `courier` is a system category (cannot be deleted); the others can be changed. Salary is not an expense category because salary has its own requirement.
3. An account is required, default Cash. Inactive accounts cannot be chosen. A warning (not a block) appears when the account balance is lower than the amount, like transfers.
4. Receipt is optional: JPG, PNG, WebP or PDF, at most 2 MB. Images are resized to at most 1600 px; PDFs are stored as they are. Files live in private storage and are served only after a permission check, never by a public URL.
5. The date cannot be in the future; a date older than 30 days shows a warning.
6. Amount greater than 0 with at most two decimals.
7. `recurring_expense_id` and `delivery_id` exist on the expense but are empty here. Recurring expense (REQ-021) and delivery (REQ-019) fill them through an optional parameter of `ExpenseService::create()` prepared here.
8. Salary and owner withdrawal are not expenses here. Profit counts salary separately and never counts owner withdrawal.
9. Expense number `EXP-000001`, gapless, from the shared counters.
10. Voiding returns the money to the account. The receipt file is kept for history.
11. These expenses appear in the Cash Book as a source in REQ-024.

## Agreed scope
- Migrations and models for `expense_categories` and `expenses`.
- Expense list (L5), add (L6), detail with void (L7), categories (L8).
- Receipt upload, private storage and permissioned download.
- Account balance source for expenses; a query service for totals by period and category.
- Audit: `expense.created`, `expense.voided`.

## Out of scope
- Recurring expense (REQ-021), delivery to expense link (REQ-019), other income and owner money (REQ-022), salary (REQ-023), Cash Book (REQ-024), Profit and Loss report (REQ-027).
