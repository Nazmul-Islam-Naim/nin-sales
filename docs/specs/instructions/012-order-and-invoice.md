---
id: 012
title: Order and invoice
date: 2026-12-10
status: frozen
---

# Instruction 012: Order and invoice

## Original request
Sheet requirement REQ-013 (source: PRD 3.6, data dictionary group 6, screens F1, F2, F4):
"Order and invoice: pick retailer, add items, discount, credit limit warning, stock decrease, cost snapshot, sequential number, void"

User: "ok, stock kom hole bikri atkabe" (when stock is short the sale is blocked).

## Assumptions & corrections
1. An invoice cannot be edited or deleted. A mistake is fixed by voiding it (reason required) or by a Credit Note.
2. Price comes from the product unit's `wholesale_price`. A user with `invoice.change_price` may change it (`price_source = manual`); every change is logged as `invoice.price_changed`. Selling below cost shows a red warning only to users who can see cost, and does not block.
3. Credit limit exceeded: red warning, the user confirms, the invoice saves with `over_limit = true`. It never blocks.
4. **Insufficient stock blocks the sale.** The invoice cannot be saved when any item's base quantity exceeds available stock. No negative stock.
5. Selling from an expired lot is blocked. FEFO may split one item into several rows, one per lot.
6. Discount: per item as an amount, and on the whole invoice as an amount or a percentage. A discount that drops below cost shows a warning only.
7. Invoice number `INV-000123`, no gaps. In normal mode it runs continuously; in VAT registered mode the serial restarts per fiscal year. A voided invoice keeps its number and it is never reused.
8. While tax mode is off, `vat_total = 0`. VAT snapshot columns exist; the calculation arrives with REQ-028.
9. A non-zero `paid_amount` creates a payment (default account Cash) through an interface; the full payment feature is REQ-014.
10. Inactive retailers and inactive products cannot be used.
11. Void needs `invoice.void` and a reason. It restocks the goods (`sale_void` movement), reverses the linked payment and lowers the retailer due again. An invoice that has a Credit Note cannot be voided.
12. Print, POS and delivery are separate requirements.
13. `retailer_id` is required. A "counter customer" is decided in the POS requirement (REQ-016).

## Agreed scope
- Migrations and models for `invoices` and `invoice_items` and the number counters.
- New order screen (F2), invoice list (F1), invoice detail with void (F4).
- `InvoiceService::create()` and `::void()`, each one DB transaction.
- Snapshots: price, MRP, cost, due before, credit limit, VAT state.
- Balance sources: retailer (invoices increase due).

## Out of scope
- Payments beyond the creation interface (REQ-014), printing (REQ-015), POS (REQ-016), credit note (REQ-017), delivery (REQ-019), VAT calculation (REQ-028).
