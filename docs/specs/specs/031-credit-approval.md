---
id: 031
title: Credit approval or hard block
status: built
date: 2027-01-02
instruction: docs/specs/instructions/031-credit-approval.md
---

# Spec 031: Credit approval or hard block

## Summary
The owner chooses what happens when a sale takes a retailer over the credit limit: a warning, a manager's approval, or a block.

## Problem & Goal
Today any staff member can pass the limit with one click. Goal: the limit holds when the owner wants it to, on every way of making a sale.

## Scope
In: setting, permission, approval requests, order form, POS, orders from quotations and website requests, audit, tests.
Out: messages, limits per staff member, stored unfinished orders.

## Analysis
- **Existing work:** the limit check and confirmation in `InvoiceService` (012), POS (016), settings (025), quotations (030). Changes PRD rule "warning only" into a choice; the default keeps it.
- **Risks:**
  1. A path that skips the rule. Mitigation: only `InvoiceService` decides; every sale goes through it, and the screens only show its answer.
  2. Two sales at once each fitting under the limit. Mitigation: when a strict rule is on, the retailer row is locked before the due is read.
  3. One approval used twice. Mitigation: it is locked and marked used in the invoice's transaction.
  4. A request changed while the manager is reading it. Mitigation: a request is never edited; new figures cancel it and make a new one.

## Design

### Data
- Setting `credit_limit_mode`: `warn` (default), `approval`, `block`.
- `credit_approvals`: `retailer_id`, `requested_by`, `total`, `credit_amount` (total less paid), `due_before`, `credit_limit`, `due_after`, `note`, `status` (pending, approved, rejected, used, cancelled), `valid_on`, `decided_by`, `decided_at`, `decision_note`, `invoice_id`. Expired is derived: pending or approved with an earlier `valid_on`.

### Permission
`credit.approve`. The migration gives it to the existing Manager role.

### Rules
| Setting | Over the limit, sale adds due | Paid in full |
|---|---|---|
| warn | confirm, as today | confirm, as today |
| approval | approver confirms; others need an approval | confirm |
| block | refused for everyone; raise the limit or collect first | confirm |

- An approval fits when it is the same requester and retailer, approved today, and neither this sale's credit nor the due after it is above what was approved.
- Rejecting needs a reason. Decisions are in the audit log.

### Pages
| Route | Content |
|---|---|
| `/settings/credit` | the three rules (`settings.manage`) |
| `/credit-approvals` | approvers: all requests, approve and reject; others with `invoice.create`: their own. Menu item with a pending count for approvers while the rule is "approval" |

The order form and POS open a request dialog, then show waiting, approved or rejected without a reload.

## Acceptance & Test criteria
1. Default is warn and behaves as before.
2. In approval mode staff cannot save over the limit, also with a forged confirmation; the request stores server-side figures.
3. After approval the same sale saves, the approval is used and linked; a second sale needs a new one.
4. A bigger sale, another retailer, another person or the next day does not fit.
5. Approvers save directly after confirming.
6. Block refuses everyone; a fully paid sale passes in every mode.
7. Orders from quotations and website requests follow the rule.
8. Only approvers decide; a request is decided once; rejecting needs a reason; audit has both.
9. Twenty sales at once cannot pass the limit, and one approval gives one invoice.
10. Others see only their own requests. Menu item and count follow the mode and permission.
11. POS and order form show waiting, approved and rejected without reload.
12. Bangla and English, phone width and dark mode work.

## Deploy notes
`php artisan migrate`, then seed `PermissionSeeder` and `RoleSeeder` (Admin). Custom roles by hand.

## Open questions
None.
