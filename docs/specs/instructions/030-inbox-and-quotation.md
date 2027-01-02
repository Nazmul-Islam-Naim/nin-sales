---
id: 030
title: Inbox and quotation
date: 2027-01-02
status: frozen
---

# Instruction 030: Inbox and quotation

## Original request
Sheet requirement REQ-030 (source: PRD §8, Phase 2):
"Requests inbox, request to Order/Quotation, quotation to Order"

User, to the card for REQ-030: "ha, commit kore push koro, inbox o quotation banao"

## Assumptions & corrections
1. A request has four states: new, contacted, done, cancelled.
2. When the phone number matches, the existing retailer is picked automatically. Otherwise staff pick one or create a new retailer.
3. A quotation starts with wholesale prices; they can be changed with the price-change permission. It is valid for 7 days by default and the date can be changed.
4. A quotation changes no stock and no due. When it becomes an order, prices and stock are checked again.
5. Admin, Manager and Sales get these pages.

## Agreed scope
- Inbox list and detail, quotation list, form, detail and print, request to order or quotation, quotation to order, new permissions, tests.

## Out of scope
- Sending the quotation by SMS, WhatsApp or email, customer login, editing a saved quotation, automatic expiry messages.
