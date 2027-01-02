---
id: 029
title: Public catalog website
status: built
date: 2027-01-02
instruction: docs/specs/instructions/029-public-catalog-website.md
---

# Spec 029: Public catalog website

## Summary
A login-free catalog at `/shop`: products by category with MRP, a request list the visitor fills, and a form that sends an order or quotation request. The owner switches the site on or off in Settings.

## Problem & Goal
Shops ask for the product list by phone. Goal: anyone can see the products and MRP and send a request at any time, without exposing internal figures and without filling the system with spam.

## Scope
In: `/shop` pages, request storage, spam protection, settings switch, staff preview while the site is off, tests.
Out: inbox and quotation (REQ-030), payment, customer accounts, stock display.

## Analysis
- **Existing work:** products, units, categories, images and `show_on_website` (006), settings registry and audit (025), phone normalisation (007).
- **Risks:**
  1. Leaking wholesale price, cost or stock. Mitigation: public queries select named columns only, so the values are never loaded; tests scan the HTML.
  2. Spam. Mitigation: sum, hidden field, hourly limit per IP and per phone.
  3. Double click saving two requests. Mitigation: a unique submit token per form.
  4. A product hidden or removed while it sits in a visitor's list. Mitigation: the list is re-read from the database on every page and on submit.
  5. Requests arriving that nobody can read before REQ-030. Mitigation: off by default, and the settings page says so.

## Design

### Visibility
A product is public when it is active, not deleted and `show_on_website` is on. Everything under `/shop` answers 404 while `website_enabled` is `0`. A user with `settings.manage` can still browse it as a preview, with a banner, but cannot send a request.

### Pages
| Route | Content |
|---|---|
| `GET /shop` | search by name, category filter (a parent includes its children), 24 products per page |
| `GET /shop/products/{id}` | image, description, each unit with its MRP, add to request list |
| `POST /shop/list` | add a unit, or set a quantity; 0 removes it |
| `GET /shop/request` | the list and the form |
| `POST /shop/request` | save the request |
| `GET /shop/request/done` | thank-you page with the reference |

Plain controller and Blade pages with normal forms: they work without JavaScript and hold no component state in the browser. The list lives in the session (at most 50 lines).

### Data
- `website_requests`: `reference` (random, unique), `type` (order, quotation), `name`, `phone`, `shop_name`, `address`, `note`, `status` (default `new`), `submit_token` (unique), `ip`, timestamps.
- `website_request_items`: request, product and unit (both set to null if the row is deleted), and a snapshot of `product_name`, `unit_name`, `qty`, `mrp`.
- Setting `website_enabled`, default `0`.

### Spam rules
- The sum is kept in the session and changes after every attempt.
- A filled hidden field shows the thank-you page but saves nothing.
- Per hour: 10 attempts per IP (saved requests and wrong sums) and 5 saved requests per phone.

## Acceptance & Test criteria
1. Off by default: `/shop` pages answer 404 for visitors; the login page is unchanged.
2. `settings.manage` can switch it on and off, the change is in the audit log; others get 403.
3. While off, `settings.manage` sees a preview with a banner and cannot send.
4. Only active, non-deleted products marked for the website appear; a hidden product's page is 404.
5. Category filter includes child categories; search works in Bangla and English; no result shows an empty state.
6. No page contains a wholesale price, cost or stock quantity.
7. A visitor adds, changes and removes units; fractions and Bangla digits are accepted; bad quantities are refused.
8. A valid request stores the lines with MRP snapshots, shows a reference and empties the list. Stock and invoices do not change.
9. Name, a valid Bangladeshi mobile number and at least one product are required.
10. Wrong sum, filled hidden field and the hourly limits store nothing.
11. The same form sent twice stores one request.
12. Bangla and English, phone width and dark mode work.

## Deploy notes
Run `php artisan migrate`. No new permission. Product images need `php artisan storage:link` (spec 006); without it visitors see broken images. Behind a proxy or CDN, configure trusted proxies, or every visitor shares one IP limit.

## Open questions
None.
