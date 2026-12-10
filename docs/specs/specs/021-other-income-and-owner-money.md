---
id: 021
title: Other income and owner money
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/021-other-income-and-owner-money.md
---

# Spec 021: Other income and owner money

## Summary
Record income that does not come from sales, and money the owner puts into or takes out of the business, each tied to an account and voidable but never editable.

## Problem & Goal
Not every rupee in the till is a sale: old cartons get sold, the owner tops up cash or takes money home. If these are not recorded, account balances stop matching reality and profit is distorted. Goal: two small, safe ledgers that keep balances right and keep owner money out of profit.

## Scope
In: tables, models, services, screens L10 and L11, balance sources, income query, audit, tests.
Out: multiple owners, receipts, income categories, P&L report, Cash Book.

## Analysis
- **Existing work:** specs 001 to 020. Account and balance sources (009), expense pattern (017) which this spec mirrors, audit (005), number counters (012), permissions `income.manage` and `owner.manage` (003). No code for these records exists.
- **Data:** `OtherIncome` and `OwnerTransaction` as in `docs/specs/data-dictionary.md` (Accounts group). Both dictionary tables list `void_reason` but not `voided_by` and `voided_at`; those two columns are added to each table in dictionary v5.
- **Risks:**
  1. Owner money leaking into profit. Mitigation: the income query service only reads `other_incomes`; owner transactions have no query exposed to the profit code, and a test asserts the profit totals ignore them.
  2. Withdrawal confused with an expense. Mitigation: separate screen, separate permission and clear labels.
  3. Back-dated or large entries going unnoticed. Mitigation: date warning and permanent audit entries with account and amount.
  4. Account balance drift on void. Mitigation: balance sources exclude void rows, so a void restores the balance automatically.

## Design

### Data
- `other_incomes(id, income_no unique, title, account_id, amount, income_date, note, status active|void, void_reason, voided_by, voided_at, created_by)`.
- `owner_transactions(id, txn_no unique, type capital|withdrawal, account_id, amount, txn_date, note, status, void_reason, voided_by, voided_at, created_by)`.
- Indexes on `income_date`, `txn_date`, `account_id`, `status`.

### Services
- `OtherIncomeService::create(IncomeData)`: validate (active account, amount > 0, date not in the future), allocate `INC-` number, insert, `AuditService::record('income.created', ...)`, all in one transaction. `void(income, reason)`: requires `income.manage` and a reason, refused if already void, sets void fields, writes `income.voided`.
- `OwnerMoneyService::create(OwnerData)`: same validation; allocates `OWN-` number; inserts; audits as `owner.capital` or `owner.withdrawal` depending on the type; returns a `lowBalance` flag for withdrawals that exceed the account balance. `void(txn, reason)`: requires `owner.manage` and a reason; writes `owner.voided`.
- `IncomeQuery::total(from, to)`: sum of active other incomes (the only owner-free query used by the profit report).

### Balance sources (spec 009)
- `OtherIncomeAccountSource`: in = active incomes per account.
- `OwnerMoneyAccountSource`: in = active capital, out = active withdrawals per account.
Void rows are excluded from both.

### Screens
- **L10 Other income** (`income.manage`): list (number, date, title, account, amount, status badge with icon and text), filters by date, account and status, a total for active rows, add form (title, account with balance, amount, date, note) with `F2` to save, void with a reason dialog.
- **L11 Owner capital and withdrawal** (`owner.manage`): list with a type badge (capital or withdrawal, icon and text), filters, totals of capital and withdrawal separately, add form (type, account with balance, amount, date, note), a red notice when a withdrawal exceeds the balance, void with a reason dialog. A short note on the page explains that these never count in profit.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## Acceptance & Test criteria
1. Recording other income creates a gapless `INC-` number, raises the account balance and writes `income.created` in the same transaction.
2. Recording capital raises and withdrawal lowers the account balance; each writes `owner.capital` or `owner.withdrawal` with the account and amount.
3. Zero or negative amounts, future dates and inactive accounts are rejected; an old date (over 30 days) shows a warning but saves.
4. A withdrawal above the account balance shows the warning and still saves.
5. Void needs the right permission and a reason, restores the balance, writes the void audit record, and cannot be repeated.
6. Neither record can be edited or deleted (no route or action; test scans).
7. `IncomeQuery::total` includes active other incomes and excludes void ones; owner transactions never change it.
8. Users with only `income.manage` cannot reach owner money screens and vice versa (403); users with neither see no menu entries.
9. Any failure in the audit write rolls the whole entry back (test forces it).
10. Double-click save creates one record only.
11. Numbers are gapless under 20 parallel creations.
12. Feature tests cover items 1 to 11.

## Deploy notes
Run migrations. No extra settings. Default role seeding gives Accountant both permissions.

## Open questions
- If a second owner or partner joins, owner transactions will need an owner reference. Not needed now.
