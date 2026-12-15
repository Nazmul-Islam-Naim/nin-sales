<?php

// contract: 011-stock v1

return [
    'title' => [
        'index' => 'Stock', 'movements' => 'Stock movements', 'counts' => 'Physical count', 'damages' => 'Damages',
        'new_damage' => 'New damage entry', 'lots' => 'Stock by lot', 'recent' => 'Recent movements', 'nav' => 'Stock sections',
        'adjust_one' => 'Adjust this difference', 'adjust_all' => 'Adjust all differences', 'new_row' => 'Count a product',
    ],
    'subtitle' => [
        'index' => 'What is on the shelf, what is low and what expires soon', 'movements' => 'Every change of stock, newest first',
        'counts' => 'Count the shelf and correct the system', 'damages' => 'Broken, expired and lost goods',
    ],
    'tabs' => ['index' => 'Stock', 'movements' => 'Movements', 'counts' => 'Count', 'damages' => 'Damages'],
    'fields' => [
        'search' => 'Search name, SKU or barcode', 'category' => 'Category', 'all_categories' => 'All categories', 'all_status' => 'All stock levels',
        'product' => 'Product', 'stock' => 'Stock', 'min_stock' => 'Minimum', 'status' => 'Status', 'nearest_expiry' => 'Nearest expiry', 'lots' => 'Lots',
        'stock_value' => 'Stock value at cost', 'product_search' => 'Find product: name, SKU or barcode', 'from' => 'From date', 'to' => 'To date',
        'type' => 'Type', 'all_types' => 'All types', 'source' => 'Source', 'all_sources' => 'All sources', 'time' => 'Time', 'quantity' => 'Quantity',
        'user' => 'By', 'note' => 'Note', 'date' => 'Date', 'system_qty' => 'System quantity', 'counted_qty' => 'Counted quantity', 'difference' => 'Difference',
        'reason' => 'Reason', 'lot' => 'Lot', 'auto_lot' => 'Automatic: earliest expiry first', 'expiry' => 'Expiry', 'no_expiry' => 'No expiry',
        'loss' => 'Loss value', 'unit_cost' => 'Lot cost', 'none' => '—', 'in_base_unit' => 'in :unit', 'count_date' => 'Count date', 'all_reasons' => 'All reasons', 'void' => 'Cancelled', 'choose_reason' => 'Choose a reason',
        'lot_option' => ':expiry, :qty left', 'adjusted' => 'Adjusted', 'rows' => 'Counted products',
    ],
    'actions' => [
        'adjust' => 'Adjust', 'adjust_all' => 'Adjust all differences', 'add_row' => 'Add to count', 'confirm' => 'Confirm', 'cancel' => 'Cancel',
        'new_damage' => 'New damage', 'save_damage' => 'Save damage', 'saving' => 'Saving', 'clear' => 'Change', 'view' => 'Open',
    ],
    'status' => [
        'ok' => 'In stock', 'low' => 'Low', 'out' => 'Out of stock', 'expiring' => 'Expiring soon', 'expired' => 'Expired', 'adjusted' => 'Adjusted',
        'more' => 'more', 'less' => 'less', 'same' => 'matches',
    ],
    'types' => [
        'opening' => 'Opening stock', 'purchase' => 'Purchase', 'purchase_void' => 'Purchase void', 'sale' => 'Sale', 'sale_void' => 'Sale void',
        'return_in' => 'Customer return', 'supplier_return' => 'Supplier return', 'damage' => 'Damage', 'adjustment' => 'Count adjustment',
    ],
    'reasons' => ['broken' => 'Broken', 'expired' => 'Expired', 'lost' => 'Lost', 'other' => 'Other'],
    'sources' => [
        'purchase' => 'Purchase', 'stock_count' => 'Stock count', 'damage' => 'Damage', 'invoice' => 'Invoice', 'credit_note' => 'Credit note',
        'supplier_return' => 'Supplier return', 'other' => 'Other',
    ],
    'warnings' => [
        'count_hint' => 'Counts are saved as records. Stock changes only when you adjust a row.',
        'adjust_text' => 'One stock adjustment will be written for the difference. This cannot be repeated or undone.',
        'adjust_all_text' => 'These adjustments will be written. Each row can be adjusted only once.',
        'effect_up' => 'stock increases by :qty', 'effect_down' => 'stock decreases by :qty',
        'damage_hint' => 'Quantity is in the base unit. Stock is reduced from the chosen lot, or earliest expiry first.',
        'expired_lot' => 'This lot has expired.', 'loss_preview' => 'Loss value: :value',
    ],
    'errors' => [
        'insufficient' => 'Not enough stock for :product. Short by :short.',
        'already_adjusted' => 'This count row was already adjusted.',
        'no_permission' => 'You are not allowed to do this.',
        'forbidden' => 'You are not allowed to do this.',
        'lot_required' => 'Choose a lot.',
        'lot_invalid' => 'Choose a lot of this product.',
        'quantity_positive' => 'Quantity must be greater than zero.',
        'quantity_invalid' => 'Enter a valid quantity with up to three decimals.',
        'counted_invalid' => 'Enter the counted quantity, zero or more, up to three decimals.',
        'product_required' => 'Choose a product.',
        'reason_required' => 'Choose a reason.',
        'date_invalid' => 'Enter a valid date.',
        'save_failed' => 'Could not save; fix the errors below.',
        'no_differences' => 'There are no differences to adjust.',
    ],
    'empty' => [
        'stock' => 'No products yet', 'stock_text' => 'Add products first; stock appears after a purchase.', 'stock_filtered' => 'No product matches the filter',
        'movements' => 'No stock movements yet', 'movements_filtered' => 'No movement matches the filter',
        'counts' => 'Nothing counted on this date', 'counts_text' => 'Find a product above and enter what you counted.',
        'damages' => 'No damage entries yet', 'damages_filtered' => 'No damage matches the filter',
        'lots' => 'No stock in any lot', 'recent' => 'No movements yet', 'products' => 'No product found', 'lot_none' => 'No lot with stock for this product',
    ],
    'toast' => ['adjusted' => 'Stock adjusted.', 'adjusted_all' => ':count rows adjusted.', 'damage_saved' => 'Damage saved.', 'row_added' => 'Count saved.'],
];
