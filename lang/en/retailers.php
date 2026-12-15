<?php

// contract: 007-retailer-master v1

return [
    'title' => 'Retailers', 'subtitle' => 'Shops, dues and credit limits',
    'add' => 'Add retailer', 'manage_areas' => 'Manage areas',
    'search' => 'Search shop, owner, phone or code', 'filter_area' => 'Filter by area', 'filter_status' => 'Filter by status',
    'all_areas' => 'All areas', 'all_status' => 'All statuses', 'has_due' => 'With due only', 'over_limit_only' => 'Over limit only',
    'active' => 'Active', 'inactive' => 'Inactive', 'none' => '—',
    'code' => 'Code', 'shop_name' => 'Shop name', 'owner_name' => 'Owner', 'phone' => 'Phone', 'address' => 'Address', 'area' => 'Area',
    'due' => 'Due', 'advance' => 'Advance', 'credit_limit' => 'Credit limit', 'credit_state' => 'Credit status', 'status' => 'Status',
    'over_limit' => 'Over limit',
    'empty' => 'No retailers yet', 'empty_text' => 'Add the first shop; it will then be used in orders and collections.', 'no_match' => 'No retailer matches the search',

    // form
    'create_title' => 'New retailer', 'edit_title' => 'Edit retailer', 'form_subtitle' => 'Shop details, credit limit and opening due',
    'basic' => 'Shop details', 'credit_card' => 'Credit and opening due', 'back' => 'Back to retailers',
    'phone_hint' => 'e.g. 01712345678; spaces, dashes or +88 are fine.',
    'no_area' => 'No area', 'area_add_inline' => 'New area',
    'limit_hint' => '0 means no credit allowed (warning only).', 'limit_readonly' => 'You do not have permission to change the credit limit.',
    'limit_forbidden' => 'You do not have permission to change the credit limit.',
    'opening_due' => 'Opening due', 'opening_due_hint' => 'A negative number means advance.', 'opening_date' => 'Opening due date',
    'reason' => 'Reason for change', 'reason_hint' => 'A reason is required to change the opening due; it goes to the audit log.',
    'is_active' => 'Retailer is active',
    'duplicate_hint' => 'A shop with the same name exists in this area: :name (:code). You can still save.',
    'save_hint' => 'Ctrl+S also saves.', 'created' => 'Retailer created.', 'saved' => 'Retailer saved.',
    'save_failed' => 'Could not save; fix the errors below.',
    'errors' => [
        'area_in_use' => 'This area has retailers, so it cannot be deleted.',
        'has_activity' => 'This retailer has transactions, so it cannot be deleted. Deactivate it instead.',
        'reason_required' => 'A reason is required to change the opening due.',
        'phone_taken' => 'This phone number already belongs to :name.',
    ],

    // show
    'detail_title' => 'Retailer details', 'edit' => 'Edit',
    'due_card' => 'Current due', 'advance_card' => 'Current advance', 'available_credit' => 'Available credit',
    'over_limit_warning' => 'Credit limit exceeded; check before giving more credit.',
    'new_order' => 'New order', 'collect_payment' => 'Collect payment',
    'ledger_title' => 'Ledger', 'ledger' => ['opening_due' => 'Opening due'], 'from' => 'From', 'to' => 'To', 'show_void' => 'Show void rows', 'void' => 'Void',
    'date' => 'Date', 'description' => 'Description', 'debit' => 'Debit', 'credit' => 'Credit', 'running' => 'Running balance',
    'opening_balance' => 'Opening balance', 'closing_balance' => 'Closing balance',
    'ledger_empty' => 'No entries in this period.', 'ledger_hint' => 'A negative balance means advance. Void rows never affect balances.',
    'range_invalid' => 'The start date cannot be after the end date.',
    'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate', 'delete' => 'Delete',
    'deactivate_title' => 'Deactivate :name', 'deactivate_text' => 'An inactive retailer will not appear in order pickers; history is kept.',
    'delete_title' => 'Delete :name?', 'delete_text' => 'Only a retailer with no transactions can be deleted. Otherwise deactivate it.',
    'deactivated' => 'Retailer deactivated.', 'reactivated' => 'Retailer reactivated.',

    // areas (C4)
    'areas' => 'Areas', 'area_name' => 'Area name', 'area_add' => 'Add', 'area_rename' => 'Rename',
    'areas_empty' => 'No areas yet.', 'area_delete_confirm' => 'Delete area :name?',
    'area_created' => 'Area added.', 'area_saved' => 'Area renamed.', 'area_deleted' => 'Area deleted.',
];
