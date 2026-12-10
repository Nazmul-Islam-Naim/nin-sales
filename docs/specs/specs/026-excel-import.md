---
id: 026
title: Excel import
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/026-excel-import.md
---

# Spec 026: Excel import

## Summary
A guided Excel import for the six starting datasets (products, retailers, suppliers, opening stock, retailer opening dues, supplier opening dues): download a template, upload, see a colour-coded preview with reasons, apply the valid rows, download an error report, and keep a permanent history.

## Problem & Goal
The business has years of existing products, customers and balances. Typing them by hand is slow and error-prone. Goal: a safe, repeatable way to load starting data that never overwrites existing records, tells the user exactly what is wrong on which row, and leaves a trail.

## Scope
In: page K7, history K8, six importers, template builder, validation, error report, `ImportLog`, audit, tests.
Out: update imports, undo, scheduled imports, transaction imports, image import.

## Analysis
- **Existing work:** specs 001 to 025. Models and validation rules for products and units (006), retailers and areas (007), suppliers (008); `StockMovementWriter::increase()` with type `opening` (011); opening due fields on retailers and suppliers (007, 008); VAT categories (024); audit (005); private upload handling pattern (017); settings (025). Six sample templates with guide sheets exist in `docs/import-templates/`.
- **Data:** `ImportLog` as in `docs/specs/data-dictionary.md`. The stored upload and the error report are files in private storage (`import_logs.file_path` and the existing `error_file_path`); one new nullable column `file_path` is added to `ImportLog`.
- **Risks:**
  1. Bad data corrupting live records. Mitigation: preview first, every row validated with the same rules as the normal forms, apply in one transaction, never update existing records.
  2. Importing twice. Mitigation: duplicate keys rejected; opening stock and opening dues are one-time and checked per row.
  3. Timeouts on shared hosting. Mitigation: 5,000 row cap, 500-row chunks, the heavy work is validation done once at upload and apply uses the already validated rows.
  4. Malicious files (formula injection, macros, oversized, zip bombs). Mitigation: extension and MIME check, size cap, values only, no evaluation, row cap enforced while reading, files stored privately with random names.
  5. A wrong template silently misreading columns. Mitigation: exact header check.
  6. Opening stock corrupting average cost. Mitigation: only sets average cost when the product has no stock and no purchases; otherwise the row is rejected.

## Design

### Data and files
`import_logs` per dictionary plus `file_path` (private storage). Uploaded file stored as `storage/app/private/imports/<random>.<ext>`; the error report is generated at preview and again after apply as `.xlsx` in the same folder. A new `ImportRow` is not stored: the validated rows are re-read from the file at apply time and re-validated against current data (fresh checks catch changes made between preview and apply).

### ImportService and importers
`ImportService::preview(type, file, user)` reads rows, checks headers, validates each row, writes an `ImportLog` (`previewed`, counts, error file) and returns the preview. `ImportService::apply(importLog, user)` re-reads and re-validates, then in one transaction applies valid rows through the existing services (never raw inserts), writes `import.completed`, sets counts and status `completed`; on exception sets `failed` with no data change. Each importer implements `headers()`, `validateRow(row, context)` and `applyRow(row)`.

Rules per type:
- **products** (columns of `products.xlsx`): required `sku`, `name_en`, `category`, `base_unit`, `mrp`, `wholesale_price`; `sku` and `barcode` unique against the database and the file; `large_unit` and `large_unit_qty` both or neither; `wholesale_price <= mrp` gives a warning not an error; `vat_category` must exist when tax mode is not off (and is ignored with a note when it is off); `track_expiry` and `show_on_website` Y or N; category, brand and base unit created when missing; creates `Product` and `ProductUnit` rows.
- **retailers:** required `shop_name` and `phone` (normalised, unique); `code` auto when empty; `area` created when missing; `credit_limit` default 0, not negative.
- **suppliers:** required `name` (unique, near-duplicate warning as in spec 008); `code` auto when empty.
- **opening_stock:** required `sku`, `quantity` (> 0), `unit_cost` (>= 0); `sku` must exist; product must have no `opening` movement; `expiry_date` required when the product tracks expiry (a date already in the past is allowed but shows a warning, since expired stock may exist); calls `StockMovementWriter::increase(..., type: opening, ...)`; sets `avg_cost` when stock and purchases are empty.
- **retailer_due:** required `retailer_phone` (must match an existing retailer), `due_amount` > 0, `as_of_date` not in the future; the retailer's `opening_due` must be zero; sets `opening_due` and `opening_date`.
- **supplier_due:** same by `supplier_name`.

Rows inside one file that repeat a key are rejected from the second occurrence on.

### Preview screen (K7, `import.run`)
Steps shown as a short stepper: choose type, download template (built live so dropdown values such as categories, VAT categories and areas are current), upload, preview, apply. The preview shows counts (total, valid, rejected, warnings) and a table of rows with status icon plus text, valid rows neutral, rejected rows red with the reason (never colour alone), warnings amber. Buttons: "Download error report", "Apply N valid rows" (disabled when zero), "Cancel". After apply: result summary and a link to the history. A note shows the recommended order and blocks with a clear message when a dependency is missing.

### History screen (K8, `import.view`)
List of imports: time, user, type, file name, total, success, failed, status, error report link; permission-checked downloads.

### Limits and security
`.xlsx` or `.csv`, 5 MB, 5,000 rows (reading stops and the file is rejected beyond that); extension and content check; cells read as values only; files private; downloads through a permission-checked route.

### Permissions and audit
`import.run`, `import.view`. `import.completed` audit record (type, file name, total, success, failed, import log id) written inside the apply transaction.

## Acceptance & Test criteria
1. The sample templates in `docs/import-templates/` import cleanly after the example rows are replaced (one test per type).
2. Preview saves no business data: row counts of products, retailers, suppliers, stock and dues are unchanged after upload.
3. A file with one bad row among ten applies nine rows and the error report lists the bad row number and reason.
4. A duplicate `sku`, `barcode`, retailer phone or supplier name (in the database or twice in the file) is rejected and existing records are not modified.
5. Re-importing the same products file rejects every row and changes nothing; the same for opening stock and dues.
6. Opening stock creates one lot and one `opening` movement per row, sets average cost only for products without stock or purchases, requires expiry for tracking products, and refuses zero or negative quantity.
7. Opening due sets `opening_due` and `opening_date`, refuses a future date, an unknown retailer or supplier, and a non-zero existing opening due.
8. Missing category, brand and area are created; an unknown VAT category rejects the row.
9. Apply runs in one transaction: a forced failure on the last row leaves nothing saved and marks the log `failed`.
10. Data changed between preview and apply is re-validated at apply (a SKU created meanwhile is rejected then).
11. A file with wrong headers is refused with "wrong template" and no preview; a file over 5 MB or 5,000 rows is refused; a formula cell is read as a value and never evaluated.
12. Every apply writes `import.completed` and an `ImportLog` row with correct counts; a failed audit write rolls the apply back.
13. Without `import.run` the page and apply are 403; without `import.view` the history and downloads are 403; there is no public file URL.
14. The preview marks rejected rows with an icon and a text reason, not colour alone.

## Deploy notes
- Migration adds `import_logs.file_path`; seeder adds `import.run` and `import.view` (Admin and Manager by default through the Manager rule of spec 003; Accountant gets `import.view` only).
- Needs a PHP spreadsheet reader (for example PhpSpreadsheet or OpenSpout); choose one that works with the host's memory limit and stream rows rather than loading the whole file.
- Raise `upload_max_filesize` and `post_max_size` to at least 6 MB if the host default is lower.
- Keep the sample templates in the repository (`docs/import-templates/`) and generate downloads from the template builder so dropdown values are current.

## Open questions
1. Should `.csv` with Bangla text require UTF-8 with BOM from Excel? The page will say "save as CSV UTF-8"; confirm real files from the owner.
2. Do you want an update-by-file import for prices later? Assumed no.
3. Maximum rows needed in the first load (5,000 assumed): how many products and retailers do you have?
