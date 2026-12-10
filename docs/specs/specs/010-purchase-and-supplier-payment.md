---
id: 010
title: Purchase and supplier payment
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/010-purchase-and-supplier-payment.md
---

# Spec 010: Purchase and supplier payment

## Summary
Direct purchase entry (no purchase order) that increases stock, updates the average cost of each product, records optional immediate payment, and supports paying a supplier later. Purchases and payments are never edited or deleted, only voided or reversed.

## Problem & Goal
The business buys goods from other companies, usually on credit, and later pays. The owner needs to know what was bought, at what cost, what is still owed and which account the money left. Goal: fast, error-resistant purchase entry that keeps stock, cost, supplier due and account balance consistent in one transaction.

## Scope
In: tables, models, screens E4, E5, E6, E8, services, balance sources, average cost, audit calls, tests.
Out: stock implementation (REQ-012), supplier return (REQ-018), VAT calculation (REQ-028), import.

## Analysis
- **Existing work:** specs 001 to 009. Product and units (006), supplier and its balance sources (008), accounts and their balance sources (009), audit (005), permissions (003). No purchase code exists.
- **Data:** `Purchase`, `PurchaseItem` and `SupplierPayment` as in `docs/specs/data-dictionary.md` group 5. No schema change.
- **Dependency note:** stock quantity changes are done by REQ-012. This spec defines `StockMovementWriter` (`increase(productUnit, baseQty, expiryDate, source)`, `decrease(...)`, `currentStock(product)`) and tests use a fake; the real class replaces it in REQ-012. Until then Purchase can be built and tested but not run end to end.
- **Risks:**
  1. Stock, cost, supplier due and account balance drifting apart. Mitigation: one `PurchaseService::record()` and one `void()` method, each a single DB transaction touching purchase, items, payment, stock, cost and audit.
  2. Average cost errors with mixed units. Mitigation: all cost maths in base units using `decimal(14,4)`; a single `AverageCost::next()` function with unit tests.
  3. Void breaking history when goods are already sold. Mitigation: refuse the void when current stock of any item would drop below zero (decision), and tell the user what to fix first.
  4. Double submit. Mitigation: disable the save button while saving and use an idempotency token in the form.
  5. Slow entry for long invoices. Mitigation: keyboard-first item grid with product lookup by name, SKU or barcode (spec 006 `ProductLookup`).

## Design

### Data
Tables per dictionary. Extra rules: `purchase_no` `PUR-000001` and `payment_no` `SPAY-000001` from counter rows inside the transaction. Indexes on `supplier_id`, `purchase_date`, `status`, `purchase_items.purchase_id`, `supplier_payments.supplier_id`.

### Services
- `PurchaseService::record(PurchaseData)`:
  1. Validate: active supplier, at least one item, quantities > 0, unit cost >= 0, expiry date present when the product tracks expiry, `paid_amount <= total`.
  2. Compute per item: `base_qty = quantity x qty_in_base`, `base_unit_cost = unit_cost / qty_in_base`, `line_total`; header `subtotal`, `vat_total` (0 while tax mode is off), `total`.
  3. Insert purchase and items.
  4. For each item, call `StockMovementWriter::increase(...)` and compute the new average cost with `AverageCost::next($oldStock, $oldCost, $baseQty, $baseCost)`; update `products.avg_cost`; when it changes call `AuditService::record('product.cost_changed', $product, ['avg_cost' => old], ['avg_cost' => new])`.
  5. If `paid_amount > 0`, create a linked `SupplierPayment` for that amount from the chosen account (default Cash).
  6. All in one `DB::transaction`; any failure rolls back everything.
- `PurchaseService::void(Purchase, reason)`: requires `purchase.void` and a reason; refused if already void or if an active supplier return exists for the purchase; checks that `StockMovementWriter::currentStock(product)` is at least the purchased base qty for every item (otherwise refuse with the names of the short products); reverses stock with a negative `purchase_void` movement per lot; recomputes `avg_cost` for each affected product from the remaining active purchase items in date order (never from audit entries, which are history only) and logs `product.cost_changed`; marks any linked immediate payment as reversed; sets `status = void`, `void_reason`, `voided_by`, `voided_at`; writes `purchase.voided`.
- `SupplierPaymentService::create(supplier, amount, account, date, purchase?, note)`: validates active supplier, amount > 0, active account; creates the payment, writes nothing else to stock; the supplier due falls and the account balance falls through balance sources. Overpayment (paying more than the supplier is owed) shows a warning and is allowed (it becomes an advance).
- `SupplierPaymentService::reverse(payment, reason)`: requires `supplier_payment.reverse`; sets `status = reversed` with reason and user; writes `payment.reversed`; the amount returns to the supplier due and the account.

### Balance sources
- Supplier side (spec 008): `PurchaseSource` (debit = active purchase totals) and `SupplierPaymentSource` (credit = active payments), both excluding void and reversed rows; `hasActivity` true when any row exists.
- Account side (spec 009): `SupplierPaymentAccountSource` (out = active payments for the account).

### Screens
- **E4 Purchase list** (`purchase.view`): number, supplier, date, supplier invoice number, total, paid, due, status badge (active or void, icon plus text); filters by supplier, date range, status; search by number or supplier invoice number.
- **E5 Purchase entry** (`purchase.create`): header (supplier, date, supplier invoice number, note), item grid (product lookup, unit, quantity, unit cost, expiry when needed, line total), live totals, "paid now" amount with account (default Cash), "due after this" shown, keyboard shortcuts (`Enter` adds a row, `F2` saves). Cost fields are visible only to users with `purchase.create` (the permission implies cost visibility for this screen).
- **E6 Purchase detail** (`purchase.view`): header, items with costs, payment history, "Void" with reason (needs `purchase.void`), void banner with reason, user and time.
- **E8 Supplier payment** (`supplier_payment.create`): list with filters and a create form (supplier with current due shown, amount, account with balance shown, date, optional purchase, note), "Reverse" with reason (needs `supplier_payment.reverse`).

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures. Costs to four decimals internally, two in display.

## Cash Book support
This spec's balance source also implements `entries(ids, from, to)` (spec 023) returning dated rows with description, in or out amount and a link to the source record.

## VAT support (spec 024)
VAT is calculated per spec 024: `unit_cost` is entered without VAT; in registered and turnover modes each item has an editable VAT field suggested from the product category; `total = subtotal + vat_total` and the supplier due includes the VAT. Effective cost per base unit is `line_total / base_qty` in registered mode (input VAT excluded) and `(line_total + vat_amount) / base_qty` in turnover mode; the average-cost recompute and void rules use this effective cost. With tax mode off the VAT field is hidden and zero.

## Ledger support (cross-check)
The purchase source and the supplier payment source of this spec also implement `SupplierBalanceSource::entries()` (spec 008): a purchase row is a debit (description `Purchase PUR-nnn`), a payment row a credit (`Payment SPAY-nnn`), each linking to its document; void and reversed rows are flagged so the ledger can hide them.

## Acceptance & Test criteria
1. Recording a purchase creates header and items, increases stock by `quantity x qty_in_base` per item (through the fake writer), and sets the supplier due (opening + purchase) accordingly.
2. Average cost: product with stock 10 at cost 100, purchase 10 more at cost 120, average cost becomes 110; with stock 0 or negative the new cost is used; a carton purchase converts to the base unit cost correctly.
3. Each average cost change writes `product.cost_changed` with old and new values in the same transaction.
4. `paid_amount > 0` creates exactly one linked supplier payment from the chosen account; `paid_amount > total` is rejected.
5. A product that tracks expiry requires an expiry date on its item; one that does not ignores it.
6. A purchase cannot be edited or deleted (no route, no Livewire action); void requires `purchase.void` and a reason, reverses stock, restores the average cost, reverses the linked payment, and writes `purchase.voided`.
7. Void is refused with the product names when stock would go below zero.
7b. Void is refused when an active supplier return (debit note, spec 018) exists for the purchase.
8. Supplier payment lowers the supplier due and the account balance; reverse restores both; overpayment shows a warning and creates an advance.
9. Inactive suppliers, products and accounts are not offered and are rejected server-side.
10. Any failure in stock, cost, payment or audit rolls back the whole purchase (test forces each failure in turn).
11. Double-clicking save creates one purchase only.
12. A user without the matching permission gets 403 and sees no menu entry; cost columns are hidden without `purchase.create` or `product.view_cost`.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run migrations. No extra settings. The stock requirement must ship together with or before enabling the purchase screens in production.

## Open questions
- Should the purchase screen offer barcode scanning for item entry now? Assumed yes through the same lookup, nothing special needed.
- Is a purchase order step ever wanted later? Not in Phase 1.
