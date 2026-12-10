---
id: 009
title: Cash and bank accounts
date: 2026-12-10
status: frozen
---

# Instruction 009: Cash and bank accounts

## Original request
Sheet requirement REQ-010 (source: PRD 3.15, data dictionary Accounts, screens L1, L2, L4):
"Cash and bank accounts: account list and balance, add/edit, transfer between accounts (deposit and withdrawal)"

User: "ok" to the card for REQ-010.

## Assumptions & corrections
1. Balance is computed, not stored: opening balance + money in - money out. Only transfers are a source now. Retailer collections, supplier payments, expenses, salary, owner money and other income register their own sources in their requirements (the same source pattern as retailer and supplier balances).
2. A transfer needs `from != to` and an amount greater than 0. A transfer that would make the source balance negative shows a warning but is allowed.
3. A transfer cannot be edited, only voided with a reason. It cannot be deleted.
4. An account with any transaction cannot be deleted, only deactivated. The Cash account can never be deleted or deactivated.
5. Several bank accounts are allowed. The opening balance is set once; a later change needs a reason and is logged.
6. The Cash account is seeded with `is_default = true` and is used when a payment does not name an account. The default cannot be changed.
7. Cash Book (L3) and day-end cash count (L12) belong to REQ-024.
8. Expenses, other income and owner money are separate requirements.
9. Account names are unique.

## Agreed scope
- Migrations and models for `accounts` and `account_transfers`, with the seeded Cash account.
- Account list with balance (L1), account form (L2), transfer list and form with void (L4).
- `AccountBalance` service and `AccountBalanceSource` interface.
- Audit logging: `account.updated`, `transfer.created`, `transfer.voided`.

## Out of scope
- Cash Book, day-end count, expense, other income, owner money, salary (their own requirements).
- Bank reconciliation, cheques, mobile wallets.
