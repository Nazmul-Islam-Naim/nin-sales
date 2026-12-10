---
id: 021
title: Other income and owner money
date: 2026-12-10
status: frozen
---

# Instruction 021: Other income and owner money

## Original request
Sheet requirement REQ-022 (source: PRD 3.15, data dictionary OtherIncome and OwnerTransaction, screens L10 and L11):
"Other income, and owner capital and withdrawal: record with an account, void on mistake"

User: "ok, malik ekjon" (there is a single owner).

## Assumptions & corrections
1. Both records cannot be edited or deleted, only voided with a reason. A void puts the account balance back.
2. Other income counts as income in profit (money from outside sales, for example selling old cartons). Owner capital is neither income nor an expense; owner withdrawal is neither expense nor income. Capital and withdrawal never appear in the profit and loss report. They only move account balances and the Cash Book.
3. An account is required, default Cash; inactive accounts cannot be chosen.
4. A withdrawal that would make the account balance negative shows a warning but is allowed.
5. `income.manage` and `owner.manage` are separate permissions. Accountant has both by default; Manager has neither.
6. The date cannot be in the future; a date older than 30 days shows a warning.
7. Amount greater than 0, at most two decimals.
8. Numbers `INC-000001` and `OWN-000001`, gapless, from the shared counters.
9. Other income has a title only, no category.
10. Capital and withdrawal are sensitive, so they have their own audit actions: `owner.capital` and `owner.withdrawal`, plus `owner.voided`.
11. No receipt attachment (only expenses have one).
12. The Cash Book and day-end count (REQ-024) read both as sources.
13. There is a single owner, so no per-owner split is stored.

## Agreed scope
- Migrations and models for `other_incomes` and `owner_transactions`.
- Other income screen (L10) and owner money screen (L11) with lists, add and void.
- Account balance sources for both.
- Query service for income totals by period (for the profit report).
- Audit: `income.created`, `income.voided`, `owner.capital`, `owner.withdrawal`, `owner.voided`.

## Out of scope
- Several owners or partners, receipts, income categories, profit and loss report (REQ-027), Cash Book (REQ-024).
