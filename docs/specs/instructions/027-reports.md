---
id: 027
title: Reports
date: 2026-12-10
status: frozen
---

# Instruction 027: Reports

## Original request
Sheet requirement REQ-027 (source: PRD 3.12 and 3.15, screens J1 to J15):
"Sales, due and aging, over-limit, stock, expiry, profit and loss, supplier due, delivery, price changes, expense, cash flow (plus salary and VAT reports), all with date filters and print"

User: "ok" to the card for REQ-027, and "ok" to the question on profit visibility: only holders of `report.profit` see profit, by default Admin and Accountant, not Manager and not Sales.

## Assumptions & corrections
1. No new tables and nothing stored: every report is computed from existing data through the query services built in earlier specs (RetailerBalance, SupplierBalance, StockQuery, ExpenseQuery, IncomeQuery, SalaryQuery, CashBookService, VatReportData) and direct reads of invoices, credit notes, damages, deliveries and the audit log.
2. Profit formula: net sales (invoices minus credit notes, without VAT) minus cost of goods sold (`cost_at_sale`, with returned items reversed) minus damage loss minus expenses minus salary cost (salary, advance, bonus; never deductions) plus other income. Owner capital and withdrawal never appear. Gross profit is net sales minus cost of goods sold.
3. Damaged items on a credit note have their cost reversed from cost of goods sold like any returned item, and their loss is counted once through the damage record, so nothing is double counted.
4. Cost and profit figures appear only for users who hold `report.profit` (and `product.view_cost` for per-product cost). A user without `salary.view` sees salary and net profit as hidden in the profit report, so salary cannot be back-calculated.
5. Aging buckets (0 to 30, 31 to 60, 61 to 90, over 90 days) use a reporting-only first-in-first-out allocation: payments and credit notes are applied to the oldest charges first, opening due being the oldest; what remains is aged from its date. A retailer with an advance has no buckets.
6. Over-limit report: retailers whose current due exceeds their credit limit and by how much, and a second list of invoices that were created over limit.
7. Stock value is shown only to users who may view cost; otherwise quantities only. Low-stock and expiry are separate pages.
8. Price-change report reads the audit log (`invoice.price_changed`, `product.price_changed`): who, from, to, which invoice or product.
9. Delivery report: by date and status with driver, courier and trip totals.
10. VAT report appears only when tax mode is not off; it carries the draft-layout warning of spec 024.
11. Expense report by category and month; cash flow per account (in, out, net) using the Cash Book totals.
12. Filters: date range (default this month), plus retailer, product, category or account where relevant; sortable columns. Voided and reversed documents are excluded everywhere.
13. Print: every report prints on A4 with the company header, filters used and a footer showing who printed and when. No Excel export in Phase 1.
14. Default Manager role excludes `report.profit` (spec 003 amended); Accountant keeps all `report.*`.

## Agreed scope
- Reports hub and fifteen report pages (J1 to J15), `ReportService` classes, print templates, permission checks, tests.

## Out of scope
- Excel or PDF export and export log, scheduled or emailed reports, custom report builder, charts beyond simple totals (charts belong to the dashboard), retailer ledger statements, branch or multi-company reports.
