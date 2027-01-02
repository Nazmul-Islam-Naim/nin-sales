---
id: 034
title: Bank reconciliation
status: built
date: 2027-01-02
instruction: docs/specs/instructions/034-bank-reconciliation.md
---

# Spec 034: Bank reconciliation

## Summary
Upload a bank or mobile wallet statement, pair its lines with the entries of that account, and see what is missing on either side.

## Problem & Goal
Nobody can tell whether the bank balance in the software is the real one. Goal: find a missing or wrong entry in minutes, without changing any entry automatically.

## Scope
In: upload (.xlsx, .csv), column mapping remembered per account, suggestions, manual match of one line with one or more entries, undo, delete a statement, tests.
Out: bank API, PDF, .xls, one entry matched with several lines, creating entries.

## Analysis
- **Existing work:** the streaming reader of the Excel import (026), the account entry sources behind the cash book (009, 023).
- **Risks:**
  1. Money in and out swapped by a wrong column choice. Mitigation: when the file has a balance column, each line is checked against the one before it and a warning is shown.
  2. Lines added twice by overlapping files. Mitigation: a unique key from date, amounts, text, reference and the how-many-th identical line in the file.
  3. Lines left out silently. Mitigation: rows with an amount but no readable date, or the other way round, are listed with their row numbers before saving.
  4. One entry matched twice. Mitigation: a unique key in the database, and the line row is locked.
  5. An entry voided or changed after matching. Mitigation: shown as "needs another look"; it does not count as matched.
  6. A day/month mix-up. Mitigation: the order is chosen by the user and the parsed dates are shown first.

## Design

### Data
- `accounts.statement_format` (json): header texts, their roles and the day/month order of the last saved file.
- `bank_statements`: `account_id`, `file_name`, `from_date`, `to_date`, `line_count`, `created_by`.
- `bank_statement_lines`: `bank_statement_id`, `account_id`, `line_date`, `description`, `reference`, `amount_in`, `amount_out`, `balance`, `position`, `fingerprint`; unique (`account_id`, `fingerprint`).
- `bank_matches`: `bank_statement_line_id`, `account_id`, `source_type`, `source_id`, `amount`, `matched_by`; unique (`account_id`, `source_type`, `source_id`).

### Permission
`account.reconcile`. The migration gives it to the existing Manager and Accountant roles.

### Pages
| Route | Content |
|---|---|
| `/bank-reconciliation` | account and period, both balances, suggestions, missing on each side, matched |
| `/bank-reconciliation/upload` | file, columns, preview, save; earlier statements with delete |

### Rules
- Bank and mobile accounts only.
- Suggestion: same direction, equal amount, at most 3 days apart. A transaction or cheque number found in the bank text goes first, then the nearest date. When a line has more than one equally good candidate it is marked and left out of "confirm all".
- Manual match: same direction, at most 45 days apart, and the entries add up exactly to the line.
- The uploaded file is not kept; only its lines are.
- Deleting a statement removes its lines and matches, never an entry.

## Acceptance & Test criteria
1. Rows above the table and below it are skipped; the header is found and common column names are recognised.
2. The mapping is remembered and used for the next file of that account.
3. Separate in/out columns, one signed amount column, and amount with a Dr/Cr column all work; commas, brackets and Bangla digits are read.
4. A swapped in/out choice and unreadable rows give a warning.
5. The same file twice adds nothing; an overlapping file adds only new lines; two identical lines in one file are both kept.
6. Suggestions follow the rules and change nothing until confirmed.
7. Manual match needs the exact sum; an entry cannot be matched twice, also when two people click at once.
8. A voided entry brings its line back to the unmatched list.
9. Balances, dues and entries are the same before and after.
10. Only `account.reconcile` opens the pages; only bank and mobile accounts can be chosen.
11. Works at 375px and in dark mode.

## Deploy notes
Run the migration (backup first). Admin gets the key through `RoleSeeder`, custom roles by hand.

## Open questions
None.
