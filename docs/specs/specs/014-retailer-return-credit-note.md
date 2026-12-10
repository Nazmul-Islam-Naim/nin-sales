---
id: 014
title: Retailer return and credit note
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/014-retailer-return-credit-note.md
---

# Spec 014: Retailer return and credit note

## Summary
Record goods returned by a retailer against an original invoice. A credit note lowers the retailer's due (never refunds cash), puts each item back into stock or marks it as damage, and can be voided. Everything is one transaction.

## Problem & Goal
Retailers return wrong, broken or surplus goods. The owner needs the retailer's account corrected, stock and loss recorded properly, and a document to prove it. Goal: a quick return flow that cannot return more than was sold, keeps stock, due, damage and profit consistent, and leaves a trail.

## Scope
In: tables, models, services, screens F5 and F6, balance source, stock and damage hooks, audit, tests.
Out: printing (REQ-015), supplier return (REQ-018), VAT calculation (REQ-028), refunds, exchange.

## Analysis
- **Existing work:** specs 001 to 013. Invoice and items with lot, price and cost snapshots (012), stock writer (011) with `return_in` and `damage` movements and the `Damage` table, retailer balance sources (007), number counters (012), audit (005), permissions (003). No credit note code exists.
- **Data:** `CreditNote` and `CreditNoteItem` exactly as in `docs/specs/data-dictionary.md` group 6. `credit_notes` also needs the standard void fields (`void_reason`, `voided_by`, `voided_at`), and `damages` needs `credit_note_id` (nullable) and `voided_at` (nullable); all five columns are added in dictionary v5.
- **Risks:**
  1. Returning more than was sold. Mitigation: the allowed quantity is computed from the original item minus active credit note items, locked row-by-row in the transaction.
  2. Wrong stock effect. Mitigation: restock goes back to the original `stock_lot_id`; damage never increases stock; both paths covered by tests.
  3. Profit double counting. Mitigation: damage cost uses the lot's cost; the profit report (REQ-027) uses `cost_at_sale` of returned items only for restocked quantities and the damage record for damaged ones.
  4. Mixed units. Mitigation: quantities in the sold unit with `base_qty` computed by the existing converter.
  5. Voiding after the goods were sold again. Mitigation: void is refused when the restocked quantity is no longer available in stock.

## Design

### Data
`credit_notes` and `credit_note_items` per dictionary, plus `void_reason`, `voided_by`, `voided_at` on `credit_notes`, and `credit_note_id`, `voided_at` on `damages`. Indexes: `credit_notes(retailer_id, note_date)`, `credit_notes(invoice_id)`, `credit_note_items(invoice_item_id)`, unique `credit_note_no`.

### Create flow (`CreditNoteService::create(CreditNoteData)`), one transaction
1. Validate: invoice is active (not void); at least one item with quantity > 0; each quantity within the remaining returnable quantity (`sold - sum of active returns`), compared in base units with row locks on the invoice items.
2. For each item compute `unit_price` (from the invoice item), `base_qty`, `vat_amount` (0 while tax mode is off), `line_total = quantity x unit_price` less any proportional share of line and invoice discount (the proportional discount rule is documented and tested so the credit never exceeds what the retailer paid for those goods).
3. Allocate `CN-` number from the counter.
4. Insert the credit note and items.
5. Per item: `restock` calls `StockMovementWriter::increase(... type return_in, lot = original lot ...)`; `damage` creates a `Damage` row linked to the credit note (`credit_note_id`, reason `other`, note "return from CN-nnn", `unit_cost` = the original item's `cost_at_sale`). No stock movement is written for it because the goods never re-enter stock.
6. Commit. The retailer due drops through the balance source; if the credit exceeds the due, the retailer shows an advance.
7. No audit row is needed for plain creation (the document is the record); void writes one.

### Void flow (`CreditNoteService::void(creditNote, reason)`), one transaction
Requires `credit_note.void` and a reason; refused if already void; for `restock` rows it checks that the product's current stock is at least the restocked base quantity, then takes the goods back with an `adjustment` movement whose reference is the credit note; for damage rows it sets `voided_at` on the linked `Damage` row so it no longer counts as a loss; sets `status = void` with reason, user and time; writes `credit_note.voided`.

### Balance source (retailer)
`CreditNoteSource`: credit = sum of active credit note totals per retailer; `hasActivity` true when any exists. Spec 007's sign convention applies: credit reduces due, an excess shows as advance.

### Screens
- **F5 New credit note** (`credit_note.create`): pick the retailer or paste an invoice number, then the invoice; items table shows sold, already returned and a return quantity input; per item a switch "restock or damage" (default restock); reason field; live total, "retailer due after this credit note" and an advance note when it would go below zero; save with `F2`.
- **Credit note list** (`credit_note.view`): number, date, retailer, invoice, total, status badge (icon plus text); filters by retailer, date, status; search by number.
- **F6 Detail** (`credit_note.view`): header, items with restock or damage label, totals, due before and after, void banner when voided; "Void" button for `credit_note.void` with a reason dialog; the print button appears with REQ-015.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures.

## VAT support (spec 024)
VAT is calculated per spec 024: each returned item takes the proportional share of the original item's VAT snapshot (final return takes the remainder), keeps the original rate and category name, and follows the original invoice's include-VAT flag. Credit note numbering stays `CN-000001` until the consultant confirms a registered-mode pattern.

## Ledger support (cross-check)
The credit note source also implements `BalanceSource::entries()` (spec 007): one credit row per credit note (description `Credit note CN-nnn`, amount = total), linking to it; voided notes are flagged so the ledger can hide them.

## Acceptance & Test criteria
1. Returning 3 of 10 sold units creates a credit note, lowers the retailer due by `3 x unit_price` (less proportional discount) and, for restock, increases the original lot by 3 base-unit quantities.
2. Returning more than the remaining returnable quantity (including quantities on earlier active notes) is rejected.
3. A damage item does not change stock, creates a `Damage` record at the original cost, and is excluded from stock but visible in the damage list.
4. A credit note larger than the retailer's due leaves a negative due shown as an advance; no cash movement or account balance change occurs.
5. A voided invoice cannot receive a credit note; an invoice with an active credit note cannot be voided (spec 012 test).
6. Numbers `CN-000001` are gapless under 20 parallel creations; a failed transaction does not consume a number.
7. Void with a reason restores the due, takes back the restocked stock when available, cancels the damage record, writes `credit_note.voided`, and cannot be repeated; void is refused when the stock to take back is no longer available.
8. Credit notes cannot be edited or deleted (no route or action; test scans).
9. Any failure in stock, damage or audit rolls back the whole credit note (test forces each failure).
10. Double-click save creates one credit note only.
11. Unit conversion is correct when returning cartons or pieces of a carton-priced item.
12. Users without `credit_note.view`, `credit_note.create` or `credit_note.void` get 403 and see no menu entry or button; cost values are hidden without cost permission.
13. Feature tests cover items 1 to 12.

## Deploy notes
Run migrations (also adds void columns to `credit_notes` and link columns to `damages`). No extra settings.

## Open questions
- When goods return as damage, should the retailer's credit be reduced for the damage (retailer at fault)? Assumed the full invoice price is credited; the owner can choose adjustments by returning fewer units.
- Should a return older than a set number of days be blocked? Assumed no time limit for now.
