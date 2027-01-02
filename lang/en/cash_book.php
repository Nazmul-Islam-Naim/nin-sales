<?php

// spec: 023-cash-book-and-cash-count

return [
    'title' => ['book' => 'Cash book', 'count' => 'Day-end cash count', 'history' => 'Past counts'],
    'subtitle' => ['book' => 'Every taka in and out of one account', 'count' => 'Count the drawer and compare it with the system'],
    'fields' => [
        'account' => 'Account', 'from' => 'From date', 'to' => 'To date', 'show_void' => 'Show voided', 'void' => 'Void', 'opening' => 'Opening balance', 'total_in' => 'Total in', 'total_out' => 'Total out',
        'closing' => 'Closing balance', 'date' => 'Date', 'description' => 'Description', 'in' => 'In', 'out' => 'Out', 'running' => 'Balance', 'system' => 'System balance', 'counted' => 'Counted cash',
        'difference' => 'Difference', 'note' => 'Note', 'user' => 'Counted by', 'all_accounts' => 'All accounts', 'signature' => 'Signature',
    ],
    'actions' => ['count' => 'Count cash', 'print' => 'Print', 'save_count' => 'Save count'],
    'difference' => ['match' => 'Matches', 'short' => 'Short', 'over' => 'Over'],
    'counted_line' => 'Counted on :date: :counted, difference :difference',
    'hints' => ['note' => 'Required when the count does not match.', 'permanent' => 'One count per account per day. It cannot be changed later and never changes the balance.'],
    'empty' => ['rows' => 'No money moved in this period.', 'counts' => 'No counts yet.'],
    'toast' => ['counted' => 'Count saved.'],
    'errors' => [
        'range_invalid' => 'The start date must be on or before the end date.', 'account_inactive' => 'Choose an active account.', 'date_invalid' => 'Enter a valid date.',
        'date_future' => 'The date cannot be in the future.', 'counted_invalid' => 'Enter the counted amount, up to 2 decimals.', 'note_too_long' => 'The note cannot be longer than 255 characters.',
        'note_required' => 'Explain the difference in the note.', 'already_counted' => 'This account was already counted for that day.',
    ],
];
