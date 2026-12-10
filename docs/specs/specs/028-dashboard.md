---
id: 028
title: Dashboard
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/028-dashboard.md
---

# Spec 028: Dashboard

## Summary
The landing page after login: period-filtered KPI cards, a 30-day sales chart with top products and retailers, a set of attention lists, and quick actions, every part shown only to users who hold its permission.

## Problem & Goal
The owner and staff should see in seconds what needs attention today: sales, money in, money owed, cash, and problems such as low stock or overdue dues. Goal: a calm, fast page that reuses existing services, never exposes sensitive figures to the wrong role, and stays useful when data is empty or a part fails.

## Scope
In: B1 page, `DashboardService`, chart and table components, section-level loading and errors, short cache, permissions, tests.
Out: custom widgets, auto-refresh, notifications, export, mobile app.

## Analysis
- **Existing work:** specs 001 to 027. Placeholder dashboard route (001); `dashboard.view` and default role sets (003); report and profit services (027); `RetailerBalance` (007), `SupplierBalance` (008), `AccountBalance` (009); `StockQuery` (011); `ExpenseQuery` (017); `RecurringExpenseQuery::due()` (020); delivery and trips (019); backup failure flag (001); Settings thresholds (025); design system tokens and components (001).
- **Data:** no schema change.
- **Risks:**
  1. Leaking cost, profit or salary through cards or charts. Mitigation: each section checks its permission on the server and the service omits the data; HTML scan tests per role.
  2. Slow first screen. Mitigation: shell first, sections load independently, 60-second cache per section and user-scope, aggregates in SQL with existing indexes.
  3. One broken query taking the whole page down. Mitigation: each section is isolated with its own error state.
  4. Charts that only work with colour or a mouse. Mitigation: a table twin for each chart, labelled axes, keyboard-focusable summary.
  5. Stale numbers after a sale. Mitigation: 60-second cache plus a visible "updated at" time and a refresh button.

## Design

### Sections and permissions
| Section | Content | Permission |
|---|---|---|
| Sales today | net sales, invoice count | `report.sales` |
| Collection today | payments received | `payment.view` |
| Retailer due | total due, count with due | `retailer.view` |
| Supplier due | total due | `supplier.view` |
| Cash and bank | balance per account and total | `account.view` |
| Month expense | this month's expense | `expense.view` |
| Profit today | net profit for the period | `report.profit` (hidden when salary is hidden) |
| Sales chart | 30 days of net sales | `report.sales` |
| Top products and retailers | top 5 of this month, value and quantity | `report.sales` |
| Low stock | 5 lowest vs minimum | `stock.view` |
| Expiring soon | 5 nearest lots | `stock.view` |
| Over limit | 5 retailers over limit | `report.due` |
| Oldest dues | 5 retailers by oldest due date | `report.due` |
| Deliveries | pending and on-the-way, 5 oldest | `delivery.view` |
| Recurring expenses due | items due this month | `expense.manage` |
| Backup warning | shown when the last backup failed | `settings.backup` |

The Delivery role sees only a "my trips" list (own trips and deliveries, no prices) from the delivery service.

### DashboardService
`sections(User, Period): array` returns only the sections the user may see, each with a loader callable. Each loader calls the existing service (no new queries beyond thin aggregations), returns a small data object, and is cached for 60 seconds under a key made of section, period and the user's permission set (so figures never cross role boundaries). `refresh` clears the keys for the user. Period: today, this week (Saturday to Friday, matching the business week), this month; it applies to cards and charts only.

### Page behaviour
Livewire page with the shell rendered immediately; each section is a lazy child component with a skeleton and an error state ("could not load, try again") that does not affect others. A header strip shows the period filter, the "updated at" time and a refresh button. Quick actions (new order, POS, collect payment, new expense) are shown only when the matching permission exists. Empty states: for example no sales yet shows "No sales yet. Create your first order" with a link; no products shows "Add your first product".

### Charts
A simple SVG or lightweight component (no heavy library): a bar chart for 30 days and horizontal bars for the top lists, labelled axes, tabular data twin below in a collapsed "see table" control, colours from the design tokens with direct labels so meaning never rests on colour alone. Top lists show quantity and value, never cost or margin.

### Roles (defaults from spec 003)
Admin sees all; Manager all except profit; Accountant the money sections and reports it holds; Sales the sales sections, its quick actions and stock alerts; Delivery only its trip list. Because every section is permission-driven, tuned role permissions change the dashboard automatically.

### Redirect
Login lands on the dashboard when `dashboard.view` exists; otherwise on the first menu item the user may open; never on a 403.

## Acceptance & Test criteria
1. Each section shows exactly the data of the underlying service for crafted data (sales, collection, dues, balances, expense, profit, charts, lists).
2. A user sees only sections whose permission they hold; the rendered HTML for a Sales user contains no cost, profit, salary, supplier due or account balance (scan); a Manager sees no profit.
3. With salary hidden, the profit section is hidden too.
4. Delivery role sees only its own trips and deliveries and no prices; it cannot open other drivers' deliveries from the dashboard.
5. Changing the period filter updates cards and charts but not the attention lists.
6. A failing section (forced exception) shows its own error state and retry, and all other sections still render.
7. A second load within 60 seconds uses the cache (no new queries for that section), the refresh button forces fresh data, and two users with different permissions never share cached sections.
8. Each chart has a data table twin with the same figures; top lists show no cost or margin.
9. Empty database shows helpful empty states with links, not zero cards.
10. Quick actions appear only with the matching permission and link to the right screens.
11. A user without `dashboard.view` is redirected to the first allowed page, never to a 403; a user with no allowed page sees a plain "no access, contact admin" message.
12. The page renders its shell within a second and sections load independently on a dataset of 50,000 invoices (index check).
13. Bangla and English digits and the currency symbol follow the user and Settings preferences; layout stacks on a phone width.

## Deploy notes
- No migration. Permissions already seeded; nothing new to add except confirming the Delivery role has `dashboard.view`.
- Use the default cache driver (file or database); no Redis needed.

## Open questions
1. Which week start should "this week" use? Assumed Saturday (Bangladesh business week); change in Settings later if needed.
2. Should the Sales role see the over-limit list so staff know before booking? Assumed no.
3. Do you want a "today's profit" card at all, or only on the reports page? Assumed yes for permitted users.
