<?php

// spec: 027-reports
return [
    'title' => 'Reports', 'subtitle' => 'Everything is worked out from live data, without voided documents.', 'none' => 'No report is open to you.',
    'all' => 'All reports', 'print' => 'Print', 'period' => 'Period', 'from' => 'From', 'to' => 'To', 'bad_range' => 'The dates are not right. The first date cannot be after the last one.',
    'empty' => 'Nothing to show for this period.', 'total' => 'Total', 'hidden' => 'Hidden', 'pages' => 'Pages', 'previous' => 'Previous', 'next' => 'Next', 'showing' => ':from–:to of :total',
    'as_of' => 'As of :date', 'printed_by' => 'Printed by :name, :time',
    'presets' => ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month'],
    'groups' => ['sales' => 'Sales and delivery', 'money' => 'Money and dues', 'profit' => 'Profit', 'stock' => 'Stock'],
    'names' => [
        'sales' => 'Daily and monthly sales', 'sales-breakdown' => 'Sales by product and retailer', 'price-changes' => 'Price changes', 'delivery' => 'Delivery', 'due' => 'Retailer due and aging', 'over-limit' => 'Over credit limit',
        'supplier-due' => 'Supplier due', 'expense' => 'Expenses', 'salary' => 'Salary', 'cash-flow' => 'Cash flow', 'vat' => 'VAT and turnover tax', 'profit' => 'Profit summary', 'profit-loss' => 'Profit and loss', 'stock' => 'Stock and low stock', 'expiry' => 'Expiry',
    ],
    'about' => [
        'sales' => 'Sales, returns and collections per day or month', 'sales-breakdown' => 'What sells most and who buys most', 'price-changes' => 'Who changed which price and when', 'delivery' => 'By status, driver and courier',
        'due' => 'Who owes how much, and for how long', 'over-limit' => 'Who is over the limit now, and which invoices went past it', 'supplier-due' => 'Whom we have to pay', 'expense' => 'By category and month', 'salary' => 'What each person was paid, by salary month',
        'cash-flow' => 'Money in and out of each account', 'vat' => 'VAT to pay after input VAT, or turnover tax', 'profit' => 'From sales to net profit at a glance', 'profit-loss' => 'The full statement with returns and every expense category', 'stock' => 'What is left and what runs low', 'expiry' => 'Lots past or near their expiry date',
    ],
    'filters' => ['by' => 'Group by', 'of' => 'Sales of', 'unit' => 'Quantity', 'top' => 'How many', 'area' => 'Area', 'min' => 'Minimum due', 'show' => 'Show', 'category' => 'Category', 'date' => 'Date used', 'in' => 'Where'],
    'options' => [
        'by' => ['day' => 'Day', 'month' => 'Month'], 'of' => ['product' => 'Products', 'retailer' => 'Retailers'], 'unit' => ['split' => 'Large and small units', 'base' => 'Smallest unit only'],
        'top' => ['all' => 'All', '10' => 'Top 10', '20' => 'Top 20', '50' => 'Top 50'], 'area' => ['all' => 'All areas'], 'show' => ['all' => 'All products', 'low' => 'Only low or out'], 'category' => ['all' => 'All categories'],
        'date' => ['created' => 'Day the delivery was made', 'trip' => 'Trip date'], 'in' => ['all' => 'All', 'product' => 'Product prices', 'invoice' => 'Invoice prices'],
    ],
    'columns' => [
        'date' => 'Date', 'month' => 'Month', 'time' => 'Time', 'invoices' => 'Invoices', 'gross' => 'Gross', 'discount' => 'Discount', 'vat' => 'VAT', 'net_sales' => 'Net sales', 'returns' => 'Returns', 'net' => 'After returns', 'collected' => 'Collected',
        'product' => 'Product', 'sku' => 'SKU', 'sold_qty' => 'Quantity sold', 'returned_qty' => 'Quantity returned', 'value' => 'Sales', 'cost' => 'Cost', 'margin' => 'Margin', 'retailer' => 'Retailer', 'code' => 'Code', 'paid' => 'Paid', 'due_change' => 'Due change',
        'phone' => 'Phone', 'area' => 'Area', 'due' => 'Due', 'advance' => 'Advance held', 'oldest' => 'Oldest', 'b30' => '0–30 days', 'b60' => '31–60 days', 'b90' => '61–90 days', 'b90p' => 'Over 90 days',
        'limit' => 'Limit', 'excess' => 'Excess', 'invoice' => 'Invoice', 'due_before' => 'Due before', 'total' => 'Total', 'stock' => 'Stock', 'pieces' => 'In smallest unit', 'minimum' => 'Minimum', 'status' => 'Status', 'stock_value' => 'Value (at cost)',
        'expiry' => 'Expiry', 'days_left' => 'Days left', 'line' => 'Line', 'amount' => 'Amount', 'supplier' => 'Supplier', 'last_payment' => 'Last payment', 'last_purchase' => 'Last purchase',
        'deliveries' => 'Deliveries', 'delivered' => 'Delivered', 'driver' => 'Driver', 'trips' => 'Trips', 'trip' => 'Trip', 'courier' => 'Courier', 'fee' => 'Courier fee', 'method' => 'Method', 'age' => 'Days',
        'user' => 'Who', 'record' => 'Where', 'price_type' => 'Price', 'old_price' => 'Old', 'new_price' => 'New', 'reason' => 'Reason', 'staff' => 'Staff', 'monthly' => 'Monthly salary', 'salary' => 'Salary', 'advance_paid' => 'Advance', 'bonus' => 'Bonus', 'deduction' => 'Deduction',
        'paid_out' => 'Paid out', 'remaining' => 'Left to settle (hint)', 'category' => 'Category', 'account' => 'Account', 'opening' => 'Opening', 'in' => 'In', 'out' => 'Out', 'net_flow' => 'Net', 'closing' => 'Closing',
    ],
    'tables' => [
        'over_now' => 'Over the limit now', 'over_invoices' => 'Invoices saved over the limit in this period', 'expired' => 'Expired', 'expiring' => 'Expiring soon', 'by_status' => 'By status', 'by_driver' => 'By driver', 'by_courier' => 'By courier',
        'open' => 'Not delivered yet', 'by_category' => 'By category', 'by_month' => 'By month',
        'vat_registered' => 'VAT registered documents', 'vat_turnover' => 'Turnover tax documents',
    ],
    'lines' => [
        'invoiced' => 'Invoices (without VAT)', 'invoiced_plain' => 'Invoices', 'returns' => 'Returns', 'net_sales' => 'Net sales', 'cogs' => 'Cost of goods sold', 'gross_profit' => 'Gross profit', 'damage_loss' => 'Damage loss', 'expenses' => 'Expenses', 'salary' => 'Salary cost', 'other_income' => 'Other income', 'net_profit' => 'Net profit',
        'vat_invoices' => 'VAT on invoices', 'vat_credit_notes' => 'VAT on credit notes', 'vat_output' => 'Output VAT', 'vat_purchases' => 'VAT on purchases', 'vat_supplier_returns' => 'VAT on supplier returns', 'vat_input' => 'Input VAT', 'vat_payable' => 'Net VAT payable',
        'turnover_sales' => 'Net sales', 'turnover_tax' => 'Turnover tax (:rate%)',
    ],
    'stock_status' => ['ok' => 'OK', 'low' => 'Low', 'out' => 'Out'],
    'price' => ['product' => 'Product list', 'mrp' => 'MRP', 'wholesale_price' => 'Wholesale price', 'unit_price' => 'Invoice price'],
    'notes' => [
        'vat' => 'Each document counts by the tax mode it was saved in. Turnover tax uses the rate set today. This is a working sheet, not a return: confirm the figures with your VAT consultant.',
        'sales' => 'Net sales are after discount and without VAT. Returns count on the date of the credit note.', 'breakdown' => 'Figures are without VAT. A discount on the whole invoice is shared over its products. Due change includes VAT.',
        'sales_plain' => 'Net sales are after discount. Returns count on the date of the credit note.', 'breakdown_plain' => 'A discount on the whole invoice is shared over its products.',
        'aging' => 'Payments are not tied to one invoice. For this report only, the oldest due is taken as paid first.', 'stock_value' => 'Value is the quantity of each lot times its purchase cost.', 'expiry' => 'Lots that expire within :days days are listed. The settings page changes that window.',
        'profit' => 'Owner money and purchases are not here. Purchase cost reaches profit when the goods are sold. Salary counts on the day it was paid.', 'salary_hidden' => 'You may not see salaries, so salary and net profit are hidden.', 'no_cost' => 'You may not see costs, so only net sales are shown.',
        'delivery' => 'The "Not delivered yet" list does not change with the period.', 'salary' => 'Counted by the month the salary was for, not by the day it was paid. Monthly salary is the current one.', 'cash_flow' => 'A transfer between accounts counts on both sides, so it does not change the total net.',
    ],
];
