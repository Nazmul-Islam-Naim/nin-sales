---
id: 010
title: Purchase and supplier payment
date: 2026-12-10
status: frozen
---

# Instruction 010: Purchase and supplier payment

## Original request
Sheet requirement REQ-011 (source: PRD 3.5, data dictionary group 5, screens E4 to E6 and E8):
"Purchase entry, supplier payment, stock increase and average cost update, void"

User: "ok" to the card for REQ-011.

## Assumptions & corrections
1. A purchase cannot be edited or deleted. A mistake is fixed by voiding it with a reason. Voiding reverses the stock and restores the average cost.
2. When a purchase is saved with `paid_amount > 0`, a `SupplierPayment` is created automatically in the same transaction.
3. Average cost (per base unit) = (old stock x old cost + new base qty x new base cost) / (old stock + new base qty). If the old stock is zero or negative, the new cost becomes the average cost.
4. Every average cost change is logged as `product.cost_changed` with old and new values.
5. If the product tracks expiry, each purchase item needs an expiry date; otherwise it is optional and ignored. No batch numbers.
6. Stock increases go through a `StockMovementWriter` interface defined here and implemented by the stock requirement (REQ-012).
7. VAT: while tax mode is off, `vat_total = 0`. A buying-VAT column is kept, its calculation arrives with REQ-028.
8. Reversing a supplier payment raises the supplier due again and returns the money to the account. Payments are never deleted.
9. Inactive suppliers and inactive products cannot be used in new purchases.
10. A purchase cannot be voided when its goods have already been sold so that stock would go negative. The user must first fix stock (adjustment or return). The void is refused with a clear message.
11. Supplier return (debit note) is a separate requirement (REQ-018).
12. `unit_cost` is entered in the purchased unit (carton price for a carton); the system computes the base unit cost.

## Agreed scope
- Migrations and models for `purchases`, `purchase_items`, `supplier_payments`.
- Purchase list (E4), entry (E5), detail with void (E6), supplier payment (E8) with reverse.
- Balance sources for the supplier (purchases and payments) and for the account (payments out).
- Average cost calculation and logging.
- The `StockMovementWriter` interface and a fake for tests.

## Out of scope
- Stock tables, lots and movements implementation (REQ-012).
- Supplier return and debit note (REQ-018).
- VAT calculation (REQ-028), Excel import, barcode scanning on purchase.
