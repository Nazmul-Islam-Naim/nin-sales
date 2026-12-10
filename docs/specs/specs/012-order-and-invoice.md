---
id: 012
title: Order and invoice
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/012-order-and-invoice.md
---

# Spec 012: Order and invoice

## Summary
Staff create sales invoices for retailers: pick the retailer, add items in any unit, discount, confirm a credit-limit warning if needed, and save. Saving reduces stock (earliest expiry first), freezes prices and cost on the invoice, optionally records money received, and gives a gapless invoice number. Invoices are voided, never edited.

## Problem & Goal
Selling on credit to many shops is the core of the business. Staff need to enter an order quickly with the retailer's due and credit in view, and the owner needs every invoice to be permanent, traceable and consistent with stock, due and profit. Goal: a fast, keyboard-friendly order screen and a service that keeps invoice, stock, cost, payment and audit consistent in one transaction.

## Scope
In: tables, models, services, screens F1, F2, F4, number counters, snapshots, balance source, audit calls, tests.
Out: payment feature (REQ-014), printing (REQ-015), POS (REQ-016), credit note (REQ-017), delivery (REQ-019), VAT calculation (REQ-028).

## Analysis
- **Existing work:** specs 001 to 011: retailers and balance (007), products and units and `ProductLookup` (006), stock writer with FEFO (011), accounts (009), audit (005), permissions (003). No invoice code exists.
- **Data:** `Invoice` and `InvoiceItem` as in `docs/specs/data-dictionary.md` group 6. No schema change except two counters (below).
- **Counters:** `number_counters(name, fiscal_year default '', last_value)` with unique (`name`, `fiscal_year`); an empty string, not NULL, means no fiscal year, because MySQL unique indexes ignore NULLs row-locked inside the transaction, used for invoice serials (and reusable by other documents). Invoice number format `INV-` plus zero-padded serial; in VAT registered mode the stored `fiscal_year` and `serial` give a per-year sequence.
- **Risks:**
  1. Gaps or duplicates in invoice numbers. Mitigation: allocate the number inside the same transaction as the invoice using `lockForUpdate()` on the counter row; if the transaction fails the number is not consumed.
  2. Overselling under concurrency. Mitigation: stock writer locks lots (spec 011); insufficient stock throws and the whole invoice rolls back.
  3. Cost leaking to Sales staff. Mitigation: `cost_at_sale` is stored but removed from every query result and Livewire payload unless the user can see cost; the "below cost" warning is computed on the server and only returned to users with cost permission.
  4. Price tampering. Mitigation: `unit_price` is server-validated; if it differs from `list_price` the item must carry `price_source = manual` and the user must hold `invoice.change_price`; otherwise the request is rejected.
  5. Double submission. Mitigation: idempotency token per form instance and a disabled save button.
  6. Slow screen with long item lists. Mitigation: item grid works client-side with Alpine, server round trip only for lookup and for save.

## Design

### Data
`invoices` and `invoice_items` per dictionary. Indexes: `invoices(retailer_id, invoice_date)`, `invoices(status)`, unique (`fiscal_year`, `serial`) where fiscal year is not null, unique `invoice_no`; `invoice_items(invoice_id)`, `invoice_items(product_unit_id)`. A DB check or service rule ensures `base_qty = quantity x qty_in_base`.

### Create flow (`InvoiceService::create(InvoiceData)`), one transaction
1. Validate: retailer active, at least one item, quantities > 0, units belong to products and products are active, prices >= 0.
2. Resolve each item: `list_price` from `ProductUnit.wholesale_price`; `unit_price` as entered; if different mark `price_source = manual` and require `invoice.change_price`; snapshot `mrp`, VAT fields (zero while tax mode is off).
3. Check stock per product (sum of base quantities of all rows for that product) against `StockMovementWriter::currentStock()`. If short, throw `InsufficientStock` naming each short product and the available quantity; nothing is saved (decision: block).
4. Compute lines, line discounts, invoice discount (amount or percent, applied after line discounts), `discount_total`, `vat_total`, `total`.
5. Snapshot retailer data: `due_before` from `RetailerBalance`, `credit_limit_snapshot`; compute `over_limit` as `(due_before + total - paid_amount) > credit_limit`; the service requires the caller to pass `confirmedOverLimit = true` when it is true, otherwise it returns a `NeedsConfirmation` result (UI shows the red warning; the user confirms).
6. Allocate the number from the counter.
7. Insert the invoice; for each item decrease stock through the writer (FEFO); when one item spans several lots, create one `invoice_items` row per lot with its own `stock_lot_id`, `quantity` and `base_qty`, sharing price fields; store `cost_at_sale = products.avg_cost` per base unit.
8. If `paid_amount > 0`, call `PaymentRecorder::forInvoice(invoice, amount, account)` (interface defined here, implemented in REQ-014).
9. Audit: `invoice.price_changed` for each manual price (item id, list price, new price); no other audit row for plain creation (the invoice itself is the record).
10. Commit; any failure rolls back everything including the number.

### Void flow (`InvoiceService::void(invoice, reason)`), one transaction
Requires `invoice.void` and a reason; refused if already void, if any active Credit Note exists, or if its delivery is not cancelled (spec 019); restocks each row with a `sale_void` movement into its original lot; reverses the linked payment through `PaymentRecorder`; sets `status = void` with reason, user and time; writes `invoice.voided`. The number stays used.

### Balance source (retailer)
`InvoiceSource` for spec 007: debit = totals of active invoices; `hasActivity` true when any invoice exists. Credit-side sources come from REQ-014 and REQ-017.

### Screens
- **F2 New order** (`invoice.create`): retailer picker at the top (search by name, phone, code), on selection three cards appear: due, credit limit and available credit (red with warning text when the new total would exceed it); item grid (product lookup by name, SKU or barcode, unit choice, quantity, price (editable only with `invoice.change_price`, shown with a "changed" mark when different), line discount, line total); invoice discount (amount or percent); summary: subtotal, discount, VAT (when on), total, paid now (with account, default Cash), due after this invoice; stock check badge per row (red when short, with available quantity); `Enter` adds a row, `F2` saves, `Esc` cancels with an unsaved-changes prompt. Warnings: over-limit and below-cost (cost-permission users only). Save is disabled while any row is short.
- **F1 Invoice list** (`invoice.view`): number, retailer, date, total, paid, due, status badge, over-limit flag (icon plus text); filters: retailer, date range, status, over limit; search by number.
- **F4 Invoice detail** (`invoice.view`): header, items (lot, quantity, price, discount, line total), totals, payment line, due before and after, over-limit note, void banner when voided; "Void" button for `invoice.void` with a reason dialog; buttons for print, return and delivery appear when those requirements exist; cost and profit columns only with cost permission.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference; invoice number shown as stored.

## VAT support (spec 024)
VAT is calculated per spec 024 in step 4 through `VatService::calculateLines()` using the invoice date, and the item rows and header store the rate, category name, mode and include-VAT snapshots. In VAT registered mode the invoice number is `INV-<fiscal_year>-<serial>` (for example `INV-2026-2027-000123`, fiscal year 1 July to 30 June) so a restarting serial never collides with earlier plain numbers; in other modes it stays `INV-000123`. Each counter keeps its own sequence.

## Ledger support (cross-check)
The invoice source also implements `BalanceSource::entries()` (spec 007): one debit row per non-void invoice (description `Invoice INV-nnn`, amount = total), linking to the invoice; voided invoices are flagged so the ledger can hide them.

## Acceptance & Test criteria
1. Creating an invoice stores header and items, decreases stock by `base_qty` per product in FEFO order, and raises the retailer due by `total - paid_amount`.
2. An item that spans two lots becomes two item rows with correct quantities and lot ids.
3. When total requested base quantity for any product exceeds available stock, nothing is saved, no number is consumed, and the message names the product and the available quantity.
4. Expired lots are never used; if only expired stock remains the sale is blocked.
5. Invoice numbers are consecutive without gaps or duplicates under 20 parallel creations (test); a failed transaction does not consume a number; in VAT registered mode the serial restarts per fiscal year.
6. `unit_price` different from `list_price` is accepted only with `invoice.change_price` and is stored as `manual` and logged as `invoice.price_changed` with old and new price in the same transaction; a forged price without the permission is rejected.
7. Credit limit exceeded requires explicit confirmation, stores `over_limit = true`, never blocks; `due_before` and `credit_limit_snapshot` are stored.
8. Discounts (line and invoice, amount and percent) produce the right totals; a below-cost warning is returned only to users who can see cost.
9. `cost_at_sale` equals the product's `avg_cost` at save time per base unit and is absent from HTML and component state for users without cost permission.
10. `paid_amount > 0` triggers the `PaymentRecorder` interface once (fake in tests); `paid_amount > total` is rejected.
11. Void with reason restocks into the original lots, reverses the payment, restores the retailer due, keeps the number, writes `invoice.voided`; void is refused for an already void invoice and for an invoice with an active Credit Note.
11b. Void is refused while the invoice has a delivery that is not cancelled (message: cancel the delivery first) and refused for good once it is delivered (use a Credit Note); spec 019.
12. Invoices cannot be edited or deleted (no route or action; test scans).
13. Any failure in stock, payment or audit rolls back the entire invoice (test forces each failure).
14. Double-clicking save creates one invoice.
15. Inactive retailers and products are neither offered nor accepted server-side.
16. Users without the relevant permission get 403 and see no menu entry or button.
17. Feature tests cover items 1 to 16.

## Deploy notes
Run migrations (adds `invoices`, `invoice_items`, `number_counters`). No extra settings. REQ-014 must ship with or before enabling "paid now" in production.

## Open questions
- Does any item ever need a price lower than a fixed floor (minimum price)? Assumed no, warning on below-cost only.
- Is a separate "order" stage (draft or pending) needed before invoicing? Not in Phase 1; the screen creates the invoice directly.
