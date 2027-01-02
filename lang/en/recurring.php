<?php

// spec: 020-recurring-expense

return [
    'title' => ['index' => 'Recurring expenses', 'due' => 'Due now', 'edit' => 'Edit recurring expense', 'pay' => 'Pay: :title'],
    'subtitle' => ['index' => 'Monthly costs such as rent and electricity. Nothing is paid until you press Pay.'],
    'fields' => ['title' => 'Name', 'title_hint' => 'Shop rent', 'day' => 'Day', 'day_long' => 'Day of the month (1 to 28)', 'this_month' => 'This month'],
    'actions' => ['open' => 'Recurring', 'add' => 'Add recurring expense', 'edit' => 'Edit', 'pay' => 'Pay', 'confirm_pay' => 'Record payment'],
    'status' => ['paid' => 'Paid :date', 'due_today' => 'Due today', 'overdue' => ':days days late', 'upcoming' => 'Upcoming'],
    'empty' => ['due' => 'Nothing to pay right now.', 'index' => 'No recurring expenses yet.', 'filtered' => 'None with this status.'],
    'toast' => ['saved' => 'Recurring expense saved.', 'deactivated' => 'Recurring expense deactivated.', 'reactivated' => 'Recurring expense reactivated.'],
    'errors' => [
        'title_required' => 'Enter a name.', 'title_too_long' => 'The name cannot be longer than 100 characters.',
        'day_invalid' => 'Enter a day from 1 to 28.', 'inactive' => 'This recurring expense is inactive.',
    ],
];
