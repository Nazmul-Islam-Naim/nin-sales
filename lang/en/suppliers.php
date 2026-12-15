<?php

// contract: 008-supplier-master v1

return [
    'title' => 'Suppliers', 'subtitle' => 'Supplier list and what we owe them (payable)',
    'add' => 'Add supplier',
    'search' => 'Search name, phone or code', 'filter_status' => 'Filter by status',
    'all_status' => 'All statuses', 'has_due' => 'Only with payable',
    'active' => 'Active', 'inactive' => 'Inactive', 'none' => '—',
    'code' => 'Code', 'name' => 'Supplier name', 'contact_person' => 'Contact person', 'phone' => 'Phone', 'address' => 'Address',
    'due' => 'Payable', 'payable' => 'Payable (we owe)', 'advance' => 'Advance', 'status' => 'Status',
    'empty' => 'No suppliers yet', 'empty_text' => 'Add the first supplier; it will be used for purchases and payments later.', 'no_match' => 'No supplier matches the search',

    // form
    'create_title' => 'New supplier', 'edit_title' => 'Edit supplier', 'form_subtitle' => 'Supplier details and opening payable',
    'basic' => 'Supplier details', 'opening_card' => 'Opening payable', 'back' => 'Back to suppliers',
    'phone_hint' => 'Optional; e.g. 01712345678. Spaces, dashes or +88 are fine.',
    'opening_due' => 'Opening payable', 'opening_due_hint' => 'Positive means we owe the supplier; a negative number means advance.', 'opening_date' => 'Opening payable date',
    'reason' => 'Reason for change', 'reason_hint' => 'Changing the opening payable needs a reason; it goes to the audit log.',
    'is_active' => 'Supplier is active',
    'similar_hint' => 'A similarly named supplier exists: :name (:code). You can still save.',
    'save_hint' => 'Ctrl+S also saves.', 'created' => 'Supplier created.', 'saved' => 'Supplier saved.',
    'save_failed' => 'Could not save; fix the errors below.', 'forbidden' => 'You are not allowed to do this.',
    'errors' => [
        'name_taken' => 'A supplier with this name already exists: :name.',
        'reason_required' => 'A reason is required to change the opening payable.',
        'has_activity' => 'This supplier has transactions and cannot be deleted. Deactivate instead.',
    ],

    // show
    'detail_title' => 'Supplier details', 'edit' => 'Edit', 'pay_supplier' => 'Pay supplier',
    'due_card' => 'Current payable (we owe)', 'advance_card' => 'Current advance', 'total_purchased' => 'Total purchased', 'total_paid' => 'Total paid',
    'ledger_title' => 'Ledger', 'ledger' => ['opening_due' => 'Opening payable'], 'from' => 'From', 'to' => 'To', 'show_void' => 'Show void rows', 'void' => 'Void',
    'date' => 'Date', 'description' => 'Description', 'debit' => 'Payable up', 'credit' => 'Payable down', 'running' => 'Running payable',
    'opening_balance' => 'Opening balance', 'closing_balance' => 'Closing balance',
    'ledger_empty' => 'No entries in this period.', 'ledger_hint' => 'A negative balance means advance (our credit with the supplier). Void rows are not counted.',
    'range_invalid' => 'The start date cannot be after the end date.',
    'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate', 'delete' => 'Delete',
    'deactivate_title' => 'Deactivate :name', 'deactivate_text' => 'An inactive supplier is hidden from pickers; history is kept.',
    'delete_title' => 'Delete :name?', 'delete_text' => 'Only possible with no transactions. Otherwise deactivate.',
    'deactivated' => 'Supplier deactivated.', 'reactivated' => 'Supplier reactivated.',
];
