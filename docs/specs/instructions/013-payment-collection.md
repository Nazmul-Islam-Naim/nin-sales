---
id: 013
title: Payment collection
date: 2026-12-10
status: frozen
---

# Instruction 013: Payment collection

## Original request
Sheet requirement REQ-014 (source: PRD 3.9, data dictionary group 6 Payment, screens G1 and G2):
"Payment collection: receive money from a retailer into a cash or bank account, reduce the retailer's total due, reverse a mistake; the real PaymentRecorder used by invoices"

User: "ok" to the card for REQ-014.

## Assumptions & corrections
1. No invoice-wise allocation. A payment reduces the retailer's total due. `invoice_id` is filled only for money taken when an invoice is created and stays empty for later collections.
2. A payment cannot be edited or deleted, only reversed with a reason (`payment.reverse`). A reversal raises the due again and lowers the account balance.
3. Amount must be greater than 0. Paying more than the due shows a warning and is allowed; the extra becomes an advance (earlier decision).
4. An account must be chosen; default Cash. Inactive accounts cannot be chosen.
5. Payment number `PAY-000001`, gapless, from the shared number counters (spec 012).
6. Voiding an invoice reverses the payment that was created with it (the one with that `invoice_id`). Later collections are not touched.
7. Only Cash and Bank accounts. A bank transfer reference goes in the note. bKash, Nagad and cheques are Phase 2.
8. The payment date cannot be in the future. A date more than 30 days in the past shows a warning.
9. An inactive retailer can still pay old dues (unlike new orders, which are blocked).
10. The due list and aging report (G3) belong to REQ-027.
11. Receipt printing is REQ-015. This requirement only provides the button and the data.

## Agreed scope
- Migration and model for `payments`.
- Collection screen (G1), payment list with reverse (G2).
- The real `PaymentRecorder` replacing the fake from spec 012.
- Balance sources: retailer (payment lowers due), account (payment raises balance).
- Audit: `payment.reversed`.

## Out of scope
- Printing, due list and aging report, mobile wallets, cheques, refunds to retailers (cash is never returned).
