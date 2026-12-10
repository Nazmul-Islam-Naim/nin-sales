---
id: 013
title: Payment collection
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/013-payment-collection.md
---

# Spec 013: Payment collection

## Summary
Receiving money from retailers into a cash or bank account, lowering the retailer's total due, with a reversal path for mistakes, plus the real `PaymentRecorder` that invoices call when money is taken at order time.

## Problem & Goal
Most sales are on credit, so collection is the daily work that turns due into cash. Staff need to record a collection in seconds, see the retailer's due while doing it, and the owner needs each rupee to land in the right account with a trail for every correction. Goal: fast, safe collection entry where retailer due and account balance always move together.

## Scope
In: table, model, services, screens G1 and G2, balance sources, audit, tests.
Out: receipt printing (REQ-015), due and aging reports (REQ-027), cheques and wallets (Phase 2), refunds.

## Analysis
- **Existing work:** specs 001 to 012. Retailer balance sources (007), account balance sources (009), invoice and the `PaymentRecorder` interface (012), `number_counters` (012), audit (005), permissions (003). No payment code exists.
- **Data:** `Payment` exactly as in `docs/specs/data-dictionary.md` group 6. No schema change.
- **Risks:**
  1. Retailer due and account balance disagreeing. Mitigation: both come from the same `payments` rows (two balance sources reading one table), so they cannot drift; reversed rows are excluded from both.
  2. Duplicate collection by double click. Mitigation: idempotency token plus disabled button.
  3. Back-dated entries distorting reports. Mitigation: no future dates; warning for dates older than 30 days; the date is audited when older than the warning limit.
  4. Reversing an invoice payment independently of its invoice. Mitigation: allowed (the cash did not arrive), the invoice stays valid and the retailer due rises; the reversal is logged.

## Design

### Data
`payments` per dictionary. Indexes: `payments(retailer_id, paid_on)`, `payments(account_id, paid_on)`, `payments(status)`, unique `payment_no`. No `deleted_at`.

### Services
- `PaymentService::collect(retailer, amount, account, paidOn, note, ?invoice)`, one transaction:
  1. Validate: amount > 0, `paid_on` not in the future, account active; the retailer may be inactive.
  2. Allocate `payment_no` from the counter.
  3. Insert the payment with `status = active`, `created_by`.
  4. Return a result flag `exceedsDue` (computed from `RetailerBalance`) so the UI can show the advance warning; the warning requires confirmation but does not block.
- `PaymentRecorder` (real class implementing the interface from spec 012): `forInvoice(invoice, amount, account)` calls `collect(..., invoice)`; `reverseForInvoice(invoice, reason)` reverses the payment tied to that invoice if it is still active.
- `PaymentService::reverse(payment, reason)`: requires `payment.reverse` and a reason; refused if already reversed; sets `status = reversed`, `reverse_reason`, `reversed_by`, `reversed_at`; writes `AuditService::record('payment.reversed', ...)` with amount, retailer and reason; all in one transaction. No edit or delete path.

### Balance sources
- Retailer side (spec 007): `PaymentSource`, credit = sum of active payments per retailer; `hasActivity` true when any payment exists.
- Account side (spec 009): `PaymentAccountSource`, in = sum of active payments per account.

### Screens
- **G1 Collection** (`payment.create`): retailer picker (name, phone, code), after selection a card shows current due or advance, credit limit and available credit; fields: amount, account (default Cash, with its balance shown), date (default today), note; a live line "due after this payment" and a warning chip when the amount exceeds the due ("the extra becomes an advance"); save with `F2`; after saving a confirmation with buttons "new collection" and "print receipt" (the print button appears when REQ-015 exists).
- **G2 Payment list** (`payment.view`): number, date, retailer, amount, account, source (invoice number or "collection"), status badge (active or reversed, icon plus text), user; filters: retailer, account, date range, status; search by number; row action "Reverse" for `payment.reverse` with a reason dialog and a clear summary of the effect.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## Settings support (spec 025)
The old-date warning threshold (default 30 days) is read through `SettingService` key `old_date_warning_days` (spec 025).

## Ledger support (cross-check)
The payment source also implements `BalanceSource::entries()` (spec 007): one credit row per payment (description `Payment PAY-nnn`), linking to the receipt; reversed payments are flagged so the ledger can hide them.

## Acceptance & Test criteria
1. Collecting an amount creates one payment with the next gapless `PAY-` number, lowers the retailer due by that amount and raises the chosen account balance by the same amount.
2. Amount zero or negative, a future date and an inactive account are rejected; an inactive retailer is accepted.
3. Paying more than the due shows the advance warning, requires confirmation, saves, and the retailer balance becomes a negative due (advance).
4. A date older than 30 days shows a warning but saves.
5. Reversal needs `payment.reverse` and a reason, sets the reversal fields, raises the due again and lowers the account balance, writes `payment.reversed` in the same transaction, and cannot be repeated.
6. Payments cannot be edited or deleted (no route or action; test scans).
7. Creating an invoice with `paid_amount > 0` creates one payment linked by `invoice_id` through the real `PaymentRecorder`; voiding that invoice reverses it; a later collection from the same retailer is untouched.
8. Retailer due and account balance both exclude reversed payments.
9. Gapless numbering holds under 20 parallel collections (test).
10. Double-click save creates one payment only.
11. A failure in the audit write on reverse rolls the reversal back (test forces it).
12. Users without `payment.view`, `payment.create` or `payment.reverse` get 403 and see no menu entry or button.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run the migration. No extra settings. This requirement completes the invoice "paid now" feature from spec 012.

## Open questions
- Should the collection screen offer "pay all due" as a one-click amount? Assumed yes as a small shortcut next to the amount field.
- Should a receipt number be separate from `PAY-` numbers? Assumed no, the payment number is the receipt number.
