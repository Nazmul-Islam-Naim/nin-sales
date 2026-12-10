---
id: 014
title: Retailer return and credit note
date: 2026-12-10
status: frozen
---

# Instruction 014: Retailer return and credit note

## Original request
Sheet requirement REQ-017 (source: PRD 3.8, data dictionary group 6 CreditNote, screens F5 and F6):
"Retailer return and credit note: choose the original invoice, items and quantities, credit note lowers the retailer due, goods go back to stock or to damage, no cash refund"

User: "ok" to the card for REQ-017. Earlier decisions: no cash refund; excess over due becomes advance; retailer return, supplier return and damage are independent with no automatic chain.

## Assumptions & corrections
1. A return is made only against an original invoice, priced at that invoice's `unit_price`, not today's price.
2. Returned quantity cannot exceed sold quantity minus quantity already returned on active credit notes.
3. Per item the user chooses: **restock** (a `return_in` movement puts the goods back into the original lot) or **damage** (stock does not increase; a `Damage` record is created so the loss reaches profit). Damage here does not create a supplier return.
4. Money is never refunded. A credit note only lowers the retailer's due; anything beyond the due becomes an advance.
5. A credit note cannot be edited or deleted, only voided with a reason (`credit_note.void`). Voiding undoes the stock movement, the damage record and the due reduction.
6. No credit note against a voided invoice. An invoice with an active credit note cannot be voided (spec 012).
7. VAT: while tax mode is off `vat_total = 0`. When on, the VAT of returned items is reversed (calculation in REQ-028). Numbers stay in a form ready for Mushak 6.7.
8. Profit uses the original invoice's `cost_at_sale`; returns reduce sales and cost together in the profit report.
9. An inactive retailer may still return goods from old invoices.
10. Original payments on the invoice are never touched by a return.
11. Printing (F6) belongs to REQ-015. Supplier return and delivery are separate.

## Agreed scope
- Migrations and models for `credit_notes` and `credit_note_items`.
- New credit note screen (F5), list and detail (F5, F6) with void.
- `CreditNoteService::create()` and `::void()`, each one DB transaction.
- Balance source for the retailer; stock and damage hooks.
- Number `CN-000001`, gapless, from the shared counters.

## Out of scope
- Printing, supplier return (REQ-018), cash refunds, exchanging goods, delivery, VAT calculation (REQ-028).
