---
id: 034
title: Bank reconciliation
date: 2027-01-02
status: frozen
---

# Instruction 034: Bank reconciliation

## Original request
"ha, commit kore push koro, bank er hisab melano banao" (REQ-036, second half of REQ-033 "bKash, Cheque and bank reconciliation", PRD §8)

## Assumptions & corrections
- Excel or CSV. Every bank lays its file out differently, so the user shows once which column holds the date, money in and money out; it is remembered for the next file.
- Equal amount and a date within 3 days makes a suggested pair. It counts as matched only when the user confirms.
- What did not match is listed on both sides, for example a bank charge that was never entered.
- No account or due changes by itself. The user enters a bank charge on the expense page.
- Uploading the same statement twice does not add the same line twice.

## Agreed scope
Statement upload with column mapping, suggested pairs, manual match, lists of what is missing on each side, undo.

## Out of scope
Direct bank connection, PDF and old .xls statements, creating expenses from a bank line.
