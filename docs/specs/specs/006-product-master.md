---
id: 006
title: Product master
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/006-product-master.md
---

# Spec 006: Product master

## Summary
Categories, brands and products with up to three units each (one base unit plus optional larger units), per-unit MRP, wholesale price and barcode, an expiry switch, min stock, an optional image, and a fast lookup used later by order and POS screens. Price changes are logged.

## Problem & Goal
Every later module (purchase, stock, invoice, POS) depends on a clean product catalogue. The business sells the same item by piece and by carton, so prices and conversions must live per unit. Goal: a catalogue that is quick to maintain, safe about cost visibility, and ready for barcode scanning.

## Scope
In: tables, models, screens D1 to D4, price-change logging, lookup service, image handling, tests.
Out: stock figures (REQ-012), purchase and average cost (REQ-011), VAT categories and rates (REQ-028), import (REQ-025), website (Phase 2).

## Analysis
- **Existing work:** specs 001 to 005 give layout, base components, login, permissions (`product.view`, `product.update`, `product.view_cost`) and `AuditService`. No product code exists.
- **Data:** `Category`, `Brand`, `Product`, `ProductUnit` exactly as in `docs/specs/data-dictionary.md` group 3. `vat_category_id` is a nullable column whose table arrives in REQ-028; until then it is stored as a plain nullable integer without a foreign key, and the key is added by REQ-028's migration.
- **Risks:**
  1. Cost leaks to staff who should not see it. Mitigation: `avg_cost` is removed from every query result and Livewire payload unless the user can `product.view_cost`; a test inspects the rendered HTML and component state.
  2. Unit conversion errors (decimal quantities). Mitigation: all quantities are `decimal(14,3)`, conversions use one helper `UnitConverter`, and tests cover carton to piece maths.
  3. Duplicate barcodes break scanning. Mitigation: database unique index across all units plus a clear validation message naming the product that already uses it.
  4. Deleting or changing units that already appear on invoices. Mitigation: a unit used by any transaction cannot be deleted or have `qty_in_base` changed (checked in the service; transactions arrive in later specs, so the check queries those tables when they exist and is covered by a test double now).
  5. Large images slowing pages. Mitigation: resize on upload, serve thumbnails in lists.

## Design

### Data
Tables per dictionary. Additional indexes: `products(name_en)`, `products(name_bn)`, `products(sku)` unique, `product_units(barcode)` unique, `product_units(product_id, unit_name)` unique. Soft deletes on `categories`, `brands`, `products`.

### Rules (service layer `ProductService`)
- `create` and `update` run in one transaction with their units; exactly one unit has `is_base = true` and `qty_in_base = 1`; other units need `qty_in_base > 1`; unit names unique per product; at most 3 units.
- Prices: `mrp` and `wholesale_price` are `decimal(14,2)`, both greater than 0; if `wholesale_price > mrp` the form shows a warning and asks to confirm, saving is still allowed.
- On any change to a unit's `mrp` or `wholesale_price`, call `AuditService::record('product.price_changed', $unit, $before, $after)` in the same transaction.
- `avg_cost` cannot be set through any form or API; only the purchase flow (REQ-011) writes it, together with `product.cost_changed`.
- Deactivate: `is_active = false` hides the product from order and purchase pickers but keeps history. Delete: allowed only when the product has no transactions; soft delete.
- Category tree: two levels recommended, any depth allowed, a category cannot become its own ancestor; a category with products or children cannot be deleted. Brands: same delete rule.

### Lookup service (`ProductLookup`)
`search(string $term, int $limit = 20)`: matches SKU exactly, barcode exactly (returns that unit first), then name (Bangla or English, prefix then contains). Returns product, matched unit, MRP, wholesale price, base-unit conversion. Designed to be called from order and POS screens (one query, indexed, active products only).

### Screens
- **D4 Category and Brand** (`product.update`): two tabs, list with search, add and edit in a side panel, parent category picker, sort order, soft delete with the in-use rule.
- **D1 Product list** (`product.view`): thumbnail, SKU, name (language-aware), category, brand, base unit, wholesale price and MRP of the base unit, status badge, `avg_cost` column only with `product.view_cost`, stock column left as a placeholder until REQ-012. Search (name, SKU, barcode), filters (category, brand, active, expiry-tracked), compact and comfort density, pagination.
- **D2 Product form** (`product.update`): English name, Bangla name, SKU (auto when empty), category, brand, base unit name and price block, "add larger unit" (name, quantity in base, MRP, wholesale price, barcode), barcode per unit, VAT category (hidden when tax mode is off), min stock (base unit), track-expiry switch, show-on-website switch, image upload with preview, description, active switch. Inline validation, warning chip for wholesale above MRP, `Ctrl+S` saves.
- **D3 Product detail** (`product.view`): data, units and prices, price history list from `audit_logs` (who, when, old and new), average cost block shown only with `product.view_cost`. Stock and movement sections appear in REQ-012.

### Images
Stored under `storage/app/public/products/{id}/`, original resized to 1200 px max and a 200 px thumbnail, validated by MIME and size, filename randomised. Replaced images are deleted from disk.

### Permissions
`product.view`, `product.update`, `product.view_cost`, `product.price_changed` is not a permission but an audit action. Price editing in the product form needs `product.update`.

## VAT support (spec 024)
The `vat_category_id` column becomes a real foreign key to `vat_categories` in spec 024's migration. The product form shows a category picker only when tax mode is not off; a change writes `vat.product_category_changed`. A product's category can be left empty (no VAT).

## Import support (spec 026)
The Excel import (spec 026) creates products and units through the same service and validation as the product form; it never updates an existing product.

## Acceptance & Test criteria
1. A user with `product.update` creates a product with a base unit and a carton unit; the carton's `qty_in_base` converts correctly in `UnitConverter`.
2. Exactly one base unit per product is enforced; a second base unit or a missing one is rejected.
3. Empty SKU gets a generated unique SKU; a duplicate SKU or barcode is rejected with the name of the clashing product.
4. Changing MRP or wholesale price writes exactly one `product.price_changed` row with old and new values in the same transaction; changing other fields does not.
5. A user without `product.view_cost` never receives `avg_cost`: it is absent from the HTML, from Livewire component state and from exports (asserted by tests).
6. `wholesale_price > mrp` shows the warning and still saves after confirmation.
7. A product with transactions (test double) cannot be deleted or have a unit removed; it can be deactivated and then disappears from pickers.
8. A category cannot be its own ancestor and cannot be deleted while it has products or children.
9. `ProductLookup::search` finds a product by exact barcode, exact SKU, Bangla name prefix and English name; results for inactive products are excluded; the query uses indexes (verified with `EXPLAIN` in a test).
10. Image upload rejects wrong types and files over 2 MB, stores a resized copy and thumbnail, and removes the old files on replace.
11. List search, filters and pagination work, and the cost column is hidden for users without the permission.
12. Users without `product.view` or `product.update` get 403 on the matching screens and see no menu entry.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run `php artisan storage:link`. The `gd` extension is required (already in spec 001). Make sure `storage/app/public` is writable.

## Open questions
- Is a hard cap of 3 units per product right, or does any item need more? Assumed 3.
- Should the product list show stock now as zero or leave the column out until REQ-012? Assumed leave it as a placeholder.
