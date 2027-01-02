<?php

// spec: 024-vat-and-tax-mode
return [
    'title' => 'VAT settings', 'subtitle' => 'Nothing about VAT appears anywhere until you switch a mode on',
    'mode' => 'Tax mode',
    'modes' => [
        'off' => 'No VAT on any document. Choose this if you are not sure.',
        'registered' => 'You are VAT registered. VAT is worked out per product, shown on documents with your BIN, and purchase VAT is set against it.',
        'turnover' => 'You pay turnover tax on total sales. Documents show no VAT; the VAT report works out the tax. VAT you pay suppliers becomes part of the goods cost.',
    ],
    'fields' => [
        'bin' => 'Your BIN', 'include' => 'Selling prices already include VAT', 'include_hint' => 'On: the retailer pays the list price and VAT is inside it. Off: VAT is added on top.',
        'turnover_rate' => 'Turnover tax rate (%)', 'name' => 'Category', 'current_rate' => 'Rate today', 'history' => 'Rate history', 'status' => 'Status', 'actions' => 'Actions',
        'exempt' => 'Exempt', 'is_exempt' => 'Exempt: no VAT, no rate', 'since' => 'from :date', 'seeded' => 'starting data', 'active' => 'Active', 'inactive' => 'Inactive',
        'rate' => 'New rate (%)', 'effective_from' => 'Applies from', 'vat' => 'VAT', 'vat_included' => 'VAT included', 'category' => 'VAT category', 'no_category' => 'No VAT category', 'retailer_bin' => 'Retailer BIN',
    ],
    'confirm' => ['title' => 'Switch on: :mode', 'text' => 'Rates and rules must be confirmed with your VAT consultant. Existing documents will not change.', 'yes' => 'Yes, switch on'],
    'categories' => [
        'title' => 'VAT categories and rates', 'subtitle' => 'Give each product a category on its own page', 'back' => 'Back to VAT settings', 'add' => 'New category', 'new_rate' => 'New rate',
        'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate', 'rate_title' => 'New rate: :name', 'verify' => 'The rates here are starting data. Check every rate with your VAT consultant before you use it.',
        'past_warning' => 'This date has passed. Documents already saved keep their old rate.', 'rate_hint' => 'A saved rate cannot be changed or deleted. To correct it, add another rate with a new date.',
    ],
    'toast' => ['saved' => 'VAT settings saved.', 'category_added' => 'Category added.', 'rate_added' => 'New rate added.'],
    'errors' => [
        'mode_invalid' => 'Choose a tax mode.', 'bin_required' => 'Enter a BIN of 9 to 13 digits.', 'rate_invalid' => 'Enter a valid rate with at most 2 decimals.', 'name_required' => 'Enter a name of up to 60 characters.', 'name_taken' => 'This category already exists.',
        'exempt_rate' => 'An exempt category has no rate.', 'date_invalid' => 'Enter a valid date.', 'date_too_old' => 'The date cannot be more than 30 days ago.', 'date_taken' => 'This category already has a rate from this date.',
    ],
    'print' => [
        'bin' => 'BIN', 'retailer_bin' => 'Retailer BIN', 'supplier' => 'Supplier', 'rate' => 'VAT %', 'vat' => 'VAT', 'included' => 'VAT included', 'layout' => 'Mushak :no', 'draft' => 'Draft layout: confirm with your VAT consultant',
    ],
];
