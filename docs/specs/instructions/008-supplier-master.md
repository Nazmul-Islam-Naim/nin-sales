---
id: 008
title: Supplier master
date: 2026-12-10
status: frozen
---

# Instruction 008: Supplier master

## Original request
Sheet requirement REQ-009 (source: PRD 3.5, data dictionary group 5, screens E1 to E3):
"Supplier master: details, opening due, active/inactive, list and detail pages, supplier due calculation"

User: "ok" to the card for REQ-009.

## Assumptions & corrections
1. Supplier due = opening due + purchases - supplier payments - supplier returns (debit notes). It is computed, never stored. REQ-011 and REQ-018 add their sources later.
2. Code is automatic (`S-000001`); name is unique.
3. Phone is optional (unlike retailers).
4. "Due" here is what the business owes the supplier. A negative value is an advance paid to the supplier, shown in a different colour with text.
5. Opening due is set once; later changes need a reason and are logged (`opening_due.changed`).
6. A supplier with transactions cannot be deleted, only deactivated. An inactive supplier cannot receive new purchases.
7. No credit limit and no area for suppliers.
8. The balance service follows the same source pattern as retailers but is a separate interface and class so the two directions are never mixed.
9. Excel import (REQ-025) is separate and will reuse this model and validation.

## Agreed scope
- `suppliers` migration and model.
- Supplier list (E1), form (E2), detail with ledger frame (E3).
- `SupplierBalance` service and `SupplierBalanceSource` interface.
- Audit logging of opening due changes.

## Out of scope
- Purchases, supplier payments, supplier returns (REQ-011, REQ-018).
- The "pay supplier" button (appears with REQ-011), import, reports.
