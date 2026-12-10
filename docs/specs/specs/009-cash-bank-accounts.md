---
id: 009
title: Cash and bank accounts
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/009-cash-bank-accounts.md
---

# Spec 009: Cash and bank accounts

## Summary
A Cash account and any number of bank accounts, each with a computed balance, plus transfers between accounts (deposit and withdrawal) that can be voided but never edited or deleted.

## Problem & Goal
All money events (collections, payments, expenses, salary) must say which account they touch, and the owner must see how much sits in cash and in each bank. Goal: a small, trustworthy account layer whose balance always equals the sum of its recorded movements, ready for every later module to plug into.

## Scope
In: tables, models, balance service and source interface, screens L1, L2, L4, audit calls, tests.
Out: Cash Book and day-end count (REQ-024), expense, income, owner money, salary, reconciliation.

## Analysis
- **Existing work:** specs 001 to 008. Specs 007 and 008 established the balance-source pattern (retailer and supplier). Permissions `account.view`, `account.manage`, `account.transfer` come from spec 003. No account code exists.
- **Data:** `Account` and `AccountTransfer` exactly as in `docs/specs/data-dictionary.md` (Accounts group). No schema change.
- **Risks:**
  1. Balances drift if a module records money without an account. Mitigation: later specs must register a source and pass an `account_id`; a test lists registered sources and checks each one's rows carry an account id.
  2. Accidental negative balances. Mitigation: warning only, never block (decision), shown with icon and text.
  3. Voided transfers still counted. Mitigation: sources exclude `status = void` and tests cover it.
  4. Rounding. Mitigation: `decimal(14,2)` and decimal arithmetic only.

## Design

### Data
- `accounts(id, name unique, type enum cash|bank, bank_name null, account_no null, opening_balance, opening_date null, is_default, is_active, deleted_at)`.
- `account_transfers(id, transfer_no unique, from_account_id, to_account_id, amount, transfer_date, status active|void, void_reason null, voided_by null, voided_at null, note null, created_by)`; check `from_account_id <> to_account_id`.
- Seeder creates "Cash" (`type = cash`, `is_default = true`, `is_active = true`). Constraint in the service layer and a migration guard keep exactly one default and exactly one cash account protected.
- `transfer_no` sequence `TRF-000001` from a counter row inside the transaction.

### Balance service
`AccountBalance::for(array $accountIds): array` returns per account: `opening`, `in`, `out`, `balance`. Each source implements `AccountBalanceSource::totals(array $ids, ?Carbon $until = null)` returning `in` and `out` per account, and `hasActivity($id)`. The first source is `TransferSource` (active transfers: `in` for the destination, `out` for the origin). Later requirements register their own sources (retailer collections, supplier payments, expenses, other income, owner money, salary). The optional `$until` date supports the Cash Book later. `AccountBalanceSource` also declares `entries(array $ids, Carbon $from, Carbon $to): iterable` returning `CashEntry` rows (spec 023); `TransferSource` implements it first.

### Rules (service layer `AccountService`)
- `create` bank account: validate, unique name, store; opening balance and date set here.
- `update`: name, bank details, active flag; opening balance change needs a reason; writes `AuditService::record('account.updated', ...)` with old and new values in the same transaction.
- `deactivate`: refused for the Cash account and for any account used as `is_default`; refused if balance is not zero? Not required: deactivation hides it from new entries only, history stays (warning shown when balance is not zero).
- `delete`: only an account with no activity from any source; soft delete; never the Cash account.
- `transfer(from, to, amount, date, note)`: validates `from != to`, amount > 0, both accounts active; shows a warning (not an error) when the result would make `from` negative; creates the transfer and calls `AuditService::record('transfer.created', ...)` in one transaction.
- `voidTransfer(transfer, reason)`: sets `status = void` with reason, user and time; writes `transfer.voided`; a voided transfer cannot be voided again; no edit or delete path exists.

### Screens
- **L1 Account list** (`account.view`): name, type badge, bank and account number, balance (negative shown with warning icon and text), status; total balance row for active accounts; "add account" for `account.manage`; row link to a simple history list from the balance sources.
- **L2 Account form** (`account.manage`): name, type (cash or bank, cash only when no cash account exists, which means practically bank only), bank name, account number, opening balance and date. Opening balance is editable only with a reason once the account has any activity. Inline validation.
- **L4 Transfer** (`account.transfer`): list (number, date, from, to, amount, status, user) with filters (account, date range, status) and a new-transfer form (from, to, amount, date, note); the form shows both balances and the "balance after" for each account before saving; void action with a reason dialog.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## Acceptance & Test criteria
1. The migration seeds exactly one Cash account marked default; it cannot be deleted, deactivated or have its default flag removed.
2. A bank account can be created with an opening balance and date; names are unique.
3. `AccountBalance` with only opening balance equals the opening balance; adding fake sources (in 1000, out 400) gives opening + 600.
4. A transfer of 500 from Cash to Bank lowers Cash by 500 and raises Bank by 500 in the same moment; the sum of all balances is unchanged.
5. `from == to`, zero or negative amount and inactive accounts are rejected.
6. A transfer that would make the origin negative shows a warning and still saves.
7. A voided transfer is excluded from balances, shows the reason, cannot be voided twice, and cannot be edited or deleted (no route or action exists; a test scans routes and component methods).
8. Changing an opening balance on an account with activity requires a reason and writes `account.updated`; transfers write `transfer.created` and `transfer.voided`; each in the same transaction as the change (a forced audit failure rolls the change back).
9. An account with activity cannot be deleted but can be deactivated, after which it is absent from pickers; one without activity can be soft-deleted.
10. Negative balances are shown with an icon and text, not colour alone.
11. Users without the matching permission get 403 and see no menu entry.
12. Feature tests cover items 1 to 11.

## Deploy notes
Run migrations and the seeder (creates the Cash account). No extra settings.

## Open questions
- Should a mobile wallet (bKash or Nagad) be a third account type later? Assumed handled by Phase 2 payment methods.
- Is a single Cash account enough, or does the shop keep separate cash drawers? Assumed one.
