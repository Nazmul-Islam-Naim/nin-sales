---
id: 026
title: Excel import
date: 2026-12-10
status: frozen
---

# Instruction 026: Excel import

## Original request
Sheet requirement REQ-025 (source: PRD 3.14, data dictionary ImportLog, screens K7 and K8, templates in docs/import-templates):
"Excel import for products, retailers, suppliers, opening stock (with expiry), retailer opening due and supplier opening due, with template download, preview and validation, error report, and import history"

User: "ok" to the card for REQ-025, including the decision that an existing SKU is rejected (no update import).

## Assumptions & corrections
1. Two steps: upload reads and validates and saves nothing (status `previewed`); the confirm step applies the valid rows from the same stored file.
2. Invalid rows are skipped, valid rows are applied, and every invalid row is listed with its row number and reason in a downloadable error report. The apply step runs in one database transaction; if it fails midway nothing is saved.
3. Duplicates are rejected, never updated: product SKU or barcode, retailer phone, supplier name, and repeated keys inside the same file. Existing data is never changed by an import.
4. Opening stock and opening dues are one-time: a product that already has an `opening` movement, or a retailer or supplier whose opening due is not zero, is rejected for that row. Changes afterwards go through the normal forms with a reason.
5. Opening stock writes one lot and one `opening` movement per row through `StockMovementWriter`, and sets the average cost from `unit_cost` when the product has no stock yet. Products that track expiry require an expiry date; quantity must be positive.
6. Opening dues are positive amounts owed to the business (retailer) or by the business (supplier); `as_of_date` may not be in the future; the retailer's or supplier's `opening_due` and `opening_date` are set.
7. Missing categories, brands and areas are created; a VAT category name that does not match an existing category rejects the row (a rate is needed, so it is never created by import).
8. Limits: `.xlsx` or `.csv`, at most 5 MB and 5,000 rows. Apply works in chunks of 500 rows to respect shared hosting time limits but stays in one transaction.
9. Column headers must match the template exactly; otherwise the page says "wrong template" and no preview is produced.
10. Cells are read as values only: formulas and macros are never evaluated. Uploaded files are kept in private storage, never reachable by URL.
11. Each completed import writes `import.completed` (type, total, success, failed) and an `ImportLog` row; there is no undo, mistakes are fixed through the normal screens.
12. The page shows the recommended order: products then opening stock; retailers then retailer dues; suppliers then supplier dues; a missing dependency gives a clear message such as "import the products first".

## Agreed scope
- Import page (K7) and history (K8), `ImportService` with six importers, template builder, error report, `ImportLog` model.
- Audit: `import.completed`.
- Permissions `import.run` and `import.view`.

## Out of scope
- Update-by-file imports, undo or rollback of a completed import, scheduled or automatic imports, importing transactions (invoices, purchases, payments), image import.
