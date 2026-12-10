---
id: 024
title: VAT and tax mode
date: 2026-12-10
status: frozen
---

# Instruction 024: VAT and tax mode

## Original request
Sheet requirement REQ-028 (source: PRD 3.14 and section 9, data dictionary VatCategory, VatRateHistory, Setting, screens K2 and K3):
"Tax mode (off, VAT registered, turnover tax), VAT categories with effective-dated rate history, prices-include-VAT switch, VAT calculation on invoice, credit note and purchase, BIN on print"

User: "ok" to the card for REQ-028. Earlier user statements that apply: VAT is per product (a category on each product); the user is not sure about the VAT rules and wants Bangladesh market defaults, fully configurable, with history and an audit log of every change; do not hard-code rates.

## Assumptions & corrections
1. Tax mode defaults to off. While off, every VAT field is zero, hidden from screens and absent from print, exactly as the earlier specs behave. Changing the mode needs `settings.vat` and is audited.
2. No rate is hard-coded. Seeded categories (Standard 15%, Trading stage 5%, Wholesale 1.5%, Zero 0%, Exempt) are starting data only, to be confirmed with a VAT consultant or the current NBR order before tax mode is switched on. Switching a mode on shows a confirmation warning saying so.
3. A rate change adds a new `VatRateHistory` row with an effective date; rows are insert-only. The rate used on a document is the one in force on the document date, and the document keeps a snapshot, so later rate changes never alter old documents.
4. Registered mode: VAT is shown per line and in total on the invoice and credit note; invoice numbers carry the fiscal year (July to June); the seller BIN is required to enable the mode; the retailer BIN is optional and printed when present.
5. Turnover mode: no VAT lines on documents; a turnover rate setting (default 4%) feeds the monthly report data only (net sales times rate).
6. "Prices include VAT" switch: on means `wholesale_price` already contains VAT and VAT is extracted as `amount x rate / (100 + rate)`; off means VAT is added on top. The value used is snapshotted on each invoice.
7. Rounding: VAT is rounded half up to 2 decimals per line, then summed. The invoice discount is shared across lines in proportion to line value (remainder to the last line) before VAT.
8. Credit note VAT is the proportional share of the original invoice item VAT (same snapshot rate and category), with the final return of an item taking the remainder.
9. Purchase: `unit_cost` is entered without VAT. VAT field is shown only in registered and turnover modes, suggested from the product category and editable to match the supplier invoice. Registered mode: input VAT is kept out of stock cost. Turnover mode: VAT is part of cost. The supplier due always includes the VAT.
10. Mushak 6.3, 6.7 and 6.8 layouts are drafts: the structure and fields are built, but the exact forms must be verified by a consultant before paper copies are used; draft pages carry a visible "draft layout" note.
11. Retailers gain an optional `bin` column.
12. The monthly VAT report page belongs to REQ-027; this requirement provides the data service only.

## Agreed scope
- Migrations: `vat_categories`, `vat_rate_histories`, foreign key on `products.vat_category_id`, `retailers.bin`.
- `VatService` and a read-only `TaxSettings` accessor.
- Screens K2 (VAT setting) and K3 (VAT categories and rates).
- Real VAT calculation in invoice, credit note and purchase.
- BIN and VAT lines on print; Mushak draft layouts.
- Audit: `vat.mode_changed`, `vat.rate_changed`, `vat.product_category_changed`, `vat.settings_changed`.
- `VatReportData` service (output VAT, input VAT, turnover tax) for REQ-027.

## Out of scope
- The VAT report page and Mushak return filing (REQ-027 and Phase 2), supplementary duty and advance tax, multiple VAT rates on one item, e-invoicing integration, automatic rate updates from NBR.
