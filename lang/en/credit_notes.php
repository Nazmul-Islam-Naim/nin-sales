<?php

// contract: 014-retailer-return-credit-note v1

return [
    'title' => [
        'index' => 'Credit notes', 'create' => 'New credit note', 'show' => 'Credit note', 'done' => 'Credit note saved',
        'void' => 'Void credit note :no', 'header' => 'Details', 'items' => 'Returned items', 'totals' => 'Totals', 'invoice' => 'Invoice',
    ],
    'subtitle' => ['index' => 'Credit for goods returned by retailers', 'create' => 'Enter the returned goods by invoice number'],
    'fields' => [
        'credit_note_no' => 'Credit note no.', 'invoice_no' => 'Invoice no.', 'invoice_lookup' => 'Enter invoice number (INV-000001)', 'retailer' => 'Retailer',
        'date' => 'Date', 'total' => 'Total credit', 'status' => 'Status', 'reason' => 'Reason', 'note' => 'Note', 'search' => 'Search credit note number',
        'all_retailers' => 'All retailers', 'all_status' => 'All statuses', 'from' => 'From date', 'to' => 'To date', 'product' => 'Product', 'unit' => 'Unit',
        'sold' => 'Sold', 'returned' => 'Returned before', 'remaining' => 'Returnable', 'return_qty' => 'Return quantity', 'mode' => 'Return type',
        'restock' => 'Back to stock', 'damage' => 'Damaged', 'unit_price' => 'Unit price', 'quantity' => 'Quantity', 'credit' => 'Credit', 'line_total' => 'Line total',
        'due_before' => 'Due before credit', 'due_after' => 'Due after this credit note', 'due_now' => 'Due now', 'subtotal' => 'Subtotal', 'voided_by' => 'Voided by', 'user' => 'Created by',
        'none' => '—', 'cost' => 'Cost', 'loss' => 'Loss (cost)', 'advance' => 'Advance',
    ],
    'actions' => [
        'add' => 'New credit note', 'find' => 'Find', 'change_invoice' => 'Change invoice', 'save' => 'Save credit note', 'saving' => 'Saving',
        'cancel' => 'Cancel', 'back' => 'Back to credit notes', 'new_return' => 'New return', 'view' => 'View credit note', 'void' => 'Void',
        'confirm_void' => 'Void credit note', 'close' => 'Close', 'open' => 'View',
    ],
    'status' => ['active' => 'Active', 'void' => 'Void'],
    'warnings' => [
        'advance' => 'The credit is more than the due; the extra becomes the retailer advance. No cash is refunded.',
        'void_text' => 'The retailer due will rise again, restocked goods will be taken back out of stock and damage records will be cancelled. This cannot be undone.',
        'voided_banner' => 'This credit note has been voided.',
        'shortcuts' => 'Press F2 or Ctrl+S to save.',
        'damage_hint' => 'Damaged goods do not go back to stock; they are recorded as damage.',
        'cn_exists' => 'This invoice has active credit notes; the returnable quantity already excludes them.',
    ],
    'empty' => ['index' => 'No credit notes yet.', 'filtered' => 'No credit notes match this filter.', 'pick_invoice' => 'Enter an invoice number to see its items.', 'no_returnable' => 'Everything on this invoice has already been returned.'],
    'toast' => ['voided' => 'Credit note voided.'],
    'errors' => [
        'invoice_missing' => 'Choose an invoice.',
        'invoice_not_found' => 'No invoice found with this number.',
        'invoice_void' => 'A void invoice cannot receive a credit note.',
        'no_items' => 'Enter a return quantity above zero for at least one item.',
        'quantity_invalid' => 'Enter a valid quantity: above zero, at most 3 decimals.',
        'exceeds_returnable' => ':item: the returnable quantity is at most :remaining.',
        'date_invalid' => 'Enter a valid date.',
        'future_date' => 'A future date is not allowed.',
        'item_invalid' => 'This item is not part of the invoice.',
        'mode_invalid' => 'The return type must be back to stock or damaged.',
        'reason_required' => 'A reason is required.',
        'reason_too_long' => 'The reason cannot be longer than 255 characters.',
        'already_void' => 'This credit note is already void.',
        'stock_taken' => 'The returned goods have already been sold or moved, so they cannot be taken out of stock. Void refused.',
        'forbidden' => 'You are not allowed to do this.',
    ],
];
