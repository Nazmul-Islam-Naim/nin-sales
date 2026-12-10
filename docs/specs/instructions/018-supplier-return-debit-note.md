---
id: 018
title: Supplier return and debit note
date: 2026-12-10
status: frozen
---

# Instruction 018: Supplier return and debit note

## Original request
Sheet requirement REQ-018 (source: PRD 3.8, data dictionary group 5 SupplierReturn, screen E7):
"Supplier return and debit note: choose the original purchase, items and quantities, stock decreases, supplier due decreases"

User: "ok" to the card for REQ-018, with a separate void permission as recommended. Earlier decision: retailer return, supplier return and damage are independent, no automatic chain.

## Assumptions & corrections
1. A supplier return is made only against an original purchase, at that purchase's `unit_cost`. Returned quantity cannot exceed purchased minus already returned on active debit notes.
2. Returning goods decreases stock (`supplier_return` movement) from the lot the goods came from. If that lot no longer holds enough (already sold), the return is refused.
3. Average cost is recomputed after a return from the remaining active purchases and returns in date order, with `product.cost_changed` logged when it changes (same method as the purchase void in spec 010).
4. A debit note only lowers what the business owes the supplier. Any excess becomes an advance with the supplier. Cash refunds from suppliers are not modelled in Phase 1.
5. A debit note cannot be edited or deleted, only voided with a reason, under its own permission `supplier_return.void`. Voiding restores stock and the supplier due.
6. No return against a voided purchase. A purchase that has an active debit note cannot be voided (spec 010 is amended accordingly).
7. This is independent of retailer returns; nothing links them.
8. VAT: zero while tax mode is off; the reverse of purchase VAT is computed in REQ-028 when on.
9. An inactive supplier's old purchases can still be returned.
10. Printing is not part of this requirement.

## Agreed scope
- Migrations and models for `supplier_returns` and `supplier_return_items`.
- Add return screen (E7), list and detail with void, and the "Return" button on purchase detail (E6).
- `SupplierReturnService::create()` and `::void()`.
- Supplier balance source for debit notes; average cost recomputation.
- Audit: `supplier_return.created`, `supplier_return.voided`, `product.cost_changed`.
- Amendment of spec 010 void rules.

## Out of scope
- Cash refund from a supplier, printing, exchange of goods, VAT calculation, any link to retailer returns.
