---
id: 015
title: Print and printer profiles
date: 2026-12-10
status: frozen
---

# Instruction 015: Print and printer profiles

## Original request
Sheet requirement REQ-015 (source: PRD 3.14 printer settings, data dictionary PrinterProfile and Setting, screens K4 and print templates P1 to P3):
"Print and printer profiles: configurable printer profile (paper size, font, margin, logo, footer, shown fields) and browser-based templates for invoice, collection receipt and credit note"

User: "ok" to the card for REQ-015. Earlier decisions: thermal 58/80 mm and A4 both; the printer must be configurable so any model can be used; every reprint is logged.

## Assumptions & corrections
1. Printing uses the browser print dialog (HTML and CSS `@media print`). No driver and no server-side PDF library. Any thermal or normal printer works and Bengali conjuncts render correctly. "Save as PDF" is the browser's own option.
2. Several profiles may exist (for example "Counter 80mm", "Office A4"), one is the default, and the user can pick another at print time.
3. Thermal widths use `@page { size: <width>mm auto }`; custom width in mm. Font and margin come from the profile as CSS variables.
4. The first print is `copy_no = 1`. Each further print increases `copy_no` and the paper shows "REPRINT". Every print writes an `invoice.printed` audit record (`copy_no`, `is_reprint`), as decided earlier.
5. Invoice content: company name, address, phone, optional logo, invoice number and date, retailer, item rows, discount, total, paid, due, retailer's previous due and total due now. VAT and BIN lines appear only when tax mode is on.
6. Cost and profit never appear on any printout.
7. No QR code or barcode on paper in this phase.
8. Printouts use the user's chosen language, with a company default language setting from REQ-006.
9. `settings.printer` allows editing profiles. Printing needs `invoice.print` (or the matching view permission for receipts and credit notes).
10. The full Settings page comes in REQ-006, but the keys print needs (company name, address, phone, logo, BIN, default language) are created here with a small form.
11. Templates P4 to P7 (trip sheet, retailer ledger, purchase, cash book) arrive with their own requirements and reuse the same profiles.

## Agreed scope
- Migrations and models: `printer_profiles` and `settings` (key-value).
- Printer profile screen (K4) with test print and default flag.
- Print templates P1 invoice, P2 credit note, P3 collection receipt.
- Print buttons on invoice detail, payment list and collection result, credit note detail.
- Print logging and reprint marking.
- A small company-details form for the keys print needs.

## Out of scope
- Server-side PDF, QR and barcodes, label printing, direct printer drivers, emailing or messaging documents.
- Full Settings page (REQ-006) and the other templates P4 to P7.
