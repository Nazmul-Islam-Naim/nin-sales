---
id: 007
title: Retailer master
date: 2026-12-10
status: frozen
---

# Instruction 007: Retailer master

## Original request
Sheet requirement REQ-008 (source: PRD 3.1, data dictionary group 2, screens C1 to C4):
"Retailer master: shop details, area, credit limit, opening due, active/inactive, ledger view and due / available credit calculation"

User: "ok" to the card for REQ-008.

## Assumptions & corrections
1. The ledger is not a table. Due = opening due + invoices - payments - credit notes, always computed. The invoice, payment and credit note tables do not exist yet, so a `RetailerBalance` service works from opening due now and gains the other sources as those requirements land.
2. Code is automatic and sequential (`R-000001`), never editable.
3. Phone is required and unique, normalised to the Bangladesh format as in spec 002.
4. Credit limit defaults to 0. Changing it needs `retailer.credit_limit`. A limit of 0 means every due is over the limit (warning only, orders are never blocked, as decided earlier).
5. Opening due is set once; later changes need a reason and write `opening_due.changed`. A negative value is an advance.
6. A retailer with transactions cannot be deleted, only deactivated. One without may be soft-deleted. An inactive retailer cannot receive new orders.
7. An area can be deleted only when no retailer uses it.
8. The "new order" and "collect payment" buttons on the detail page stay hidden until their requirements exist.
9. Excel import (REQ-025) is separate and will reuse the model and validation.
10. Ledger visibility follows `retailer.view`; it never shows cost or profit.

## Agreed scope
- Migrations and models for `areas` and `retailers`.
- Retailer list (C1), form (C2), detail with ledger frame (C3), area modal (C4).
- `RetailerBalance` service (due, advance, available credit, over-limit flag).
- Audit logging of credit limit and opening due changes.

## Out of scope
- Invoices, payments, credit notes (their own requirements).
- Excel import, reports, SMS reminders.
