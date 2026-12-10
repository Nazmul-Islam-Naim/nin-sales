---
id: 023
title: Cash book and day-end cash count
date: 2026-12-10
status: frozen
---

# Instruction 023: Cash book and day-end cash count

## Original request
Sheet requirement REQ-024 (source: PRD 3.15, data dictionary CashCount, screens L3 and L12, print P7):
"Cash Book per account and date with opening balance, money in and out, closing balance; day-end count comparing counted cash with the system balance"

User: "ok" to the card for REQ-024.

## Assumptions & corrections
1. The Cash Book stores no data. It is always computed from the account balance sources. To list rows, the source interface from spec 009 gains an `entries(ids, from, to)` method returning dated rows (date, time, description, in, out, source type and id), and every existing source adds it: transfers (009), supplier payments (010), retailer collections (013), expenses (017), other income and owner money (021), salary (022).
2. Opening balance for a period equals the balance up to the day before the period starts (using the `until` argument already planned in spec 009).
3. Rows are ordered by date, then by creation time. Voided and reversed rows are not shown and do not change balances. A filter "show voided" shows them greyed out with a label.
4. Day-end count: one count per account per day (unique account and date), as in the dictionary. A count is a record only and changes no balance.
5. When the difference is not zero, a `cash.difference` audit record is written with amount and note. A zero difference writes no audit record.
6. A count cannot be edited or deleted. A mistaken count is left as it is; the difference is explained in the note. The owner fixes real differences with a normal expense, other income or owner transaction.
7. Print template P7: the Cash Book on A4 for the chosen account and period.
8. Works for every account, Cash and Bank.
9. `account.view` shows the Cash Book; `account.cash_count` allows counting.
10. Row descriptions name the retailer, supplier and so on. Salary rows show the person's name only for users who also hold `salary.view`; others see just "Salary".

## Agreed scope
- Migration and model for `cash_counts`.
- Cash Book screen (L3) and print P7.
- Day-end count screen (L12) with history.
- `CashBookService` and the new `entries()` method on every balance source.
- Audit: `cash.difference`.

## Out of scope
- Automatic balance correction from a count, bank reconciliation, multiple counts per day, profit and loss (REQ-027).
