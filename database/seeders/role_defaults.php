<?php

// Default role matrix (spec 003). Patterns use fnmatch: `*` = all keys, `payment.*` = a module.
// A leading `!` removes keys matched so far, so order matters. Edit freely; applied only on first seed.
return [
    'Admin' => ['*'],
    'Manager' => [
        '*',
        '!user.manage', '!role.manage', '!settings.*', '!salary.*', '!owner.manage', '!income.manage', '!report.profit',
        'settings.printer', 'settings.view', // spec open question: Manager keeps the printer profile
    ],
    'Sales' => [
        'retailer.view', 'retailer.update', 'product.view', 'stock.view', 'invoice.view', 'invoice.create',
        'invoice.print', 'invoice.change_price', 'pos.use', 'credit_note.view', 'payment.view', 'dashboard.view',
        'inbox.manage', 'quotation.view', 'quotation.create', // spec 030
        'order.create', // nav "order" item needs it
    ],
    'Accountant' => [
        'payment.*', 'expense.*', 'income.manage', 'account.*', 'owner.manage', 'salary.*', 'supplier.view',
        'purchase.view', 'report.*', 'retailer.view', 'invoice.view', 'dashboard.view', 'import.view',
        'cashbook.view', 'deposit.view', // nav items
        'settings.view', 'settings.vat', // VAT setup (spec 024)
    ],
    'Delivery' => ['delivery.view', 'delivery.update', 'trip.view', 'dashboard.view'],
];
