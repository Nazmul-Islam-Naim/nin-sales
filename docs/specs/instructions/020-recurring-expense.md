---
id: 020
title: Recurring expense
date: 2026-12-10
status: frozen
---

# Instruction 020: Recurring expense

## Original request
Sheet requirement REQ-021 (source: PRD 3.15, data dictionary RecurringExpense, screen L9):
"Recurring expense: set up rent, electricity and similar once, warn when due, one button to pay and create the expense"

User: "ok" to the card for REQ-021. Earlier decision: nothing is ever charged automatically; a person always presses "pay".

## Assumptions & corrections
1. A recurring item is due when this month's `day_of_month` has arrived (today or earlier) and `last_paid_month` is not the current month. The warning lasts for the current month only; missed past months are not stacked.
2. Money is never taken automatically. A person presses "pay" every time.
3. In the pay dialog the amount and date can be changed (an electricity bill varies) and a receipt can be attached. The default amount is the configured amount.
4. A recurring item cannot create two expenses for the same month; this is enforced by the rule from spec 017. If that month's expense is voided, the item is due again for that month and `last_paid_month` is cleared or reset to the earlier paid month.
5. `day_of_month` is 1 to 28 (dictionary rule), which avoids short-month problems.
6. A recurring item is deactivated, not deleted, because past expenses refer to it.
7. Monthly only. Yearly bills (licence fees) are entered as ordinary expenses. No weekly or daily recurrence.
8. The dashboard card belongs to REQ-026; this requirement provides the query service and the management page.
9. `expense.manage` allows setting up and editing; `expense.create` alone allows pressing "pay".

## Agreed scope
- Migration and model for `recurring_expenses`.
- Management page (L9): list, add, edit, deactivate.
- "Pay" action creating an expense through the existing service with the recurring link.
- `RecurringExpenseQuery::due()` for the dashboard.
- Audit: `recurring_expense.created`, `recurring_expense.updated`.

## Out of scope
- Automatic posting, yearly or weekly recurrence, reminders by SMS or email, dashboard card (REQ-026).
