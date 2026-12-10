---
id: 023
title: Cash book and day-end cash count
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/023-cash-book-and-cash-count.md
---

# Spec 023: Cash book and day-end cash count

## Summary
A computed Cash Book for any account and period (opening balance, rows in and out, closing balance) that gathers every money source in the system, plus a day-end count that records the difference between counted cash and the system balance.

## Problem & Goal
The owner needs to see exactly where money came from and went on any day, and to check the drawer against the system at closing. Goal: one trustworthy ledger view that can never disagree with account balances because it is built from the same sources, and a simple, permanent record of counting differences.

## Scope
In: table, model, services, screens L3 and L12, print P7, the `entries()` extension of every balance source, audit, tests.
Out: automatic correction, reconciliation, multiple counts per day, P&L.

## Analysis
- **Existing work:** specs 001 to 022. Account balance sources and the `until` argument (009), supplier payment source (010), retailer collection source (013), expense source (017), other income and owner sources (021), salary source (022), print profiles (015), audit (005). No Cash Book code exists.
- **Data:** `CashCount` exactly as in `docs/specs/data-dictionary.md` (Accounts group). No schema change.
- **Interface change:** `AccountBalanceSource` gains `entries(array $accountIds, Carbon $from, Carbon $to): iterable` returning `CashEntry` objects. Each earlier spec adds an implementation; each of those specs carries a "Cash Book support" note (added with this spec).
- **Risks:**
  1. Cash Book totals disagreeing with account balances. Mitigation: both use the same sources, and a test asserts that opening plus in minus out equals the balance service result for crafted data across all sources.
  2. Slow report on long periods. Mitigation: each source queries with date and account indexes; the screen paginates rows and computes totals in SQL separately from the rows.
  3. Leaking salary names. Mitigation: descriptions for salary rows are built by the source with a permission-aware formatter.
  4. A source added later forgetting `entries()`. Mitigation: the interface requires it and a test enumerates registered sources and runs each.
  5. Time zones moving rows across days. Mitigation: dates stored as business dates and queried by date, not by timestamp conversion.

## Design

### Data
`cash_counts(id, account_id, count_date, system_balance, counted_balance, difference, note, created_by)`; unique (`account_id`, `count_date`); `difference = counted_balance - system_balance`. Insert-only like the audit tables (no update or delete path).

### Cash entry and sources
`CashEntry(date, createdAt, description, in, out, sourceType, sourceId, isVoid)`. `CashBookService::forAccount(accountId, from, to, includeVoid = false)` returns `opening` (balance until the day before `from`), the ordered rows, `totalIn`, `totalOut` and `closing`. Sources implementing `entries()`: Transfer (009), Supplier payment (010), Retailer payment (013), Expense (017), Other income (021), Owner money (021), Salary (022). Each returns only rows for the requested accounts and period, with a link target (a route name and id) so the screen can link to the source record.

### Day-end count (`CashCountService::record(account, date, countedBalance, note)`)
Requires `account.cash_count`. Validates a date not in the future and no existing count for that account and date. Reads the system balance for the end of that date, computes the difference, inserts the row, and when the difference is not zero writes `AuditService::record('cash.difference', ..., ['system' => ..., 'counted' => ..., 'difference' => ...])`, in one transaction. A count never changes any balance.

### Screens
- **L3 Cash Book** (`account.view`): account picker, date range (default today), summary strip (opening, total in, total out, closing), rows table (date, description, in, out, running balance, link to the source), "show voided" switch, "Print" (P7) and a link "count cash for this day" when allowed.
- **L12 Day-end count** (`account.cash_count`): account picker, date (default today), system balance shown large, input for counted balance, live difference with colour plus sign and text, note (required when the difference is not zero), save with `F2`; below it a history list with date, account, system, counted, difference, user, filters by account and date.
- **P7 Cash Book print** (A4): header (company, account, period), summary, rows with running balance, count result when one exists for the end date, signature line.

### Localisation and format
Money with `৳`, digits per user preference, right aligned, tabular figures; dates per preference.

## Acceptance & Test criteria
1. For crafted data across all sources, opening plus total in minus total out equals closing and equals the `AccountBalance` result for the same date.
2. Rows are ordered by date then creation time; voided and reversed rows are hidden by default and shown greyed with a label when requested; they never affect totals.
3. Opening balance for a period equals the balance until the day before it starts.
4. A salary row shows the staff name only to users with `salary.view`; others see "Salary".
5. Every row links to its source record.
6. A count for an account and date can be saved once; a second count for the same pair is refused; a future date is refused.
7. A non-zero difference requires a note and writes `cash.difference` in the same transaction; a zero difference writes no audit record.
8. A count never changes any account balance (asserted).
9. Counts cannot be edited or deleted (no route or action; test scans).
10. A test enumerates every registered balance source and checks each implements `entries()` and returns rows consistent with its `totals()`.
11. The Cash Book loads in under one second for a month with 5,000 rows (rows paginated, totals in SQL).
12. The P7 print matches the screen totals and uses the chosen printer profile.
13. Users without `account.view` or `account.cash_count` get 403 and see no menu entry or button.
14. Feature tests cover items 1 to 13.

## Deploy notes
Run the migration. No extra settings. Source specs ship `entries()` with their own requirements, so the Cash Book is complete once all of them are built.

## Open questions
- Should the day-end count be allowed twice a day? Assumed once per account per day.
- Should a count block a day from receiving back-dated entries afterwards? Assumed no.
