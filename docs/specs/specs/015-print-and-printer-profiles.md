---
id: 015
title: Print and printer profiles
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/015-print-and-printer-profiles.md
---

# Spec 015: Print and printer profiles

## Summary
Browser-based printing with configurable printer profiles (paper, font, margin, logo, footer, shown fields) and templates for the invoice, the collection receipt and the credit note. Each print is logged and reprints are clearly marked.

## Problem & Goal
Documents must come out on whatever printer the shop owns, small thermal rolls at the counter and A4 in the office. Goal: one flexible print layer with no drivers, correct Bengali text, and honest reprint tracking, reused by every later document.

## Scope
In: tables, models, profile screen with test print, templates P1 to P3, print logging, company details form, tests.
Out: server-side PDF, QR or barcode, other templates (P4 to P7), the full Settings page.

## Analysis
- **Existing work:** specs 001 to 014. Invoice (012), payment (013), credit note (014) carry "print" button slots. Audit service (005) provides `invoice.printed`. Fonts and tokens from spec 001. No print code exists.
- **Data:** `PrinterProfile` and `Setting` exactly as in `docs/specs/data-dictionary.md`. No schema change. Print counting uses `audit_logs` for history plus a `print_count` integer column on `invoices`, `payments` and `credit_notes` so the next `copy_no` needs no log scan (columns added in dictionary v5).
- **Risks:**
  1. Browsers differ in how they honour `@page` size and margins. Mitigation: the Test print page prints a ruler and sample text; documentation tells the user which browser print options to set (margins "None" or "Default", scale 100%, headers and footers off).
  2. Thermal paper cuts long receipts or wraps Bengali awkwardly. Mitigation: fixed font stack (Noto Sans Bengali and Fira Sans), word-break rules, and a narrow-width layout (single column) for 58 mm.
  3. Reprint abuse. Mitigation: every print is logged with `copy_no`; paper shows "REPRINT" from the second print.
  4. Cost leaking onto paper. Mitigation: templates read from a print-specific view model that never includes cost fields (tested).
  5. Logo too big or heavy. Mitigation: resized on upload to a small version for printing.

## Design

### Data
- `printer_profiles` per dictionary (`name` unique, `paper` mm58|mm80|a4|custom, `width_mm`, `font_size_pt`, `margin_mm`, `show_logo`, `footer_text`, `copies`, `visible_fields` json, `is_default`). Exactly one default (enforced in the service layer).
- `settings` key-value per dictionary. Keys used here: `company_name`, `company_address`, `company_phone`, `logo_path`, `bin`, `default_language`.
- `print_count` smallint default 0 added to `invoices`, `payments`, `credit_notes`.

### Services
- `PrintService::viewModel($document, $profile)` builds a read-only structure from the document (never includes cost, profit or internal flags), honours `visible_fields`, and returns lines ready for a template.
- `PrintService::recordPrint($document)`: inside a transaction, increments `print_count`, and writes `AuditService::record('invoice.printed', $document, [], ['copy_no' => n, 'is_reprint' => n > 1])` (the action name covers all printed documents; `entity_type` tells which). Called when the print page is opened for real printing, not for Test print.
- `PrinterProfileService`: create, update, delete (not the last profile, not the default unless another is made default), set default.

### Templates (Blade, shared base layout)
- **P1 Invoice:** thermal 58 mm, thermal 80 mm and A4 variants chosen by profile paper. Header (logo, company, address, phone, BIN when tax mode on), invoice number and date, retailer name and phone, item table (name, quantity and unit, price, line total), subtotal, discount, VAT lines when on, total, paid now, due this invoice, retailer previous due and total due now, footer text. "REPRINT" band on copies after the first.
- **P2 Credit note:** same structure, items returned, total credit, retailer due after.
- **P3 Collection receipt:** thermal, company header, receipt (payment) number and date, retailer, amount, account name (not the bank number), due after, footer.
- All templates use `@media print` rules: hide navigation, set `@page`, avoid page breaks inside rows, repeat table headers on A4.

### Screens
- **K4 Printer Profile** (`settings.printer`): profile list with default badge; form with name, paper, custom width, font size, margin, logo switch, footer text, copies, field switches (MRP, VAT lines, retailer previous due, notes), default switch; live preview panel showing a sample invoice at the chosen width; **Test print** button.
- **Company details form** (`settings.manage`): name, address, phone, logo upload (max 1 MB, resized), BIN (hidden when tax mode is off), default language. Will be folded into the full Settings page in REQ-006.
- **Print flow:** on each document page a "Print" button with a profile picker (default preselected) opens a clean print page that calls `window.print()` after fonts load; "Save as PDF" explained in a tooltip. A "Print receipt" button appears after saving an invoice and after a collection.

### Localisation and format
Printouts use the user's language, money with `৳`, digits per preference, right aligned numbers.

## VAT support (spec 024)
Spec 024 completes the VAT print lines: in registered mode print seller BIN, retailer BIN when present, per-line rate and VAT, VAT total, and "VAT included" for inclusive prices. Draft Mushak 6.3, 6.7 and 6.8 layouts carry a visible "Draft layout" footer until verified. Off and turnover modes print no VAT or BIN lines.

## Settings support (spec 025)
The small company details form described here is replaced by the K1 Company profile screen of spec 025, which also adds currency symbol, invoice footer and invoice language editing.

## Acceptance & Test criteria
1. A profile with paper `mm80` renders a print page whose CSS has `@page` width 80 mm, the profile's font size and margin; `mm58` and custom widths do the same; `a4` uses A4.
2. Exactly one default profile exists at all times; deleting the default or the last profile is refused.
3. Printing an invoice for the first time sets `print_count = 1` and writes `invoice.printed` with `copy_no = 1`, `is_reprint = false`; the second print writes `copy_no = 2`, `is_reprint = true`, and the paper shows "REPRINT".
4. Test print does not change any `print_count` and writes no audit entry.
5. Printed views contain no cost, profit or internal field (test scans the rendered HTML for cost values and keys).
6. Hidden fields in `visible_fields` do not appear; VAT and BIN lines appear only when tax mode is on.
7. Bengali text renders with the bundled font in the print view (font files referenced and loaded before `window.print()`).
8. Invoice, collection receipt and credit note print buttons appear only for users with the required permission.
9. Logo upload resizes the image and rejects wrong types and files over 1 MB.
10. A user without `settings.printer` cannot open or change profiles (403) and sees no menu entry.
11. Feature tests cover items 1 to 10; a manual checklist covers real thermal printing on 58 mm and 80 mm paper and on A4.

## Deploy notes
Run migrations. Upload fonts to `public/fonts` (already part of spec 001). The manual print checklist must be run once on the real printers before go-live. No driver installation.

## Open questions
- Which exact printer models are used? Not needed for the build, but needed for the manual checklist.
- Should the receipt show the retailer's total due after payment? Assumed yes.
