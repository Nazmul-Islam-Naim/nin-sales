<?php

// contract: 013-payment-collection v1

return [
    'title' => [
        'index' => 'Payments', 'create' => 'Collect payment', 'reverse' => 'Reverse payment :no', 'advance' => 'More than the due',
        'done' => 'Payment saved',
    ],
    'subtitle' => ['index' => 'Money collected from retailers', 'create' => 'Take money from a retailer and put it into an account'],
    'fields' => [
        'retailer' => 'Retailer', 'retailer_search' => 'Find a retailer by name, code or phone', 'amount' => 'Amount', 'account' => 'Account',
        'date' => 'Date', 'note' => 'Note', 'payment_no' => 'Payment no.', 'source' => 'Source', 'status' => 'Status', 'user' => 'Entered by',
        'search' => 'Search payment number', 'all_retailers' => 'All retailers', 'all_accounts' => 'All accounts', 'all_status' => 'All statuses',
        'from' => 'From date', 'to' => 'To date', 'reason' => 'Reason', 'current_due' => 'Current due', 'advance' => 'Advance', 'credit_limit' => 'Credit limit',
        'available' => 'Available credit', 'due_after' => 'Due after this payment', 'balance' => 'Balance', 'account_after' => 'Account balance after payment',
        'collection' => 'Direct collection',
    ],
    'actions' => [
        'add' => 'Collect payment', 'save' => 'Save payment', 'saving' => 'Saving', 'cancel' => 'Cancel', 'clear' => 'Change', 'all_due' => 'All due',
        'back' => 'Back to payments', 'new_collection' => 'New collection', 'print_receipt' => 'Print receipt', 'reverse' => 'Reverse',
        'confirm_reverse' => 'Reverse payment', 'go_back' => 'Go back', 'confirm_save' => 'Save as advance',
    ],
    'status' => ['active' => 'Active', 'reversed' => 'Reversed'],
    'warnings' => [
        'advance' => 'The amount is more than the due; the extra becomes an advance.',
        'old_date' => 'This date is quite old. Please check it is right.',
        'advance_text' => 'The amount is more than the current due. Saving will make the retailer balance negative, meaning an advance is held.',
        'reverse_text' => 'The retailer due will rise again and the account balance will fall. This cannot be undone.',
        'shortcuts' => 'Save with F2 or Ctrl+S.',
    ],
    'empty' => ['index' => 'No payments yet.', 'filtered' => 'No payments match these filters.', 'pick_retailer' => 'Pick a retailer to see the due.'],
    'toast' => ['reversed' => 'Payment reversed.'],
    'errors' => [
        'amount_invalid' => 'Enter a valid amount: more than zero, up to 2 decimals.',
        'future_date' => 'The date cannot be in the future.',
        'date_invalid' => 'Enter a valid date.',
        'account_inactive' => 'Choose an active account.',
        'retailer_missing' => 'Choose a retailer.',
        'already_reversed' => 'This payment was already reversed.',
        'reason_required' => 'A reason is required.',
        'reason_too_long' => 'The reason cannot be longer than 255 characters.',
        'forbidden' => 'You do not have permission to do this.',
    ],
];
