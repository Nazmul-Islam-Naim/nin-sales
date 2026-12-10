---
id: 007
title: Retailer master
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/007-retailer-master.md
---

# Spec 007: Retailer master

## Summary
Retailer records with area, credit limit and opening due, a list with due and over-limit indicators, a detail page with a ledger frame, and a `RetailerBalance` service that computes due and available credit and is ready to include invoices, payments and credit notes when they exist.

## Problem & Goal
The business sells on credit to hundreds of small shops. Staff must find a shop fast, see how much it owes and how much more credit is left before taking an order. Goal: a reliable retailer record and one single place that computes the balance, so every screen shows the same number.

## Scope
In: tables, models, screens C1 to C4, balance service, audit calls, tests.
Out: invoice, payment and credit note tables and screens, import, reports.

## Analysis
- **Existing work:** specs 001 to 006 (layout, login, permissions `retailer.view`, `retailer.update`, `retailer.credit_limit`, audit, product). No retailer code exists.
- **Data:** `Area` and `Retailer` exactly as in `docs/specs/data-dictionary.md` group 2. No schema change.
- **Risks:**
  1. Due is computed from tables that do not exist yet. Mitigation: `RetailerBalance` is built from a list of balance sources (`BalanceSource` interface). Opening due is the first source; invoice, payment and credit note sources are registered by REQ-013, REQ-014 and REQ-017. Tests use fake sources to prove the sum.
  2. Slow list when computing due for many retailers. Mitigation: compute per page with grouped queries (one query per source for the page's retailer ids), never per row.
  3. Duplicate shops with different phone numbers. Mitigation: warn (not block) when another retailer has the same normalised shop name in the same area.
  4. Money rounding. Mitigation: all amounts are `decimal(14,2)` and arithmetic uses integer paisa or a decimal library, never floats.

## Design

### Data
`areas(id, name unique, deleted_at)`; `retailers(id, code unique, shop_name, owner_name null, phone unique, address null, area_id null, credit_limit, opening_due, opening_date null, is_active, deleted_at)`. Indexes on `phone`, `shop_name`, `area_id`, `is_active`. Code sequence from a counter row inside a transaction (no gaps reuse).

### Balance service
`RetailerBalance::for(array $retailerIds): array` returns for each id: `opening_due`, `invoiced`, `paid`, `credited`, `due` (may be negative, then it is an advance), `credit_limit`, `available_credit` (`credit_limit - due`, may be negative), `over_limit` (boolean, `due > credit_limit`). Each source implements `BalanceSource::totals(array $ids): array` giving `debit` and `credit` per retailer. Registered in a service provider; later specs add their sources without editing this one.

### Rules (service layer `RetailerService`)
- `create`: validate, normalise phone, generate `code`, store.
- `update`: change shop data; credit limit change requires `retailer.credit_limit` and writes `AuditService::record('credit_limit.changed', ...)`; opening due change requires a reason and writes `opening_due.changed`, both in the same transaction.
- `deactivate` and `reactivate`: toggle `is_active`; inactive retailers are excluded from pickers.
- `delete`: only without transactions; soft delete. Transaction existence is asked from the registered sources (`BalanceSource::hasActivity($id)`).
- Duplicate hint: same normalised shop name and area triggers a warning chip, saving allowed.
- Area: unique name, delete only when unused.

### Screens
- **C1 List** (`retailer.view`): code, shop, owner, phone, area, due (negative shown as "advance" in a different colour with text), credit limit, over-limit badge (icon plus text), status. Search by name, owner, phone, code. Filters: area, has due, over limit, active. Sort by due. Page size 50, comfort and compact density. "Add retailer" for `retailer.update`.
- **C2 Form** (`retailer.update`, credit limit field needs `retailer.credit_limit`, shown read-only otherwise): shop name, owner, phone, address, area (with inline "add area"), credit limit, opening due and date. Inline validation, `Ctrl+S` saves.
- **C3 Detail** (`retailer.view`): header with code, name, phone, status; three summary cards: current due or advance, credit limit, available credit (red with warning text when over); a ledger section showing a dated table of entries gathered from the balance sources (opening due now, more later), running balance column, date filter; buttons "new order" and "collect payment" appear when their requirements exist.
- **C4 Area modal** (`retailer.update`): add, rename, delete with the in-use rule.

### Localisation and format
Money shown with `৳` and digits per user preference, right aligned, tabular figures. Phone shown as typed by the user but stored normalised.

## VAT support (spec 024)
Spec 024 adds an optional `bin` column to `retailers` (digits only, 9 to 13 long). The retailer form shows it only in VAT registered mode and the invoice print shows it when present.

## Import support (spec 026)
The Excel import (spec 026) creates retailers and sets `opening_due` and `opening_date` once through the same service and validation as the retailer form.

## Ledger support (cross-check)
The ledger section needs rows, not only totals. `BalanceSource` gains `entries(int $retailerId, Carbon $from, Carbon $to): iterable` returning `LedgerEntry(date, createdAt, description, debit, credit, sourceType, sourceId, isVoid)`; the ledger table shows the opening balance for the period (balance until the day before `from`), the rows in date then creation order with a running balance (debit raises, credit lowers the due), and the closing balance, which must equal `RetailerBalance` for the same date. Voided rows are hidden by default (a switch shows them greyed, never affecting balances) and every row links to its document. Opening due is the first source; invoice (012), payment (013) and credit note (014) sources add their own `entries()`. A test enumerates registered sources and runs each.

## Acceptance & Test criteria
1. Creating a retailer generates the next `R-000001` style code and normalises the phone; a duplicate phone is rejected with the existing retailer's name.
2. `RetailerBalance` with only opening due returns due equal to opening due, advance when negative, and `over_limit` true when due exceeds the limit (including limit 0 with positive due).
3. With fake sources (invoice 1000, payment 400, credit note 100) the due is opening + 1000 - 400 - 100.
4. The list loads balances with a constant number of queries regardless of page size (query-count test).
5. Only users with `retailer.credit_limit` can change the limit; others see it read-only and a forged request is rejected; each change writes `credit_limit.changed` with old and new values.
6. Changing opening due requires a reason and writes `opening_due.changed` in the same transaction.
7. A retailer with any activity (fake source) cannot be deleted but can be deactivated; an inactive retailer does not appear in pickers; one without activity can be soft-deleted.
8. An area in use cannot be deleted; an unused one can.
9. Over-limit and advance states are shown with an icon and text, not colour alone.
10. Users without `retailer.view` or `retailer.update` get 403 and see no menu entry.
11. A same-name same-area shop shows a warning but saves.
12. Feature tests cover items 1 to 11.

## Deploy notes
Run migrations. No extra settings.

## Open questions
- Should credit limit 0 mean "no credit allowed" (current assumption) or "no limit"? Assumed "no credit allowed", warning only.
- Is a second contact phone needed for a shop? Assumed not for now.
