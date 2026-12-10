---
id: 024
title: VAT and tax mode
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/024-vat-and-tax-mode.md
---

# Spec 024: VAT and tax mode

## Summary
A configurable tax layer: a tax mode (off by default), VAT categories with dated rate history, a prices-include-VAT switch, and real VAT calculation on invoices, credit notes and purchases, with the BIN and VAT lines on printed documents. Nothing changes for the business until the owner switches a mode on.

## Problem & Goal
The owner is not sure which VAT rules apply and may need VAT later. Goal: build the structure now so turning VAT on is a settings decision, never a code change, while keeping every past document exactly as it was issued and keeping a permanent trail of each tax setting change. Wrong VAT is a legal risk, so the default is off, rates are data, and the draft status of statutory layouts is explicit.

## Scope
In: tables, services, screens K2 and K3, calculation in specs 010, 012 and 014, print lines, the report data service, audit, tests.
Out: the report page and return filing, supplementary duty, advance tax, several rates on one item, e-invoicing, automatic NBR rate updates.

## Analysis
- **Existing work:** specs 001 to 023. `products.vat_category_id` exists as a plain nullable integer (006). Invoice, invoice item, credit note and purchase tables already carry VAT snapshot columns that stay zero (012, 014, 010). Print reads company settings and prints BIN only when tax mode is on (015). The `settings` table exists (015). Gapless numbering uses `number_counters` (012).
- **Data:** `VatCategory`, `VatRateHistory`, `Setting` as in `docs/specs/data-dictionary.md` group 9. New: `retailers.bin` (nullable). Foreign key `products.vat_category_id` to `vat_categories.id`.
- **Risks:**
  1. Wrong or outdated seeded rates. Mitigation: seeds are labelled starting data; the mode-on confirmation and the K3 page both say rates must be verified; no rate is used while mode is off.
  2. Old documents changing when rates or modes change. Mitigation: every document stores rate, category name, mode and the include-VAT flag at creation; calculation code never re-reads current rates for existing documents (credit notes read the original item snapshot).
  3. Rounding drift between lines and totals. Mitigation: one `VatService` computes lines, totals are sums of rounded lines, and a test asserts the invoice total equals the sum of its lines.
  4. Invoice number collision when switching to registered mode. Mitigation: in registered mode the invoice number includes the fiscal year (see Design).
  5. Switching mode mid-year confusing reports. Mitigation: each document stores its mode; reports group by the stored mode.
  6. Statutory layouts being wrong. Mitigation: layouts are marked draft and the open questions list what a consultant must confirm.

## Design

### Data
- `vat_categories`: `id, name (unique), is_exempt, is_active`. Seeded with Standard, Trading stage, Wholesale, Zero, Exempt, each with one history row dated 2000-01-01 (rates 15, 5, 1.5, 0, none). Exempt has no rate rows.
- `vat_rate_histories`: `id, vat_category_id, rate, effective_from, created_by`; unique (`vat_category_id`, `effective_from`); insert-only (no update or delete path; model throws like the audit models).
- `settings` keys used: `tax_mode` (off, registered, turnover; default off), `prices_include_vat` (0 or 1), `turnover_tax_rate` (default 4.00), `bin` (seller BIN).
- `retailers.bin` varchar(20) nullable.
- `products.vat_category_id` becomes a foreign key (nullable, restrict on delete). A category with products or documents cannot be deleted, only deactivated.

### TaxSettings and VatService
`TaxSettings` is a read-only accessor with `mode()`, `pricesIncludeVat()`, `turnoverRate()`, `sellerBin()`, cached per request. When `mode() === off` `VatService` returns zero VAT immediately.

`VatService`:
- `rateFor(VatCategory $category, Carbon $date): ?string` returns the rate in force on the date (latest `effective_from <= date`), or null when exempt or when no row exists.
- `calculateLines(array $lines, ?Money $invoiceDiscount, Carbon $date): VatResult` where each line has net amount after line discount, category and base quantity. The invoice discount is split across lines in proportion to value, the remainder going to the last line. For each line with rate `r`: exclusive mode `vat = round(base x r / 100, 2)`, inclusive mode `vat = round(base x r / (100 + r), 2)`, half up. Result: per-line `vat_category_name`, `vat_rate`, `vat_amount`, and `vat_total` = sum of rounded lines. Lines with no category or exempt category get rate 0 and an "Exempt" or empty label.
- `invoiceTotal(subtotalAfterDiscount, vatTotal, includes)`: exclusive: `total = subtotalAfterDiscount + vatTotal`; inclusive: `total = subtotalAfterDiscount` (VAT is inside, `vat_total` is informational).
- Turnover mode: `calculateLines` returns zero VAT and the invoice shows no VAT lines; `vat_mode_snapshot = turnover`.

### Invoice (amends spec 012)
`InvoiceService::create()` calls `VatService::calculateLines()` in step 4, using the invoice date; item rows store `vat_category_name`, `vat_rate`, `vat_amount`; the invoice stores `vat_total`, `vat_mode_snapshot` and `prices_include_vat` snapshot. Invoice number in registered mode is `INV-<fiscal_year>-<serial>`, for example `INV-2026-2027-000123`, with `fiscal_year` and `serial` stored and unique per pair; in the other modes it stays `INV-000123` from the plain counter. The fiscal year runs 1 July to 30 June and is derived from the invoice date. Each counter keeps its own sequence, so switching modes never reuses a number.

### Credit note (amends spec 014)
For each returned item, VAT is the proportional share of the original item: `vat = round(orig.vat_amount x returned_base_qty / orig.base_qty, 2)`; when the cumulative returned quantity equals the original quantity, the final return takes `orig.vat_amount` minus the VAT of earlier returns. The credit note stores the original snapshot rate and category name and the original invoice's inclusive flag; total follows the same rule as the invoice (exclusive: line value plus VAT; inclusive: line value). Number stays `CN-000001` until the consultant confirms a Mushak 6.7 numbering (open question).

### Purchase (amends spec 010)
`unit_cost` is entered without VAT. In registered and turnover modes each item shows a VAT field suggested as `unit_cost x quantity x rate / 100` from the product category and editable to match the supplier's invoice; purchase `vat_total` is the sum and `total = subtotal + vat_total`. The supplier due includes the VAT. Stock cost per base unit: registered mode `line_total / base_qty` (input VAT is claimable and kept out of cost); turnover mode `(line_total + vat_amount) / base_qty`; off mode has no VAT field. The average cost recompute rules of spec 010 (including void) use this effective cost. Input VAT is stored on the purchase and feeds `VatReportData`.

### Print (amends spec 015)
In registered mode the invoice and credit note print: seller name and BIN, retailer BIN when present, a VAT column or per-line rate, VAT total, and the total; inclusive prices show "VAT included". Draft Mushak 6.3 (invoice), 6.7 (credit note) and 6.8 (debit note, structure only) templates carry a footer "Draft layout: confirm with your VAT consultant". Off and turnover modes print no VAT or BIN lines.

### Settings screens
- **K2 VAT setting** (`settings.vat`): tax mode choice with a short plain explanation for each mode; the include-VAT switch; the turnover rate (turnover mode only); the seller BIN (required for registered mode; digits only, 9 to 13 long). Enabling registered or turnover mode first shows a confirmation: "Rates and rules must be confirmed with your VAT consultant. Existing documents will not change." Saving writes `vat.mode_changed` (old, new) or `vat.settings_changed` (the other fields) in the same transaction.
- **K3 VAT categories and rates** (`settings.vat`): category list with the current rate and status; add a category (name, exempt flag); add a new rate (rate, effective date, not before today minus 30 days, warning when in the past) writing `vat.rate_changed` (category, old rate, new rate, effective date); history list per category, read-only.
- Product form (spec 006) gets the real category picker, hidden when mode is off; a change writes `vat.product_category_changed` (product, old, new).
- Retailer form (spec 007) gets an optional BIN field, shown in registered mode only.

### Report data (for REQ-027)
`VatReportData::month(YYYY-MM)` returns: output VAT (sum of `invoices.vat_total` minus credit note VAT for non-void documents of the month with registered snapshot), input VAT (sum of `purchases.vat_total` for registered purchases, minus supplier-return VAT), net payable, and turnover tax (net sales times turnover rate for turnover-mode documents). Voided documents are excluded.

### Permissions and audit
`settings.vat` for K2 and K3. Audit actions: `vat.mode_changed`, `vat.settings_changed`, `vat.rate_changed`, `vat.product_category_changed`, each in the same transaction as the change.

## Acceptance & Test criteria
1. With mode off (default) no VAT field, column or print line appears anywhere and all VAT columns are zero; existing tests of specs 010, 012 and 014 pass unchanged.
2. `rateFor` returns the latest rate effective on the date, null for exempt categories, and changes at the effective date boundary.
3. Exclusive example: 1000 at 15% gives VAT 150 and total 1150; inclusive example: 1150 at 15% gives VAT 150.00 and total 1150.
4. Rounding: per-line half-up rounding, `vat_total` equals the sum of line VAT, and invoice total equals the sum of line totals (test with awkward values, for example three lines of 33.33).
5. The invoice discount is shared proportionally with the remainder on the last line and the shares sum exactly to the discount.
6. A new rate added later does not change any existing invoice, credit note or purchase (snapshot assertion).
7. A credit note takes its VAT from the original item snapshot; two partial returns plus a final one sum exactly to the original item VAT.
8. Registered mode: invoice number includes the fiscal year, serials restart on 1 July, numbers never collide with earlier plain-mode numbers, and a parallel test of 20 invoices stays gapless.
9. Registered mode cannot be enabled without a valid seller BIN; the BIN must be digits only and 9 to 13 long.
10. Turnover mode shows no VAT on documents and `VatReportData` returns net sales times the rate.
11. Purchase cost: registered mode excludes input VAT from average cost, turnover mode includes it; supplier due includes VAT in both; voiding recomputes correctly.
12. Mode, settings, rate and product-category changes each write the matching audit record with old and new values in the same transaction (a failed log rolls back the change).
13. `rate_changed` and history rows cannot be edited or deleted (no route or action; test scans); a category in use cannot be deleted.
14. Enabling a mode shows the confirmation text; cancelling changes nothing.
15. Print: registered mode prints seller BIN, retailer BIN when present, VAT per line and total; inclusive prices show "VAT included"; draft Mushak layouts show the draft footer; cost and profit never appear.
16. `VatReportData` excludes voided documents and handles a month with documents in two modes by grouping on the stored snapshot.
17. Only users with `settings.vat` can open K2 and K3 (403 otherwise); product and retailer forms hide the VAT fields when mode is off.

## Deploy notes
- Migration adds the two VAT tables, seeds categories and rate history, adds the foreign key and `retailers.bin`; `tax_mode` is seeded as `off`.
- Add the permission `settings.vat` to the seeder (Admin and Accountant by default).
- Before switching a mode on in production the owner confirms rates and the seller BIN with a VAT consultant.
- No cron, queue or extra service is needed.

## Open questions
1. Which mode applies to this business now? Default off until the consultant decides.
2. Confirm the seeded categories and rates and which category fits each product group.
3. Mushak 6.3, 6.7 and 6.8 exact field order, numbering and any required statements; layouts stay drafts until confirmed.
4. Is a turnover-tax taxpayer allowed to show VAT lines on invoices, and at which rate is turnover tax payable now (default 4% is an assumption)?
5. Should the credit note numbering in registered mode follow a fiscal-year pattern like invoices?
6. Treatment of purchases from suppliers who are not VAT-registered (no input VAT) is handled by leaving the VAT field at 0; confirm with the consultant.
