<?php

// spec: 021-other-income-and-owner-money

return [
    'income' => ['title' => 'Other income', 'subtitle' => 'Income that is not a sale, such as old cartons sold', 'add' => 'Add income'],
    'owner' => ['title' => 'Owner money', 'subtitle' => 'Capital and withdrawals only move account balances. They never count in profit.', 'add' => 'Add entry'],
    'fields' => [
        'no' => 'Number', 'date' => 'Date', 'title' => 'Title', 'title_hint' => 'Old cartons sold', 'type' => 'Type', 'account' => 'Account', 'amount' => 'Amount',
        'status' => 'Status', 'note' => 'Note', 'reason' => 'Reason', 'actions' => 'Actions', 'from' => 'From date', 'to' => 'To date',
        'all_accounts' => 'All accounts', 'all_status' => 'All statuses', 'choose' => 'Choose', 'balance' => 'Balance: :balance',
    ],
    'type' => ['capital' => 'Capital added', 'withdrawal' => 'Withdrawal'],
    'status' => ['active' => 'Active', 'void' => 'Void'],
    'totals' => ['income' => 'Total of active income', 'capital' => 'Capital added', 'withdrawal' => 'Withdrawn'],
    'actions' => ['void' => 'Void'],
    'void_info' => 'Voided: :reason (:name, :at)',
    'empty' => ['income' => 'No other income yet.', 'owner' => 'No owner money yet.', 'filtered' => 'Nothing matches these filters.'],
    'toast' => ['created' => ':no saved.', 'created_low' => ':no saved. The account balance is now negative.', 'voided' => ':no voided.'],
    'warnings' => [
        'low_balance' => 'The amount is more than the account balance. The balance will go negative.',
        'old_date' => 'This date is quite old. Please check it is right.',
        'void' => 'The account balance goes back to what it was. This cannot be undone.',
    ],
    'errors' => [
        'title_required' => 'Enter a title.', 'title_too_long' => 'The title cannot be longer than 120 characters.',
        'type_required' => 'Choose capital or withdrawal.', 'account_inactive' => 'Choose an active account.',
        'amount_invalid' => 'Enter a valid amount: more than zero, up to 2 decimals.', 'date_invalid' => 'Enter a valid date.',
        'date_future' => 'The date cannot be in the future.', 'note_too_long' => 'The note cannot be longer than 255 characters.',
        'reason_required' => 'A reason is required.', 'reason_too_long' => 'The reason cannot be longer than 255 characters.',
        'already_void' => 'This entry was already voided.',
    ],
];
