---
id: 006
title: Product master
date: 2026-12-10
status: frozen
---

# Instruction 006: Product master

## Original request
Sheet requirement REQ-007 (source: PRD 3.2 and 3.3, data dictionary group 3, screens D1 to D4):
"Product master: categories, brands, products, multiple units with MRP and wholesale price, barcode, VAT category pick, min stock, expiry switch, image"

User: "ok" to the card for REQ-007.

## Assumptions & corrections
1. Exactly one base unit per product (`qty_in_base = 1`). Larger units are optional, at most 3 units in total.
2. SKU is generated (for example `P-000123`) when left empty; a typed SKU must be unique.
3. One image per product, max 2 MB, JPG, PNG or WebP, stored resized with a thumbnail. Products work without an image.
4. VAT category is only a dropdown here; categories and rates are managed in REQ-028. The field is hidden while tax mode is off.
5. `avg_cost` is updated only by purchases, never edited by hand. It starts at 0 and is never sent to the browser without `product.view_cost` (stripped on the server).
6. A product with any transaction cannot be deleted, only deactivated. A product with none may be soft-deleted.
7. `wholesale_price <= mrp` is checked; a violation shows a warning but does not block saving.
8. Excel import (REQ-025) is separate and will reuse the model and validation built here.
9. No variants: size or flavour is a separate product.
10. Barcode is optional and unique across all units.

## Agreed scope
- Migrations and models: `categories`, `brands`, `products`, `product_units`.
- Category and brand screens (D4), product list (D1), product form (D2), product detail with price history (D3, stock parts left for the stock requirement).
- `product.price_changed` audit log on every MRP or wholesale price change.
- A fast product lookup service (name, SKU, barcode) for order and POS screens.

## Out of scope
- Stock quantities, lots, movements, counts, damage (REQ-012).
- Purchase and average cost calculation (REQ-011).
- VAT categories and rates (REQ-028), Excel import (REQ-025), public website (Phase 2).
