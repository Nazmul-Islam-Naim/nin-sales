<?php

// spec: 018-supplier-return-debit-note

return [
    'title' => [
        'index' => 'Supplier returns', 'create' => 'New supplier return', 'show' => 'Debit note', 'done' => 'Debit note saved',
        'void' => 'Void debit note :no', 'header' => 'Details', 'items' => 'Returned items', 'totals' => 'Totals',
    ],
    'subtitle' => ['index' => 'Goods sent back to suppliers', 'create' => 'Choose the purchase the goods came from'],
    'fields' => [
        'return_no' => 'Debit note no.', 'purchase' => 'Purchase', 'purchase_no' => 'Purchase no.', 'purchase_lookup' => 'PUR-000001', 'supplier' => 'Supplier',
        'date' => 'Date', 'purchase_date' => 'Purchase date', 'total' => 'Total', 'status' => 'Status', 'reason' => 'Reason', 'search' => 'Search debit note number',
        'all_suppliers' => 'All suppliers', 'all_status' => 'All statuses', 'from' => 'From date', 'to' => 'To date', 'product' => 'Product', 'unit' => 'Unit',
        'purchased' => 'Purchased', 'returned' => 'Returned before', 'remaining' => 'Returnable', 'in_stock' => 'In stock from this lot', 'return_qty' => 'Return quantity',
        'quantity' => 'Quantity', 'unit_cost' => 'Unit cost', 'line_total' => 'Line total', 'choose' => 'Choose',
        'due_before' => 'Supplier due before', 'due_after' => 'Supplier due after this return', 'due_now' => 'Supplier due now', 'due_without' => 'Due without this note',
        'advance' => 'Advance with supplier', 'voided_by' => 'Voided by', 'user' => 'Created by', 'none' => '—',
    ],
    'actions' => [
        'add' => 'New return', 'find' => 'Find', 'change_purchase' => 'Change purchase', 'save' => 'Save return', 'saving' => 'Saving',
        'cancel' => 'Cancel', 'back' => 'Back to supplier returns', 'new_return' => 'New return', 'view' => 'View debit note', 'void' => 'Void', 'confirm_void' => 'Void debit note',
    ],
    'status' => ['active' => 'Active', 'void' => 'Void'],
    'warnings' => [
        'advance' => 'The return is more than we owe; the extra stays as an advance with the supplier. No cash moves.',
        'void_text' => 'The goods go back into stock, the supplier due rises again and the average cost is worked out again. This cannot be undone.',
        'voided_banner' => 'This debit note has been voided.',
        'shortcuts' => 'Press F2 or Ctrl+S to save.',
    ],
    'empty' => [
        'index' => 'No supplier returns yet.', 'filtered' => 'No supplier return matches this filter.', 'pick_purchase' => 'Choose a supplier and purchase, or enter the purchase number.',
        'no_purchases' => 'This supplier has no active purchase.', 'no_returnable' => 'Everything on this purchase has already been returned.',
    ],
    'toast' => ['voided' => 'Debit note voided.'],
    'errors' => [
        'purchase_missing' => 'Choose a purchase.',
        'purchase_not_found' => 'No purchase found with this number.',
        'purchase_void' => 'Goods of a void purchase cannot be returned.',
        'no_items' => 'Enter a return quantity above zero for at least one item.',
        'quantity_invalid' => 'Enter a valid quantity: above zero, at most 3 decimals.',
        'exceeds_returnable' => ':item: the returnable quantity is at most :remaining.',
        'lot_short' => ':item: only :available left in stock from this purchase (lot :lot). The rest is already sold or moved.',
        'item_invalid' => 'This item is not part of the purchase.',
        'date_invalid' => 'Enter a valid date.',
        'future_date' => 'A future date is not allowed.',
        'before_purchase' => 'The return date cannot be before the purchase date.',
        'reason_required' => 'A reason is required.',
        'reason_too_long' => 'The reason cannot be longer than 255 characters.',
        'already_void' => 'This debit note is already void.',
        'forbidden' => 'You are not allowed to do this.',
    ],
];
