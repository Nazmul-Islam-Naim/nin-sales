<?php

// spec: 022-staff-and-salary

return [
    'title' => ['index' => 'Staff', 'create' => 'Add staff', 'edit' => 'Edit staff', 'entry' => 'Salary entry', 'summary' => 'This month so far'],
    'subtitle' => ['index' => 'Everyone on the payroll and their monthly salary', 'form' => 'A new salary never changes past entries', 'entry' => 'Salary, advance, bonus or deduction'],
    'fields' => [
        'name' => 'Name', 'designation' => 'Job title', 'phone' => 'Phone', 'monthly_salary' => 'Monthly salary', 'joined_on' => 'Joining date', 'linked_user' => 'Linked login',
        'status' => 'Status', 'actions' => 'Actions', 'search' => 'Search name, phone or job title', 'all_status' => 'All statuses', 'staff' => 'Staff', 'type' => 'Type', 'month' => 'For month',
        'amount' => 'Amount', 'account' => 'Account', 'date' => 'Date', 'note' => 'Note', 'no' => 'Number', 'reason' => 'Reason', 'choose' => 'Choose', 'balance' => 'Balance: :balance',
    ],
    'linked' => ['yes' => 'Yes', 'no' => 'No'],
    'type' => ['salary' => 'Salary', 'advance' => 'Advance', 'bonus' => 'Bonus', 'deduction' => 'Deduction'],
    'type_hint' => [
        'salary' => 'The cash actually paid, after any advance is taken back.', 'advance' => 'Paid early from this month\'s salary.',
        'bonus' => 'Extra on top of the salary.', 'deduction' => 'A note of the advance taken back. No money moves.',
    ],
    'status' => ['active' => 'Active', 'inactive' => 'Inactive', 'valid' => 'Valid', 'reversed' => 'Reversed'],
    'summary' => ['monthly' => 'Monthly salary', 'salary' => 'Salary paid', 'advance' => 'Advance', 'bonus' => 'Bonus', 'deduction' => 'Deduction', 'remaining' => 'Left to settle (hint)'],
    'actions' => ['add' => 'Add staff', 'edit' => 'Edit', 'delete' => 'Delete', 'pay' => 'Salary entry', 'back' => 'Back to staff', 'history' => 'View history', 'reverse' => 'Reverse'],
    'hints' => ['user' => 'Only if this person signs in to the app.', 'delete' => 'Delete this staff record?'],
    'reverse_info' => 'Reversed: :reason (:name, :at)',
    'cash_entry' => 'Salary',
    'empty' => ['index' => 'No staff yet.', 'filtered' => 'No staff match.', 'history' => 'No salary entries yet.'],
    'toast' => ['paid' => ':no saved.', 'reversed' => 'Entry reversed.'],
    'warnings' => [
        'low_balance' => 'The amount is more than the account balance. The balance will go negative.',
        'second_salary' => 'A salary entry already exists for this month. Save only if this is an instalment.',
        'reverse_money' => 'The money goes back to the account. This cannot be undone.', 'reverse_note' => 'A deduction moved no money, so no balance changes. This cannot be undone.',
    ],
    'errors' => [
        'name_required' => 'Enter a name.', 'too_long' => 'Use :max characters or fewer.', 'amount_invalid' => 'Enter a valid amount: more than zero, up to 2 decimals.',
        'date_invalid' => 'Enter a valid date.', 'date_future' => 'The date cannot be in the future.', 'month_invalid' => 'Choose a month.', 'type_invalid' => 'Choose a type.',
        'user_invalid' => 'Choose a login from the list.', 'user_taken' => 'This login is linked to another staff record.', 'staff_inactive' => 'Choose an active staff member.',
        'account_inactive' => 'Choose an active account.', 'deduction_account' => 'A deduction has no account.', 'has_entries' => 'This person has salary entries. Deactivate them instead.',
        'reason_required' => 'A reason is required.', 'already_reversed' => 'This entry was already reversed.',
    ],
];
