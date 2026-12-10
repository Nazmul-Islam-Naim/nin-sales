---
id: 011
title: Stock
date: 2026-12-10
status: frozen
---

# Instruction 011: Stock

## Original request
Sheet requirement REQ-012 (source: PRD 3.4, data dictionary group 4, screens D5 to D8):
"Stock: lots by expiry, movements, stock list with low-stock alert, physical count and adjustment, damage, FEFO, the real StockMovementWriter"

User: "ok" to the card for REQ-012.

## Assumptions & corrections
1. Stock is always in the base unit. Total stock is the sum of the product's lot quantities; no separate total column.
2. Decreases use FEFO: earliest expiry first; lots without expiry are used oldest first. `decrease()` throws when stock is insufficient. Whether an invoice may take stock negative is decided in the invoice spec, which can turn that into a warning.
3. Opening stock arrives through Excel import (REQ-025) as `opening` movements. There is no form for opening stock here.
4. `StockMovement` is insert-only (no `updated_at`). A mistake is corrected by a reversing movement.
5. Adjustment needs `stock.adjust` (Manager and Admin) and a reason. "Adjust" on a count creates an `adjustment` movement and sets `adjusted = true` on the count row.
6. Damage reduces stock with a `damage` movement and takes `unit_cost` from the lot. The loss feeds the profit report later.
7. Low stock means total stock is less than or equal to `min_stock`. The dashboard (REQ-026) will call this service.
8. Expiry warning window: lots expiring within 30 days or already expired. 30 is a default, configurable in Settings later. Selling from expired lots is blocked, enforced in the invoice spec.
9. A count session lets the user enter several products at once; each product row is its own `StockCount` row.
10. Lot cost is used only for damage and reference. Profit uses average cost (earlier decision).
11. The product detail page (spec 006) gets its stock and movement sections, shown with `stock.view`.

## Agreed scope
- Migrations and models: `stock_lots`, `stock_movements`, `stock_counts`, `damages`.
- The real `StockMovementWriter` implementation replacing the fake from spec 010.
- Stock list (D5), count (D6), damage (D7), movement history (D8), product detail stock sections.
- Low-stock and expiry queries for later dashboards and reports.
- Audit logging: `stock.adjusted`, damage.

## Out of scope
- Opening stock form, Excel import (REQ-025).
- Sales and returns movement callers (invoice and return requirements).
- Supplier return movement (REQ-018), barcode scanning, location or bin tracking.
