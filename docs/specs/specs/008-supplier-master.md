---
id: 008
title: Supplier master
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/008-supplier-master.md
---

# Spec 008: Supplier master

## Summary
Supplier records with an opening due, a list and detail page, and a `SupplierBalance` service that computes how much the business owes each supplier from pluggable sources (purchases, payments, returns arrive in later requirements).

## Problem & Goal
The business buys mostly on credit. The owner needs to see at any time how much is owed to each supplier. Goal: a simple supplier record and one place that computes the amount owed, consistent everywhere.

## Scope
In: table, model, screens E1 to E3, balance service, audit call, tests.
Out: purchase, payment and return tables and screens, import, reports.

## Analysis
- **Existing work:** specs 001 to 007. Spec 007 introduced the balance-source pattern for retailers; this spec mirrors it for suppliers with separate classes. No supplier code exists.
- **Data:** `Supplier` exactly as in `docs/specs/data-dictionary.md` group 5. No schema change.
- **Risks:**
  1. Mixing retailer and supplier direction (who owes whom). Mitigation: separate `SupplierBalanceSource` and `SupplierBalance`; names and labels say "payable"; tests assert the sign convention.
  2. Duplicate suppliers with slightly different names. Mitigation: unique name (case-insensitive, trimmed) plus a similar-name warning.
  3. Computing balances slowly. Mitigation: grouped queries per source for the page's supplier ids.
  4. Rounding. Mitigation: `decimal(14,2)` and decimal arithmetic only.

## Design

### Data
`suppliers(id, code unique, name unique, contact_person null, phone null, address null, opening_due, opening_date null, is_active, deleted_at)`. Index on `name` and `is_active`. Code from a counter row (`S-000001`).

### Balance service
`SupplierBalance::for(array $supplierIds): array` returns per supplier: `opening_due`, `purchased`, `paid`, `returned`, `due` (positive = owed to the supplier, negative = advance with the supplier). Each source implements `SupplierBalanceSource::totals(array $ids)` giving `debit` (increases what is owed) and `credit` (decreases it), and `hasActivity($id)`. Later specs register purchase, supplier payment and supplier return sources without editing this spec.

### Rules (service layer `SupplierService`)
- `create`: validate, trim name, generate `code`, store.
- `update`: change details; an opening due change needs a reason and calls `AuditService::record('opening_due.changed', ...)` in the same transaction.
- `deactivate` and `reactivate`: toggle `is_active`; inactive suppliers are excluded from pickers.
- `delete`: only if no source reports activity; soft delete.
- Similar-name warning: normalised name matches another supplier's name after removing spaces and case; warning only when not an exact duplicate (exact duplicates are rejected by the unique rule).

### Screens
- **E1 List** (`supplier.view`): code, name, contact person, phone, due (advance in another colour with text), status; search by name, phone, code; filters: has due, active; sort by due; page size 50; density toggle; "Add supplier" for `supplier.update`.
- **E2 Form** (`supplier.update`): name, contact person, phone, address, opening due and date. Inline validation, `Ctrl+S` saves.
- **E3 Detail** (`supplier.view`): header (code, name, phone, status), summary cards (current due or advance, total purchased, total paid) fed by the balance service, a ledger table filled from registered sources with running balance and date filter; the "pay supplier" button appears when REQ-011 exists.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures.

## Import support (spec 026)
The Excel import (spec 026) creates suppliers and sets `opening_due` and `opening_date` once through the same service and validation as the supplier form.

## Ledger support (cross-check)
The ledger table needs rows, not only totals. `SupplierBalanceSource` gains `entries(int $supplierId, Carbon $from, Carbon $to): iterable` returning `LedgerEntry` as defined in spec 007 (here a purchase is a debit that raises what the business owes, a payment or a return a credit that lowers it). The screen shows opening, rows with running balance, and closing equal to `SupplierBalance`; void and reversed rows are hidden by default; rows link to their documents. Purchase and supplier payment sources (010) and the supplier return source (018) add their own `entries()`.

## Acceptance & Test criteria
1. Creating a supplier generates `S-000001` style codes in sequence; a duplicate name (case-insensitive, trimmed) is rejected naming the existing supplier.
2. `SupplierBalance` with only opening due returns due equal to opening due; a negative opening due is reported as an advance.
3. With fake sources (purchase 5000, payment 2000, return 500) the due is opening + 5000 - 2000 - 500.
4. The list loads balances with a constant number of queries regardless of page size.
5. Changing opening due needs a reason and writes `opening_due.changed` in the same transaction.
6. A supplier with activity (fake source) cannot be deleted but can be deactivated and then no longer appears in pickers; one without activity can be soft-deleted.
7. A similar name shows a warning but saves.
8. Advance and due states are shown with an icon and text, not colour alone.
9. Users without `supplier.view` or `supplier.update` get 403 and see no menu entry.
10. Feature tests cover items 1 to 9.

## Deploy notes
Run migrations. No extra settings.

## Open questions
- Should one supplier be allowed several phone numbers? Assumed no for now.
