---
id: 028
title: Dashboard
date: 2026-12-10
status: frozen
---

# Instruction 028: Dashboard

## Original request
Sheet requirement REQ-026 (source: PRD 3.13, screen B1):
"KPI cards, 30-day chart, attention list, quick actions, role-based visibility"

User: "ok" to the card for REQ-026, including that the Delivery role sees only its own trip list.

## Assumptions & corrections
1. No new table and nothing stored: each card, chart and list calls an existing service from earlier specs (reports, retailer and supplier balances, account balances, stock, expense, recurring expense, delivery, backup flag). A short cache (60 seconds) protects the database; a refresh button bypasses it.
2. Cards, each shown only to users holding its permission: today's sales (`report.sales`), today's collection (`payment.view`), total retailer due, total supplier due, Cash and Bank balances (`account.view`), this month's expense (`expense.view`), today's profit (`report.profit`, hidden when salary is hidden, per spec 027).
3. Charts: sales per day for the last 30 days, top 5 products and top 5 retailers of the month. Each chart has a table twin so it never depends on colour or sight. No cost or margin appears in any chart.
4. Attention lists (5 items each with a "see all" link): low stock, expiring soon (days from Settings), over-limit retailers, oldest dues, pending or on-the-way deliveries, recurring expenses due, and a failed backup warning. Each has its own permission.
5. The period filter (today, this week, this month) applies to cards and charts only; attention lists always show the current state.
6. Roles: Sales sees sales, its quick actions and stock alerts; Accountant the money cards; Manager most things except profit; Admin everything; Delivery sees only a list of its own trips and deliveries, without prices.
7. Empty states explain the next step (for example "add your first product") instead of showing zero cards.
8. Loading: the page shell shows first and each section loads separately with a skeleton; one failing section shows "could not load, try again" and the rest keep working.
9. Quick actions (new order, POS, collect payment, new expense) appear only for permitted users.
10. A user without `dashboard.view` is redirected to the first page they may open. No auto-refresh.
11. Usable on a phone (cards stack in one column) but designed for desktop.

## Agreed scope
- Dashboard page (B1), `DashboardService`, chart and table components, per-section loading and error handling, caching, permissions, tests.

## Out of scope
- Custom or draggable widgets, per-user layout, auto-refresh, notifications, export, mobile app.
