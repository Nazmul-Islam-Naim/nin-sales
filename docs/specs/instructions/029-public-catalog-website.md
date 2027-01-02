---
id: 029
title: Public catalog website
date: 2027-01-02
status: frozen
---

# Instruction 029: Public catalog website

## Original request
Sheet requirement REQ-029 (source: PRD §8, Phase 2):
"Category-wise products, MRP only, login-free order/quotation request, spam protection"

User: "age browser test koro then phase 2 start koro", then, to the card for REQ-029: "ha, commit kore push koro, catalog website er spec likhe banao"

## Assumptions & corrections
1. The catalog lives at `/shop` on the same server. The login page and every staff page stay as they are.
2. Only MRP is public. Wholesale price, cost and stock quantity never reach a public page.
3. A request needs a name, a phone number and product quantities. It does not reduce stock and does not create an invoice.
4. Spam protection is a simple addition sum, a hidden field and an hourly limit. No external captcha service.
5. The website is off by default. Every product has "show on website" on by default, so the owner reviews the list before switching the site on.
6. The inbox and quotation (REQ-030) follow right after. The site should be switched on for real visitors only when both are done.

## Agreed scope
- Product list and product page, request form, tables that store requests, a website on/off switch in Settings, tests.

## Out of scope
- Reading or answering requests (REQ-030), online payment, customer accounts, stock display, a separate domain, external captcha.
