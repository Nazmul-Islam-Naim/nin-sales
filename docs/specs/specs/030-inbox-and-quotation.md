---
id: 030
title: Inbox and quotation
status: built
date: 2027-01-02
instruction: docs/specs/instructions/030-inbox-and-quotation.md
---

# Spec 030: Inbox and quotation

## Summary
Website requests arrive in an inbox. From a request staff make an order or a quotation with the lines already filled in. A quotation can be printed and later turned into an order.

## Problem & Goal
Requests from the catalog (029) are stored but nobody can read them. Goal: no request is lost, and turning one into a sale takes a few clicks without retyping.

## Scope
In: inbox, quotations, conversion, print, permissions, tests.
Out: sending messages, customer login, editing a saved quotation.

## Analysis
- **Existing work:** requests (029), order form and `InvoiceService` (012), print (015), retailers (007), VAT (024).
- **Risks:**
  1. Two calculations drifting apart. Mitigation: a quotation uses the invoice calculation, and its form extends the order form.
  2. One quotation turned into two invoices. Mitigation: the source row is locked and linked in the same transaction as the invoice.
  3. An old price slipping into a sale. Mitigation: the order re-checks list prices, and the form shows every line whose price moved. An expired quotation loads today's prices.
  4. Staff without the price-change permission converting a special price. Mitigation: they get the list price and a notice; the server refuses anything else.

## Design

### Data
- `website_requests` gains `retailer_id`, `invoice_id`, `staff_note`, `handled_by`, `handled_at`.
- `quotations`: `quotation_no` (`QT-000001`, gapless), `website_request_id`, `retailer_id`, `quotation_date`, `valid_until`, totals and VAT snapshot as on an invoice, `note`, `status` (open, ordered, cancelled), `invoice_id`, `idempotency_token`, `created_by`. Expired is derived: open and past `valid_until`.
- `quotation_items`: unit, quantity, list price, unit price, MRP, discount, VAT, line total.

### Permissions
`inbox.manage`, `quotation.view`, `quotation.create` (also cancels). Turning anything into an order needs `invoice.create`. The migration gives the new keys to the existing Manager and Sales roles.

### Pages
| Route | Content |
|---|---|
| `/inbox` | requests by state, type and search; count of new ones in the menu |
| `/inbox/{id}` | contact, lines, retailer, state, staff note, linked documents, "make order", "make quotation" |
| `/quotations` | list with state and search |
| `/quotations/create` | order form without payment, with a valid-until date; `?request=` or `?from=` fills it |
| `/quotations/{id}` | detail, print, copy, cancel, "make order" |
| `/orders/create?request=` or `?quotation=` | the order form filled from the source |
| `/retailers/create?request=` | a new retailer filled from the request |

### Rules
- Saving an order from a request or quotation marks the source done or ordered and links the invoice. If that invoice is later voided, the source can be ordered again.
- Making a quotation moves a new request to contacted.
- A saved quotation is never edited: copy it, then cancel the old one.
- Products no longer on sale are left out of the filled form and named in a notice.

## Acceptance & Test criteria
1. Without the permissions the pages and menu items are hidden and answer 403.
2. The inbox lists requests by state, type and search, and the menu shows the number of new ones.
3. State and staff note can be changed; the change is in the audit log. A request with an active invoice keeps its state.
4. A matching phone picks the retailer; another can be picked; a new one can be created from the request and comes back linked.
5. A request fills the order and quotation forms; unavailable products are named.
6. A quotation stores the same totals an invoice would, changes no stock or due, and defaults to 7 days.
7. A changed price needs the permission, also against a forged request.
8. Ordering from a quotation links both, closes the request, and works only once, also under a double click. After the invoice is voided it works again.
9. Moved prices are shown; an expired quotation loads today's prices.
10. Cancel works only on an open quotation; copy fills a new form.
11. The print shows quotation prices and the valid-until date, and no cost.
12. Bangla and English, phone width and dark mode work.

## Deploy notes
Run `php artisan migrate`, then `php artisan db:seed --class=PermissionSeeder` and `--class=RoleSeeder` (Admin gets new keys there). Custom roles are changed by hand on the Roles page.

## Open questions
None.
