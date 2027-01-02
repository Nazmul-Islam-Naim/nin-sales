<?php

// contract: 009-cash-bank-accounts v2

return [
    'title' => 'Cash & bank accounts', 'subtitle' => 'Cash and bank balances and transfers between them',
    'add' => 'Add account', 'transfers' => 'Transfers', 'back' => 'Back to accounts',
    'filter_status' => 'Filter by status', 'all_status' => 'All statuses', 'filter_type' => 'Filter by type', 'all_types' => 'All types',
    'active' => 'Active', 'inactive' => 'Inactive', 'none' => '—',
    'name' => 'Account name', 'type' => 'Type', 'type_cash' => 'Cash', 'type_bank' => 'Bank', 'type_mobile' => 'Mobile banking', 'service_name' => 'Service (bKash, Nagad, Rocket)', 'wallet_no' => 'Mobile number',
    'reference' => 'Transaction number', 'reference_hint' => 'The TrxID for bKash or Nagad. Leave empty if there is none.', 'bank_name' => 'Bank name', 'account_no' => 'Account number',
    'bank_and_no' => 'Bank / account no.', 'balance' => 'Balance', 'status' => 'Status', 'default' => 'Default',
    'negative' => 'Negative', 'total_active' => 'Total of active accounts',
    'empty' => 'No accounts yet', 'no_match' => 'No account matches the filter',

    // form
    'create_title' => 'New bank or mobile account', 'edit_title' => 'Edit account', 'form_subtitle' => 'Account details and opening balance',
    'basic' => 'Account details', 'opening_card' => 'Opening balance',
    'type_locked' => 'The account type cannot be changed.',
    'opening_balance' => 'Opening balance', 'opening_balance_hint' => 'Money already in the account when you start using the system.', 'opening_date' => 'Opening date',
    'reason' => 'Reason for change', 'reason_hint' => 'This account has activity, so changing the opening balance or date needs a reason; it goes to the audit log.',
    'is_active' => 'Account is active', 'cash_always_active' => 'The Cash account cannot be deactivated.',
    'inactive_warn' => 'This account still holds :balance. Deactivating hides it from new entries only; history stays.',
    'save_hint' => 'Ctrl+S also saves.', 'created' => 'Account created.', 'saved' => 'Account saved.',
    'save_failed' => 'Could not save; fix the errors below.', 'forbidden' => 'You are not allowed to do this.',
    'errors' => [
        'reference_used' => 'This transaction number is already on payment :no.',
        'name_taken' => 'An account with this name already exists: :name.',
        'reason_required' => 'A reason is required to change the opening balance or date.',
        'void_reason_required' => 'A reason is required to void a transfer.',
        'cash_protected' => 'The Cash account cannot be deleted, deactivated or changed this way.',
        'has_activity' => 'This account has transactions and cannot be deleted. Deactivate instead.',
        'already_void' => 'This transfer is already void.',
        'inactive_account' => 'An inactive or deleted account cannot be used for a transfer.',
    ],
    'entry_payment' => 'Collection :no, :name', 'entry_supplier_payment' => 'Supplier payment :no, :name',
    'transfer_entry_in' => 'Transfer in from :account (:no)', 'transfer_entry_out' => 'Transfer out to :account (:no)',
    'warnings' => ['negative_balance' => 'The origin account is now negative. The transfer was saved.'],

    // show
    'detail_title' => 'Account history', 'edit' => 'Edit', 'from' => 'From', 'to' => 'To',
    'history_title' => 'History', 'date' => 'Date', 'description' => 'Description', 'in' => 'In', 'out' => 'Out', 'running' => 'Running balance',
    'closing_balance' => 'Closing balance', 'void' => 'Void',
    'history_empty' => 'No entries in this period.', 'history_hint' => 'Negative balances are possible and are shown as "Negative". Void entries are not counted.',
    'range_invalid' => 'The start date cannot be after the end date.',
    'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate', 'delete' => 'Delete',
    'deactivate_title' => 'Deactivate :name', 'deactivate_text' => 'An inactive account is hidden from pickers; history is kept.',
    'delete_title' => 'Delete :name?', 'delete_text' => 'Only possible with no transactions. Otherwise deactivate.',
    'deactivated' => 'Account deactivated.', 'reactivated' => 'Account reactivated.',

    // transfers
    'transfers_title' => 'Transfers', 'transfers_subtitle' => 'Move money between cash and bank accounts',
    'new_transfer' => 'New transfer', 'transfer_no' => 'Number', 'from_account' => 'From account', 'to_account' => 'To account', 'amount' => 'Amount',
    'transfer_date' => 'Date', 'note' => 'Note', 'user' => 'By', 'void_reason' => 'Void reason', 'choose' => 'Choose account',
    'filter_account' => 'Account', 'all_accounts' => 'All accounts', 'date_from' => 'From date', 'date_to' => 'To date',
    'st_active' => 'Active', 'st_void' => 'Void', 'transfers_empty' => 'No transfers yet', 'transfers_no_match' => 'No transfer matches the filter',
    'current' => 'Current', 'after' => 'After transfer', 'would_negative' => 'This makes :name negative. You can still save.',
    'save_transfer' => 'Save transfer', 'transfer_created' => 'Transfer saved.', 'transfer_failed' => 'Could not save; fix the errors below.',
    'void_action' => 'Void', 'void_title' => 'Void transfer :no', 'void_text' => 'The transfer will no longer count in balances. It cannot be edited or deleted, and cannot be undone.',
    'void_reason_label' => 'Reason for voiding', 'confirm_void' => 'Void transfer', 'voided' => 'Transfer voided.',
];
