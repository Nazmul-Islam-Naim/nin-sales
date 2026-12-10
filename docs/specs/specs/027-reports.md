---
id: 027
title: Reports
status: draft
date: 2026-12-10
instruction: docs/specs/instructions/027-reports.md
---

# Spec 027: Reports

## Summary
A reports hub and fifteen report pages (sales, product and retailer sales, due and aging, over-limit, stock, expiry, profit and loss, supplier due, delivery, price changes, salary, VAT, expense, cash flow) computed live from existing data, with date filters, permission-controlled visibility of cost, profit and salary, and A4 print.

## Problem & Goal
The owner must see where money and stock stand and whether the business earns a profit, without spreadsheets. Goal: correct, consistent numbers that reuse the same services as the rest of the system, hide sensitive figures from people who should not see them, and stay fast enough for a small team.

## Scope
In: hub, J1 to J15, report services, print templates, filters, permissions, tests.
Out: export, scheduling, custom builder, dashboard charts, ledger statements, multi-branch.

## Analysis
- **Existing work:** specs 001 to 026. Query services: `RetailerBalance` (007), `SupplierBalance` (008), `StockQuery` (011), `ExpenseQuery` (017), `IncomeQuery` (021), `SalaryQuery` (022), `CashBookService` (023), `VatReportData` (024). Data: invoices and items with `cost_at_sale` (012), credit notes and damages (014), deliveries and trips (019), the audit log (005), print profiles (015). Roles and `report.*` permissions (003).
- **Data:** no schema change. Indexes already exist on invoice date, status and retailer; add `credit_notes(note_date)`, `damages(damage_date)` and `deliveries(status, created_at)` indexes if missing (delivery reports filter by the delivery's creation date or its trip's `trip_date`).
- **Risks:**
  1. Profit counting something twice or missing it. Mitigation: one `ProfitService` with an explicit formula and tests on crafted data for each component, including returns, damaged returns and owner money.
  2. Leaking cost, profit or salary. Mitigation: server-side check in each report service, figures removed from the data (not just hidden in the page), and tests that scan the rendered HTML.
  3. Slow pages as data grows. Mitigation: aggregate in SQL with date and foreign-key indexes, paginate lists, limit aging to retailers with a positive due.
  4. Reports disagreeing with account or retailer balances. Mitigation: reuse the balance and query services; tests compare totals.
  5. Aging misread because payments are not invoice-specific. Mitigation: the page states that the first-in-first-out allocation is for reporting only.

## Design

### Structure
`App\Reports\*` one class per report with `run(ReportFilter): ReportResult` (rows, totals, notes) and a Livewire page per report sharing a filter bar and a print view. A `ReportRegistry` lists the reports with their permission, used by the hub. Services return plain arrays and never touch the UI.

### Reports
- **J1 Daily and monthly sales** (`report.sales`): per day or month: invoice count, gross, discount, VAT, net sales, credit notes, net after returns, collections received; toggle day or month.
- **J2 Product-wise and retailer-wise sales** (`report.sales`): two tabs; product: quantity (in the chosen unit), sales value, returns; retailer: invoices, value, paid, due change; sort and top-N; product cost and margin columns only with `report.profit` and `product.view_cost`.
- **J3 Retailer due and aging** (`report.due`): per retailer: due, advance, oldest due date, buckets (0 to 30, 31 to 60, 61 to 90, over 90), totals row; filters by area and minimum due; the first-in-first-out note.
- **J4 Over-limit** (`report.due`): retailers over limit now (due, limit, excess) and invoices created with the over-limit flag in the period.
- **J5 Stock and low-stock** (`report.stock`): per product: quantity (shown in carton and pieces), minimum, status (OK or low with icon and text), value only for cost viewers; filter low only.
- **J6 Expiry** (`report.stock`): lots expired and expiring within the warning window (from Settings), with quantity, days left and value for cost viewers.
- **J7 Profit** (`report.profit`) and **J13 Profit and Loss**: see below; J7 is the summary, J13 the full statement with expense by category.
- **J8 Supplier due** (`report.supplier`): per supplier: due, advance, last payment date, last purchase date.
- **J9 Delivery** (`report.delivery`): deliveries by status and method in the period, per driver and courier totals, pending and on-the-way list with age.
- **J10 Price changes** (`report.price_changes`): from the audit log, who, when, old and new price, invoice or product, reason; link to the record.
- **J11 Salary** (`salary.view`): per staff and month: salary, advances, bonus, deductions, paid, balance helper; totals.
- **J12 VAT** (`report.vat`, only when tax mode is not off): month picker; output VAT, input VAT, net payable, turnover tax in turnover mode, from `VatReportData`; draft-layout warning.
- **J14 Expense** (`report.expense`): by category and month with totals; link to entries.
- **J15 Cash flow** (`report.cash_flow`): per account: opening, in, out, net, closing from the Cash Book totals; overall totals.

### Profit and loss (`ProfitService::statement(from, to)`)
```
net sales            = sum(invoice.total - invoice.vat_total) - sum(credit_note.total - credit_note.vat_total)   (non-void, by document date)
cost of goods sold   = sum(invoice_item.cost_at_sale x base_qty) - sum(credit_note_item.cost_at_sale x base_qty)
gross profit         = net sales - cost of goods sold
damage loss          = sum(damage.quantity x damage.unit_cost)            (non-void, includes damages from credit notes)
expenses             = ExpenseQuery::total(from, to)
salary cost          = SalaryQuery::costTotal(from, to)                    (salary + advance + bonus, never deduction)
other income         = IncomeQuery::total(from, to)
net profit           = gross profit - damage loss - expenses - salary cost + other income
```
Owner capital and withdrawal never enter. Purchases are not expenses (cost reaches profit through cost of goods sold). With tax mode off `vat_total` is zero. Users without `report.profit` get 403; users with `report.profit` but without `salary.view` see the salary line and net profit shown as hidden, and expense by category still shows. Cost-based lines need `product.view_cost`; without it the statement shows only net sales and a notice.

### Aging method (`AgingService::forRetailers(asOf)`)
For each retailer with a positive due: collect charges (opening due at `opening_date`, each non-void invoice at its date) in date order; collect credits (non-void payments and credit notes) as one total; apply the total to the oldest charges first; each remaining charge is bucketed by `asOf - chargeDate`. The sum of buckets equals the retailer's due from `RetailerBalance`.

### Filters and print
A shared filter bar (date range with presets today, this week, this month, last month, custom; relevant extra filters). Defaults to this month. Print uses the A4 profile pipeline of spec 015 with company header, filter summary, table and a footer "printed by name, date and time"; print writes no audit row.

### Permissions
`report.sales`, `report.due`, `report.stock`, `report.profit`, `report.supplier`, `report.delivery`, `report.price_changes`, `report.vat`, `report.expense`, `report.cash_flow`, plus `salary.view` for J11. The hub shows only permitted reports. Seeder note: the Manager default excludes `report.profit` (spec 003 amended).

## Acceptance & Test criteria
1. Each report has a test with a small crafted dataset and exact expected figures; voided invoices, credit notes, payments, expenses and damages are excluded everywhere.
2. Profit statement: for crafted data covering sales, returns (restocked and damaged), damage, expense, salary (with advance and deduction), other income and owner capital and withdrawal, every line and the net profit match hand-calculated values; owner money changes nothing.
3. A damaged return counts its loss exactly once (cost of goods sold reversed, loss counted via the damage record).
4. With tax mode on, net sales exclude VAT; with it off the same formula still holds.
5. Aging buckets sum to the retailer's due from `RetailerBalance`; an advance retailer has no buckets; opening due is the oldest charge.
6. J5 shows low-stock status with icon and text, units as carton plus pieces, and no value without cost permission.
7. J6 lists expired and soon-to-expire lots using the Settings window.
8. J10 lists price changes from the audit log with the correct old and new values.
9. J11 and the salary line of the profit statement are visible only to `salary.view`; rendered HTML for other users contains no salary figure and net profit is hidden when salary is hidden.
10. A user without `report.profit` gets 403 on J7 and J13 and the hub does not list them; a Sales user sees no cost, margin or profit on J2 or anywhere else (HTML scan).
11. J12 is absent when tax mode is off.
12. Totals reconcile: J15 closing balances equal `AccountBalance`; J8 and J3 totals equal the sum of the balance services; J14 total equals `ExpenseQuery::total`.
13. Date filters are inclusive of both end days; custom ranges over a year work; defaults to this month.
14. Print of each report is A4 with header, filters and footer; no cost or profit appears in prints of users without the permission.
15. Report pages respond within a second for a dataset of 50,000 invoices on the development database (index check on date columns).

## Deploy notes
- Seeder adds the new `report.*` permissions; Manager default excludes `report.profit`.
- Add missing indexes through a migration (`credit_notes.note_date`, `damages.damage_date`, `deliveries(status, created_at)`).
- No cron or queue needed.

## Open questions
1. Is first-in-first-out aging acceptable, or should aging be per invoice (needs invoice-wise allocation, which was decided against)?
2. Should cost of goods sold use the average cost at sale (assumed) or the lot cost? Average cost was the earlier decision.
3. Should Manager see the sales report with discount totals? Assumed yes.
