<?php

// spec: 028-dashboard

return [
    'period' => ['label' => 'Period', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month'],
    'updated_at' => 'Updated: :time', 'refresh' => 'Refresh', 'see' => 'See all', 'retry' => 'Try again', 'lakh' => 'L', 'thousand' => 'K',
    'failed' => 'Could not load ":name".',
    'backup_failed' => 'The last backup failed.',
    'actions' => ['order' => 'New order', 'pos' => 'POS', 'payment' => 'Collect payment', 'expense' => 'New expense'],
    'sections' => [
        'sales' => 'Net sales', 'collection' => 'Collection', 'profit' => 'Net profit', 'expense' => 'Expenses', 'retailer_due' => 'Retailers owe you', 'supplier_due' => 'You owe suppliers', 'cash' => 'Cash and bank',
        'chart' => 'Net sales by day', 'top_products' => 'Top products', 'top_retailers' => 'Top retailers', 'low_stock' => 'Low stock', 'expiring' => 'Expiring soon', 'over_limit' => 'Over the credit limit',
        'oldest_dues' => 'Oldest dues', 'deliveries' => 'Deliveries', 'my_trips' => 'My deliveries', 'recurring' => 'Recurring expenses due', 'backup' => 'Backup',
    ],
    'notes' => [
        'invoices' => ':n invoices', 'returns' => 'returns :amount', 'payments' => ':n payments', 'shops' => ':n shops', 'suppliers' => ':n suppliers', 'profit' => 'After cost, expenses and salary',
        'qty' => 'Quantity :n', 'deliveries' => ':pending waiting, :way on the way', 'expiring' => ':expired expired, :soon expiring', 'out' => 'Out of stock', 'left' => ':n left', 'min' => 'Minimum :n',
        'expired' => 'Expired', 'expires_today' => 'Expires today', 'expires_in' => 'In :n days', 'excess' => ':amount over', 'due_limit' => 'Due :due, limit :limit', 'since' => 'Since :date (:n days)',
        'overdue' => ':n days late', 'due_today' => 'Due today',
    ],
    'chart' => ['total' => 'total :amount', 'best' => 'best day :date, :amount', 'table' => 'See as a table', 'date' => 'Date', 'net' => 'Net sales'],
    'empty' => [
        'products' => 'No products yet.', 'products_text' => 'Add a product to start selling.', 'add_product' => 'Add your first product',
        'sales' => 'No sales yet.', 'sales_link' => 'Create your first order', 'profit' => 'Shown after the first sale.', 'retailer_due' => 'No retailers yet.', 'retailer_due_link' => 'Add a retailer', 'supplier_due' => 'No suppliers yet.', 'supplier_due_link' => 'Add a supplier',
        'top' => 'No sales in this period.', 'low_stock' => 'Every product is above its minimum.', 'expiring' => 'Nothing is about to expire.', 'over_limit' => 'No shop is over its limit.', 'oldest_dues' => 'Nobody owes you.',
        'deliveries' => 'No open deliveries.', 'my_trips' => 'You have no deliveries now.', 'recurring' => 'Everything is paid this month.',
    ],
    'no_access' => ['title' => 'You have no access yet', 'text' => 'Ask the admin to give your account a role.'],
];
