---
id: 011
title: Stock
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/011-stock.md
---

# Spec 011: Stock

## Summary
Quantity tracking in base units through lots (grouped by expiry date) and an insert-only movement history, with a stock list, low-stock and expiry views, physical count with adjustment, damage entry, and the real `StockMovementWriter` that purchases, sales and returns will call.

## Problem & Goal
The business must know what is on the shelf, what is running out, what is about to expire, and what happened to every unit. Goal: one trustworthy place that changes stock, where every change is a recorded movement, sells the earliest-expiring goods first, and can be counted and corrected with a trail.

## Scope
In: tables, models, writer implementation, services, screens D5 to D8, product detail stock sections, tests.
Out: opening stock import (REQ-025), callers for sales and returns (their requirements), location tracking.

## Analysis
- **Existing work:** specs 001 to 010. Spec 010 defined the `StockMovementWriter` interface and a test fake; this spec supplies the real class. Spec 006 `ProductLookup` and products with `track_expiry` and `min_stock`. Permissions `stock.view`, `stock.adjust`, `damage.create` from spec 003.
- **Data:** `StockLot`, `StockMovement`, `StockCount`, `Damage` exactly as in `docs/specs/data-dictionary.md` group 4. No schema change.
- **Risks:**
  1. Stock and lots disagree with the movement history. Mitigation: only `StockMovementWriter` writes lots and movements, in one transaction; a consistency check (`stock:verify`) compares lot sums with movement sums per product and reports differences.
  2. Race conditions when two users sell the same item. Mitigation: lock the affected lots with `lockForUpdate()` inside the transaction before decreasing.
  3. Rounding and unit mistakes. Mitigation: base units only, `decimal(14,3)`, conversion done once in the caller via `UnitConverter` (spec 006).
  4. Many lots slowing lists. Mitigation: aggregate in the database with an index on (`product_id`, `expiry_date`).
  5. Negative stock hiding errors. Mitigation: the writer refuses by default; any caller that wants to allow negative stock must say so explicitly and the allowance is logged.

## Design

### Data
Tables per dictionary. Indexes: `stock_lots(product_id, expiry_date)`, `stock_movements(product_id, created_at)`, `stock_movements(ref_type, ref_id)`, `stock_counts(product_id, count_date)`. Lots are never deleted; a lot at zero stays for history. `StockMovement` has no update path (model throws on update and delete, same guard as spec 005).

### The writer (`StockMovementWriter`)
- `increase(ProductUnit|Product, baseQty, ?expiryDate, type, ref, ?unitCost, note)`: finds or creates the lot for (`product_id`, `expiry_date`, `purchase_item_id`), adds the quantity, writes one movement with a positive quantity.
- `decrease(Product, baseQty, type, ref, note, allowNegative = false)`: locks the product's lots in FEFO order (earliest expiry first, nulls last by creation), takes quantity lot by lot, writes one movement per lot touched with negative quantity; throws `InsufficientStock` when the total is short unless `allowNegative` is true (then the remainder goes to a lot with a negative quantity and the movement note records it).
- `currentStock(Product): string` returns the sum of lot quantities (decimal string).
- `lotsFor(Product)`: lots ordered FEFO with quantity and expiry, for screens.
- Movement types as in the dictionary: `opening`, `purchase`, `purchase_void`, `sale`, `sale_void`, `return_in`, `supplier_return`, `damage`, `adjustment` (`purchase_void` added in dictionary v5 so a voided purchase is visible in stock history, like `sale_void`).
- All methods must be called inside a transaction (same rule as the audit service).

### Services
- `StockCountService`: `startSession(date)`, `addRow(product, countedQty, reason?)` stores `system_qty` at that moment and `difference`; `adjust(row)` requires `stock.adjust`, creates an `adjustment` movement through the writer for the difference (increase or decrease, with the lot rules: increases go to the earliest-expiry open lot or a no-expiry lot, decreases follow FEFO), sets `adjusted = true`, and calls `AuditService::record('stock.adjusted', ...)` with before, after and reason, all in one transaction. A row can be adjusted once.
- `DamageService::create(product, lot, qty, reason, note)`: requires `damage.create`; decreases the chosen lot (or FEFO when none chosen) with a `damage` movement, stores `unit_cost` from the lot, and logs the action.
- `StockQuery`: `lowStock()` (total <= `min_stock` and `min_stock > 0`), `expiringSoon(days = 30)`, `expired()`, `stockValue()` (quantity x lot cost, restricted to users who can view cost), `totals(array $productIds)` for lists (one grouped query).

### Screens
- **D5 Stock list** (`stock.view`): product, category, total stock in base unit (and in the larger unit for convenience, for example "5 carton 3 piece"), min stock, status chip (OK, low, out of stock; icon plus text), nearest expiry and lot count; filters: low stock, out of stock, expiring soon, expired, category; search by name, SKU, barcode; click opens the product detail.
- **D6 Physical count** (`stock.adjust`): a session table where the user searches a product, enters the counted quantity and a reason; rows show system quantity and the difference (colour plus sign and text); "Adjust" per row or "Adjust all differences" with a confirmation listing the effects; counts without adjustment are kept as records.
- **D7 Damage** (`damage.create`): list plus new damage form (product, lot picker showing expiry and quantity, quantity, reason from broken, expired, lost, other, note), shows the loss value (quantity x lot cost) only to users with `product.view_cost`.
- **D8 Movement history** (`stock.view`): filters by product, type, source, date range; columns: time, product, type label, quantity with sign, source link, user, note; read-only.
- **Product detail (spec 006 D3):** stock by lot (expiry, quantity), recent movements, stock chip.

### Localisation and format
Quantities show up to three decimals only when needed; labels per user language; dates per preference.

## Settings support (spec 025)
The expiry warning window (default 30 days) is read through `SettingService` key `expiry_warning_days` (spec 025).

## Import support (spec 026)
The Excel import (spec 026) loads opening stock only through `StockMovementWriter::increase()` with type `opening`, once per product.

## Acceptance & Test criteria
1. `increase()` creates or tops up the right lot and writes one positive movement; stock equals the sum of lots.
2. `decrease()` takes from the earliest-expiry lot first, then the next; lots without expiry are used last or oldest first as specified; one movement per lot touched.
3. `decrease()` with insufficient stock throws `InsufficientStock` and changes nothing; with `allowNegative` it succeeds and the allowance is noted on the movement.
4. Two concurrent decreases cannot oversell the same lot (test with locking).
5. Calling the writer outside a transaction throws.
6. Movements cannot be updated or deleted (model guard and no routes).
7. A count row stores the system quantity at entry time; adjusting creates exactly one `adjustment` movement for the difference, sets `adjusted`, writes `stock.adjusted` in the same transaction, and cannot be repeated.
8. Only users with `stock.adjust` can adjust; a forged request is rejected.
9. Damage reduces stock from the chosen lot, stores the lot cost, and shows the loss value only with `product.view_cost`.
10. `lowStock()`, `expiringSoon()` and `expired()` return the right products and lots for crafted data; `totals()` runs in a constant number of queries.
11. `stock:verify` reports no difference on consistent data and flags a deliberately corrupted lot.
12. Purchase void (spec 010) works end to end with the real writer: stock returns to the earlier level.
13. Users without `stock.view`, `stock.adjust` or `damage.create` get 403 and see no menu entry.
14. Feature tests cover items 1 to 13.

## Deploy notes
Run migrations. Schedule `stock:verify` weekly (optional) in `routes/console.php`; it only reports, never changes data.

## Open questions
- Should the stock list also show the value of stock at cost (visible with `product.view_cost`)? Assumed yes as a header total.
- Is the 30 day expiry window right for the products sold? Assumed yes, configurable later.
