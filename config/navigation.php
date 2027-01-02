<?php

// Sidebar source. Each item: key, label (lang key in lang/*/nav.php), route|url, icon (sprite id), group, permission.
// Items are filtered by Gate in the layout (permission null = always visible). Items without a built screen use url '#'.
return [
    'groups' => ['main' => null, 'business' => 'nav.group_business', 'accounts' => 'nav.group_accounts', 'admin' => 'nav.group_admin'],
    'items' => [
        ['key' => 'dashboard', 'label' => 'nav.dashboard', 'url' => '/', 'icon' => 'home', 'group' => 'main', 'permission' => 'dashboard.view'],
        ['key' => 'order', 'label' => 'nav.order', 'url' => '/orders/create', 'icon' => 'doc', 'group' => 'main', 'permission' => 'invoice.create'],
        ['key' => 'inbox', 'label' => 'nav.inbox', 'url' => '/inbox', 'icon' => 'inbox', 'group' => 'main', 'permission' => 'inbox.manage'],
        ['key' => 'quotation', 'label' => 'nav.quotation', 'url' => '/quotations', 'icon' => 'doc', 'group' => 'main', 'permission' => 'quotation.view'],
        ['key' => 'credit', 'label' => 'nav.credit', 'url' => '/credit-approvals', 'icon' => 'shield', 'group' => 'main', 'permission' => 'credit.approve'], // shown only while the rule is "approval"
        ['key' => 'invoice', 'label' => 'nav.invoice', 'url' => '/invoices', 'icon' => 'rows', 'group' => 'main', 'permission' => 'invoice.view'],
        ['key' => 'pos', 'label' => 'nav.pos', 'url' => '/pos', 'icon' => 'cart', 'group' => 'main', 'permission' => 'pos.use'],
        ['key' => 'deposit', 'label' => 'nav.deposit', 'url' => '#', 'icon' => 'cash', 'group' => 'main', 'permission' => 'deposit.view'],
        ['key' => 'payment', 'label' => 'nav.payment', 'url' => '/payments', 'icon' => 'cash', 'group' => 'main', 'permission' => 'payment.view'],
        ['key' => 'cheques', 'label' => 'nav.cheques', 'url' => '/cheques', 'icon' => 'card', 'group' => 'main', 'permission' => 'see-cheques'], // spec 033: derived from the payment view keys
        ['key' => 'credit_note', 'label' => 'nav.credit_note', 'url' => '/credit-notes', 'icon' => 'rows', 'group' => 'main', 'permission' => 'credit_note.view'],
        ['key' => 'reminder', 'label' => 'nav.reminder', 'url' => '/reminders', 'icon' => 'clock', 'group' => 'business', 'permission' => 'reminder.send'],
        ['key' => 'retailer', 'label' => 'nav.retailer', 'url' => '/retailers', 'icon' => 'store', 'group' => 'business', 'permission' => 'retailer.view'],
        ['key' => 'supplier', 'label' => 'nav.supplier', 'url' => '/suppliers', 'icon' => 'truck', 'group' => 'business', 'permission' => 'supplier.view'],
        ['key' => 'product', 'label' => 'nav.product', 'url' => '/products', 'icon' => 'box', 'group' => 'business', 'permission' => 'product.view'],
        ['key' => 'stock', 'label' => 'nav.stock', 'url' => '/stock', 'icon' => 'box', 'group' => 'business', 'permission' => 'stock.view'],
        ['key' => 'delivery', 'label' => 'nav.delivery', 'url' => '/deliveries', 'icon' => 'truck', 'group' => 'business', 'permission' => 'delivery.view'],
        ['key' => 'trip', 'label' => 'nav.trip', 'url' => '/trips', 'icon' => 'truck', 'group' => 'business', 'permission' => 'trip.view'],
        ['key' => 'purchase', 'label' => 'nav.purchase', 'url' => '/purchases', 'icon' => 'in', 'group' => 'business', 'permission' => 'purchase.view'],
        ['key' => 'supplier_return', 'label' => 'nav.supplier_return', 'url' => '/supplier-returns', 'icon' => 'rows', 'group' => 'business', 'permission' => 'purchase.view'],
        ['key' => 'supplier_payment', 'label' => 'nav.supplier_payment', 'url' => '/supplier-payments', 'icon' => 'cash', 'group' => 'business', 'permission' => 'supplier_payment.view'],
        ['key' => 'accounts', 'label' => 'nav.accounts', 'url' => '/accounts', 'icon' => 'cash', 'group' => 'accounts', 'permission' => 'account.view'],
        ['key' => 'cashbook', 'label' => 'nav.cashbook', 'url' => '/cash-book', 'icon' => 'book', 'group' => 'accounts', 'permission' => 'account.view'],
        ['key' => 'reconciliation', 'label' => 'nav.reconciliation', 'url' => '/bank-reconciliation', 'icon' => 'check', 'group' => 'accounts', 'permission' => 'account.reconcile'],
        ['key' => 'cash_count', 'label' => 'nav.cash_count', 'url' => '/cash-count', 'icon' => 'cash', 'group' => 'accounts', 'permission' => 'account.cash_count'],
        ['key' => 'expense', 'label' => 'nav.expense', 'url' => '/expenses', 'icon' => 'card', 'group' => 'accounts', 'permission' => 'expense.view'],
        ['key' => 'income', 'label' => 'nav.income', 'url' => '/other-income', 'icon' => 'in', 'group' => 'accounts', 'permission' => 'income.manage'],
        ['key' => 'owner', 'label' => 'nav.owner', 'url' => '/owner-money', 'icon' => 'cash', 'group' => 'accounts', 'permission' => 'owner.manage'],
        ['key' => 'staff', 'label' => 'nav.staff', 'url' => '/staff', 'icon' => 'user', 'group' => 'accounts', 'permission' => 'salary.view'],
        ['key' => 'report', 'label' => 'nav.report', 'url' => '/reports', 'icon' => 'chart', 'group' => 'accounts', 'permission' => 'report.view'],
        ['key' => 'account', 'label' => 'nav.account', 'url' => '/account', 'icon' => 'user', 'group' => 'admin', 'permission' => null],
        ['key' => 'roles', 'label' => 'nav.roles', 'url' => '/roles', 'icon' => 'shield', 'group' => 'admin', 'permission' => 'role.manage'],
        ['key' => 'users', 'label' => 'nav.users', 'url' => '/users', 'icon' => 'user', 'group' => 'admin', 'permission' => 'user.manage'],
        ['key' => 'audit', 'label' => 'nav.audit', 'url' => '/audit-log', 'icon' => 'book', 'group' => 'admin', 'permission' => 'audit.view'],
        ['key' => 'import', 'label' => 'nav.import', 'url' => '/imports', 'icon' => 'doc', 'group' => 'admin', 'permission' => 'import.run'],
        ['key' => 'import_history', 'label' => 'nav.import_history', 'url' => '/imports/history', 'icon' => 'clock', 'group' => 'admin', 'permission' => 'import.view'],
        ['key' => 'settings', 'label' => 'nav.settings', 'url' => '/settings', 'icon' => 'gear', 'group' => 'admin', 'permission' => 'settings.view'],
    ],
];
