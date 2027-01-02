---
id: 033
title: Mobile banking and cheques
status: built
date: 2027-01-02
instruction: docs/specs/instructions/033-mobile-banking-and-cheques.md
---

# Spec 033: Mobile banking and cheques

## Summary
bKash/Nagad accounts with transaction numbers, and a register of received and issued cheques that touches dues and balances only when a cheque clears.

## Problem & Goal
Mobile money is kept in "bank" accounts without its transaction number, and a cheque has to be entered as money before the bank has paid. Goal: dues and balances show only money that really moved.

## Scope
In: account type `mobile`, reference on `payments` and `supplier_payments`, cheque register, menu count, tests.
Out: bKash API, bank reconciliation (next spec), cheque printing, a transaction number on the order, POS and purchase forms.

## Analysis
- **Existing work:** retailer payments (013), supplier payments (010), accounts (009). Dues, cash book and reports all read those tables, so clearing a cheque writes a normal payment and nothing else changes.
- **Risks:**
  1. One cheque cleared twice. Mitigation: the cheque row is locked and must be pending.
  2. A cheque payment reversed from the payment list while the register still says cleared. Mitigation: refused there; the register's "bounced" reverses it.
  3. The same bKash message entered twice. Mitigation: a transaction number is used once per mobile account among active payments.
  4. The same cheque entered twice. Mitigation: same party, bank and number is refused while the first is pending or cleared.

## Design

### Data
- `accounts.type`: cash, bank, mobile. Type never changes after creation.
- `payments.reference`, `supplier_payments.reference`: up to 40 characters, upper case, no spaces.
- `cheques`: `direction` (received, issued), `retailer_id`/`supplier_id`, `amount`, `cheque_no`, `bank_name`, `cheque_date`, `account_id`, `status` (pending, cleared, bounced, cancelled), `cleared_on`, `payment_id`/`supplier_payment_id`, `reason`, `decided_by`, `decided_at`, `note`, `created_by`, `idempotency_token`.

### Permissions
No new key. Received cheques follow `payment.view/create/reverse`, issued ones `supplier_payment.view/create/reverse`. Derived ability `see-cheques` = either view key.

### Pages
| Route | Content |
|---|---|
| `/cheques` | received / issued, state filter, search, pending totals, actions |
| `/cheques/create` | new cheque (`?retailer=` or `?direction=issued&supplier=`) |

### Rules
- Pending → cleared (bank account and date, not before the cheque date, not in the future), bounced (reason) or cancelled (reason).
- Cleared → bounced needs the reverse key; the payment is reversed in the same transaction.
- Bounced → pending: deposit again.
- A cheque clears for its full amount; more than the due becomes an advance.
- A pending cheque does not lower the due, so the credit limit still counts it.
- A retailer or supplier with a pending cheque cannot be deleted.

## Acceptance & Test criteria
1. A mobile account can be created, filtered and used; its type cannot change.
2. A transaction number is saved, searchable and shown; a repeat on the same mobile account is refused, and allowed after a reversal.
3. Recording a cheque changes no due and no balance.
4. Clearing lowers the due and moves the bank balance, once, also when clicked twice at the same time.
5. Bouncing a pending cheque changes nothing; bouncing a cleared one restores due and balance.
6. Deposit again works after a bounce.
7. A wrong date, a cash or mobile account, an empty reason or a duplicate cheque is refused.
8. A cheque payment cannot be reversed from the payment lists.
9. The menu counts pending cheques whose date has come, only for the directions the user may see.
10. Each direction needs its own permissions.
11. Works at 375px and in dark mode.

## Deploy notes
Run the migration (backup first). No seeder is needed for this spec.

## Open questions
None.
