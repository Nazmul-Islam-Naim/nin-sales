<?php

// contract: 017-expense v2

return [
    'title' => [
        'index' => 'Expenses', 'create' => 'Add expense', 'show' => 'Expense details', 'categories' => 'Expense categories',
        'void' => 'Void expense :no', 'done' => 'Expense saved',
    ],
    'subtitle' => ['index' => 'Business costs paid from cash or bank', 'create' => 'Record a cost and the account that paid it', 'categories' => 'What the money is spent on'],
    'fields' => [
        'expense_no' => 'Expense no.', 'date' => 'Date', 'category' => 'Category', 'category_search' => 'Search categories', 'account' => 'Account',
        'amount' => 'Amount', 'receipt' => 'Receipt', 'status' => 'Status', 'note' => 'Note', 'user' => 'Entered by', 'created_at' => 'Entered at',
        'all_categories' => 'All categories', 'all_accounts' => 'All accounts', 'all_status' => 'All statuses', 'from' => 'From date', 'to' => 'To date',
        'with_receipt' => 'With receipt only', 'total' => 'Total of active expenses', 'choose' => 'Choose', 'balance' => 'Balance: :balance',
        'reason' => 'Reason', 'details' => 'Details', 'name_en' => 'Name (English)', 'name_bn' => 'Name (Bangla)', 'usage' => 'Expenses', 'actions' => 'Actions',
    ],
    'actions' => [
        'add' => 'Add expense', 'save' => 'Save expense', 'saving' => 'Saving', 'back' => 'Back to expenses', 'add_another' => 'Add another',
        'view' => 'View expense', 'remove_receipt' => 'Remove receipt', 'void' => 'Void', 'confirm_void' => 'Void expense',
        'categories' => 'Categories', 'add_category' => 'Add category', 'rename' => 'Rename', 'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate',
    ],
    'status' => ['active' => 'Active', 'void' => 'Void', 'inactive' => 'Inactive', 'system' => 'System'],
    'receipt' => ['yes' => 'Receipt', 'none' => 'None', 'open' => 'Open receipt', 'preview' => 'Receipt preview', 'hint' => 'JPG, PNG, WebP or PDF, up to 2 MB.'],
    'void_banner' => ['title' => 'This expense was voided.', 'by' => 'By :name on :at'],
    'warnings' => [
        'low_balance' => 'The amount is more than the account balance. The balance will go negative.',
        'low_balance_saved' => 'The account balance was lower than this amount.',
        'old_date' => 'This date is quite old. Please check it is right.',
        'void_text' => 'The account balance will rise again. The receipt is kept. This cannot be undone.',
        'shortcuts' => 'Save with F2 or Ctrl+S.',
    ],
    'empty' => ['index' => 'No expenses yet.', 'filtered' => 'No expenses match these filters.', 'categories' => 'No categories yet.'],
    'toast' => [
        'created' => 'Expense :no saved.', 'voided' => 'Expense voided.', 'category_saved' => 'Category saved.',
        'category_deactivated' => 'Category deactivated.', 'category_reactivated' => 'Category reactivated.',
    ],
    'errors' => [
        'category_required' => 'Choose a category.',
        'category_inactive' => 'Choose an active category.',
        'account_required' => 'Choose an account.',
        'account_inactive' => 'Choose an active account.',
        'amount_invalid' => 'Enter a valid amount: more than zero, up to 2 decimals.',
        'date_invalid' => 'Enter a valid date.',
        'date_future' => 'The date cannot be in the future.',
        'receipt_store_failed' => 'The receipt could not be saved. Please try again.',
        'note_too_long' => 'The note cannot be longer than 255 characters.',
        'receipt_invalid' => 'The receipt must be a JPG, PNG, WebP or PDF file up to 2 MB.',
        'name_required' => 'Enter the English name.',
        'name_taken' => 'A category named ":name" already exists.',
        'name_too_long' => 'The name cannot be longer than 80 characters.',
        'reason_required' => 'A reason is required.',
        'reason_too_long' => 'The reason cannot be longer than 255 characters.',
        'already_void' => 'This expense was already voided.',
        'system_category' => 'A system category cannot be deleted or deactivated.',
        'category_has_expenses' => 'This category has expenses. Deactivate it instead.',
        'delivery_linked' => 'This delivery already has an expense.',
        'recurring_paid_this_month' => 'This recurring expense is already paid for that month.',
        'forbidden' => 'You do not have permission to do this.',
    ],
];
