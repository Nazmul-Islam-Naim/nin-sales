<?php

// contract: 015-print-and-printer-profiles v1
return [
    'title' => 'Printer profiles', 'subtitle' => 'Set paper, font and margin for the counter and office printers.',
    'back' => 'Back to settings', 'list_title' => 'Profiles', 'empty' => 'No profiles yet.',
    'default_badge' => 'Default', 'hub_status' => 'Default: :name',
    'new_title' => 'New profile', 'edit_title' => 'Edit profile',
    'fields' => [
        'name' => 'Profile name', 'paper' => 'Paper', 'width_mm' => 'Width (mm)', 'font_size_pt' => 'Font size (pt)',
        'margin_mm' => 'Margin (mm)', 'show_logo' => 'Show logo', 'footer_text' => 'Footer text', 'copies' => 'Copies',
        'visible_fields' => 'Printed fields', 'mrp' => 'MRP', 'previous_due' => 'Retailer previous due', 'notes' => 'Notes',
        'is_default' => 'Default profile', 'profile' => 'Printer profile',
    ],
    'papers' => ['mm58' => '58 mm thermal', 'mm80' => '80 mm thermal', 'a4' => 'A4', 'custom' => 'Custom width'],
    'hints' => [
        'width_mm' => '40 to 300 mm.', 'font_size_pt' => '6 to 16.', 'margin_mm' => '0 to 20 mm.',
        'copies' => '1 to 5.', 'footer_text' => 'Up to 255 characters.', 'default_locked' => 'Make another profile the default to change this.',
    ],
    'warnings' => ['delete_title' => 'Delete profile?', 'delete_text' => 'The profile ":name" will be deleted. Past prints and records are not affected.'],
    'buttons' => [
        'new' => 'New profile', 'edit' => 'Edit', 'save' => 'Save', 'cancel' => 'Cancel', 'delete' => 'Delete',
        'confirm_delete' => 'Yes, delete', 'make_default' => 'Make default', 'test_print' => 'Test print', 'print' => 'Print',
        'print_hint' => 'Opens in a new tab. Choose "Save as PDF" in the print dialog to make a PDF.', 'close' => 'Close',
    ],
    'messages' => ['saved' => 'Profile saved.', 'deleted' => 'Profile deleted.', 'made_default' => 'Default profile changed.'],
    'preview' => ['title' => 'Preview', 'note' => 'Sample invoice at the chosen width.'],
    'guidance' => [
        'title' => 'Browser print options',
        'margins' => 'Margins: "None" or "Default".',
        'scale' => 'Scale: 100%.',
        'headers' => 'Headers and footers: off.',
        'test' => 'On a new printer, run a test print first and check the ruler and text.',
    ],
    'print' => [
        'quotation' => 'Quotation', 'valid_until' => 'Valid until', 'debit_note' => 'Debit note', 'invoice' => 'Invoice', 'receipt' => 'Collection receipt', 'credit_note' => 'Credit note', 'test' => 'Test print',
        'number' => 'No.', 'date' => 'Date', 'retailer' => 'Retailer', 'phone' => 'Phone', 'item' => 'Item', 'qty' => 'Qty',
        'mrp' => 'MRP', 'price' => 'Price', 'line_total' => 'Total', 'account' => 'Account',
        'reprint' => 'REPRINT', 'void' => 'VOID', 'thanks' => 'Thank you', 'copy' => 'Copy :n',
        'ruler' => 'Ruler: each mark is 1 cm. Compare the printed marks with a real ruler.', 'sample' => 'Sample text: বাংলা and English together 0123456789',
        'toolbar_hint' => 'Keep scale at 100% in the print dialog.',
    ],
    'totals' => [
        'vat' => 'VAT', 'vat_included' => 'VAT included', 'subtotal' => 'Subtotal', 'discount' => 'Discount', 'total' => 'Total', 'paid' => 'Paid', 'due_invoice' => 'Due this invoice',
        'previous_due' => 'Previous due', 'total_due' => 'Total due', 'credit_total' => 'Total credit', 'due_after' => 'Due after', 'amount' => 'Amount received',
    ],
    'errors' => [
        'name_required' => 'Enter a profile name (max 60 characters).', 'name_taken' => 'Another profile already has this name.',
        'paper_invalid' => 'Paper type is not valid.', 'width_required' => 'Enter the custom paper width.', 'width_range' => 'Width must be between 40 and 300 mm.',
        'font_range' => 'Font size must be between 6 and 16.', 'margin_range' => 'Margin must be between 0 and 20 mm.',
        'copies_range' => 'Copies must be between 1 and 5.', 'footer_too_long' => 'Footer text cannot exceed 255 characters.',
        'fields_invalid' => 'The printed field list is not valid.', 'last_default' => 'The default profile cannot be switched off. Make another profile the default first.',
        'last_profile' => 'The last profile cannot be deleted.', 'delete_default' => 'The default profile cannot be deleted. Make another profile the default first.',
    ],
];
