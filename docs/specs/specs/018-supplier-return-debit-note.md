---
id: 018
title: Supplier return and debit note
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/018-supplier-return-debit-note.md
---

# Spec 018: Supplier return and debit note

## Summary
Return goods to a supplier against an original purchase. A debit note lowers what the business owes, takes the goods out of stock, and corrects the average cost. It can be voided but never edited or deleted.

## Problem & Goal
Damaged, expired or wrong goods are sometimes sent back to the supplier. The owner must record it so stock, supplier due and product cost all reflect reality. Goal: a safe return flow that cannot return more than was bought, cannot return goods that are no longer in stock, and keeps average cost honest.

## Scope
In: tables, models, services, screen E7, list and detail, balance source, average cost recomputation, audit, amendment of spec 010 void rules, tests.
Out: cash refunds, printing, VAT calculation, retailer returns.

## Analysis
- **Existing work:** specs 001 to 017. Purchase, items and the average cost routine (010), stock lots and writer (011), supplier balance sources (008), number counters (012), audit (005). Permission `supplier_return.create` exists in screens; `supplier_return.void` is added here to the permission seeder (spec 003). No supplier return code exists.
- **Data:** `SupplierReturn` and `SupplierReturnItem` as in `docs/specs/data-dictionary.md` group 5. `supplier_returns` also needs `void_reason`, `voided_by`, `voided_at` (added in dictionary v5); `reason` exists already.
- **Risks:**
  1. Returning goods already sold. Mitigation: check the originating lot holds at least the returned base quantity inside the transaction with a row lock; refuse otherwise with the lot and product named.
  2. Wrong average cost after a return. Mitigation: recompute from the remaining active purchase items and active returns in date order (the same function as the purchase void) and cover it with tests using mixed prices.
  3. Returning more than bought across several notes. Mitigation: remaining returnable quantity computed under row locks.
  4. Voiding a purchase that has returns. Mitigation: spec 010 `void` refuses when an active debit note exists; this spec adds the test.
  5. Unit mismatch. Mitigation: quantities in the purchased unit with `base_qty` computed by the converter.

## Design

### Data
`supplier_returns` and `supplier_return_items` per dictionary plus the void columns. Indexes: `supplier_returns(supplier_id, return_date)`, `supplier_returns(purchase_id)`, `supplier_return_items(purchase_item_id)`, unique `return_no`. Number `DN-000001` from the shared counters.

### Create flow (`SupplierReturnService::create(SupplierReturnData)`), one transaction
1. Validate: purchase is active; at least one item with quantity > 0; each quantity within the remaining returnable quantity (purchased minus active returns) under row locks.
2. For each item compute `base_qty`, `unit_cost` (the purchase item's cost), `line_total`; header `total`.
3. For each item check the originating lot (`stock_lots` for the purchase item) has at least `base_qty`; refuse otherwise.
4. Allocate the number; insert header and items.
5. Decrease stock through `StockMovementWriter::decrease(... type supplier_return, lot = originating lot ...)`.
6. Recompute `avg_cost` for each affected product from the remaining active purchase items and returns in date order; update and log `product.cost_changed` when it changes.
7. Write `AuditService::record('supplier_return.created', ...)`.
8. Commit. The supplier due drops through the balance source; an excess shows as an advance.

### Void flow (`SupplierReturnService::void(return, reason)`), one transaction
Requires `supplier_return.void` and a reason; refused if already void; puts the goods back with an `adjustment` movement (reference the debit note) into the same lots; recomputes average cost and logs changes; sets `status = void`, `void_reason`, `voided_by`, `voided_at`; writes `supplier_return.voided`.

### Spec 010 amendment
`PurchaseService::void` additionally refuses when any active supplier return exists for the purchase (message: void the debit note first). Add the matching acceptance test to spec 010's list (criterion 7b).

### Balance source (supplier)
`SupplierReturnSource` for spec 008: credit = sum of active debit note totals per supplier; `hasActivity` true when any exists.

### Screens
- **E7 New supplier return** (`supplier_return.create`): pick supplier then purchase (or arrive from the "Return" button on purchase detail E6); items table shows purchased, already returned, lot stock available and a return quantity input; reason field; live total and "supplier due after this return" with an advance note when it would go below zero; `F2` saves.
- **List** (`purchase.view`): number, date, supplier, purchase, total, status badge (icon plus text); filters by supplier, date, status.
- **Detail** (`purchase.view`): header, items, totals, due before and after, void banner when voided; "Void" for `supplier_return.void` with a reason dialog.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; costs shown only to users with cost permission.

## Ledger support (cross-check)
The supplier return source also implements `SupplierBalanceSource::entries()` (spec 008): one credit row per debit note (description `Debit note DN-nnn`), linking to it; voided notes are flagged so the ledger can hide them.

## Acceptance & Test criteria
1. Returning 3 of 10 purchased units creates a debit note, lowers the supplier due by `3 x unit_cost` and takes 3 base-unit quantities out of the originating lot.
2. Returning more than the remaining returnable quantity, counting earlier active notes, is rejected.
3. A return is refused when the originating lot holds less than the returned quantity (goods already sold), naming the product.
4. Average cost is recomputed after the return (test with two purchases at different costs) and `product.cost_changed` is logged when it changes.
5. A debit note larger than the supplier due leaves an advance with the supplier; no account balance moves.
6. A voided purchase cannot receive a debit note; a purchase with an active debit note cannot be voided.
7. Numbers `DN-000001` are gapless under 20 parallel creations; a failed transaction does not consume a number.
8. Void with a reason restores stock and supplier due, recomputes average cost, writes `supplier_return.voided`, and cannot be repeated.
9. Debit notes cannot be edited or deleted (no route or action; test scans).
10. Any failure in stock, cost or audit rolls back the whole return (test forces each failure).
11. Double-click save creates one debit note only.
12. Carton and piece conversions are correct.
13. Users without `supplier_return.create` or `supplier_return.void` get 403 and see no menu entry or button; cost values hidden without cost permission.
14. Feature tests cover items 1 to 13.

## Deploy notes
Run migrations and re-run the permission seeder (adds `supplier_return.void`). No extra settings.

## Open questions
- Does any supplier refund cash for returned goods? If yes, a later requirement can add "supplier refund received" into an account. Assumed no for Phase 1.
