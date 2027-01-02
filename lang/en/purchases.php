<?php

// contract: 010-purchase-and-supplier-payment v1

return [
    'title' => [
        'index' => 'Purchases', 'create' => 'New purchase', 'show' => 'Purchase',
        'payments' => 'Supplier payments', 'payment_create' => 'Pay supplier', 'items' => 'Items', 'history' => 'Payment history',
        'totals' => 'Totals', 'header' => 'Purchase details', 'void' => 'Void purchase :no', 'reverse' => 'Reverse payment :no',
    ],
    'subtitle' => [
        'index' => 'Goods bought from suppliers', 'create' => 'Enter what you bought. Stock and cost update when you save.',
        'payments' => 'Money paid to suppliers', 'payment_create' => 'Record a payment to a supplier',
    ],
    'fields' => [
        'number' => 'Purchase no.', 'supplier' => 'Supplier', 'date' => 'Date', 'supplier_invoice_no' => 'Supplier invoice no.', 'note' => 'Note',
        'total' => 'Total', 'subtotal' => 'Subtotal', 'paid' => 'Paid', 'due' => 'Due', 'status' => 'Status', 'search' => 'Search number or invoice no.',
        'from' => 'From date', 'to' => 'To date', 'all_suppliers' => 'All suppliers', 'all_status' => 'All statuses',
        'product' => 'Product', 'unit' => 'Unit', 'quantity' => 'Quantity', 'unit_cost' => 'Unit cost', 'expiry' => 'Expiry date', 'line_total' => 'Line total',
        'paid_now' => 'Paid now', 'account' => 'Pay from account', 'due_after' => 'Due after this purchase', 'balance' => 'Balance',
        'product_search' => 'Add product: name, SKU or barcode', 'supplier_search' => 'Search supplier by name, code or phone',
        'amount' => 'Amount', 'payment_no' => 'Payment no.', 'purchase' => 'Against purchase', 'no_purchase' => 'No specific purchase',
        'current_due' => 'Current due', 'reason' => 'Reason', 'user' => 'By', 'voided_at' => 'Voided at', 'reversed_at' => 'Reversed at', 'none' => '—',
        'choose' => 'Choose', 'row' => 'Row', 'linked' => 'Linked purchase', 'created_by' => 'Entered by',
    ],
    'actions' => [
        'add' => 'New purchase', 'save' => 'Save purchase', 'saving' => 'Saving', 'cancel' => 'Cancel', 'void' => 'Void', 'confirm_void' => 'Void purchase',
        'reverse' => 'Reverse', 'confirm_reverse' => 'Reverse payment', 'pay_supplier' => 'Pay supplier', 'back' => 'Back to purchases',
        'back_payments' => 'Back to payments', 'remove_row' => 'Remove row', 'new_payment' => 'New payment', 'save_payment' => 'Save payment', 'return' => 'Return goods', 'clear' => 'Change',
    ],
    'status' => ['active' => 'Active', 'void' => 'Void', 'reversed' => 'Reversed'],
    'warnings' => [
        'overpayment' => 'This is more than the supplier is owed. The extra becomes an advance.',
        'shortcuts' => 'Enter in the last field adds a row. F2 or Ctrl+S saves.', 'payment_hint' => 'Ctrl+S also saves.',
        'void_text' => 'Stock and average cost go back and the linked payment is reversed. This cannot be undone.',
        'reverse_text' => 'The amount returns to the supplier due and to the account. This cannot be undone.',
        'voided_banner' => 'This purchase was voided.', 'reversed_banner' => 'Reversed',
    ],
    'errors' => [
        'supplier_inactive' => 'Choose an active supplier.',
        'account_inactive' => 'Choose an active account.',
        'product_inactive' => 'Choose an active product and unit.',
        'no_items' => 'Add at least one item.',
        'date_invalid' => 'Enter a valid date.',
        'quantity_positive' => 'Quantity must be greater than zero.',
        'vat_invalid' => 'Enter a valid VAT amount.',
        'cost_invalid' => 'Unit cost cannot be negative.',
        'paid_invalid' => 'Enter a valid paid amount.',
        'paid_exceeds_total' => 'Paid amount cannot exceed the total.',
        'purchase_mismatch' => 'This purchase belongs to another supplier.',
        'forbidden' => 'You are not allowed to do this.', 'save_failed' => 'Could not save; fix the errors below.',
        'already_void' => 'This purchase is already void.', 'already_reversed' => 'This payment is already reversed.',
        'stock_short' => 'Stock is not enough to void this purchase: :products. Fix the stock of these products first.',
        'has_return' => 'An active supplier return exists for this purchase. Cancel it first.',
        'reason_required' => 'A reason is required.', 'supplier_required' => 'Choose an active supplier.', 'items_required' => 'Add at least one item.',
        'quantity' => 'Quantity must be more than zero.', 'unit_cost' => 'Unit cost cannot be negative.', 'product_unit' => 'Choose an active product and unit.',
        'expiry_required' => 'Expiry date is required for this product.', 'paid_amount' => 'Paid amount must be between zero and the total.',
        'account' => 'Choose an active account.', 'amount' => 'Amount must be more than zero.', 'amount_format' => 'Enter a valid amount.',
        'date' => 'Enter a valid date.', 'purchase_supplier' => 'This purchase belongs to another supplier.',
    ],
    'empty' => [
        'purchases' => 'No purchases yet', 'purchases_text' => 'Record the first purchase from a supplier.', 'purchases_filtered' => 'No purchase matches the filter',
        'payments' => 'No supplier payments yet', 'payments_filtered' => 'No payment matches the filter', 'history' => 'No payments against this purchase',
        'products' => 'No product found', 'items' => 'No items yet. Search a product above.',
    ],
    'toast' => ['created' => 'Purchase saved.', 'voided' => 'Purchase voided.', 'payment_created' => 'Payment saved.', 'reversed' => 'Payment reversed.'],
];
