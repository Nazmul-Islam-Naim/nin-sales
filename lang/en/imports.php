<?php

// spec: 026-excel-import

return [
    'title' => ['index' => 'Excel import', 'history' => 'Import history'],
    'subtitle' => ['index' => 'Load your starting products, customers and balances from a file', 'history' => 'Who imported what, and how many rows were saved'],
    'steps' => ['choose' => 'Choose what to import', 'upload' => 'Upload the file', 'preview' => 'Check the rows', 'done' => 'Saved'],
    'types' => [
        'products' => 'Products', 'retailers' => 'Retailers', 'suppliers' => 'Suppliers', 'opening_stock' => 'Opening stock',
        'retailer_due' => 'Retailer opening due', 'supplier_due' => 'Supplier opening due',
    ],
    'type_hints' => [
        'products' => 'Names, units and prices. Do this first.', 'retailers' => 'Shops you sell to.', 'suppliers' => 'Companies you buy from.',
        'opening_stock' => 'Stock in hand, after the products.', 'retailer_due' => 'What shops owe you, after the retailers.', 'supplier_due' => 'What you owe, after the suppliers.',
    ],
    'hints' => [
        'order' => 'Order: products, then opening stock. Retailers, then their dues. Suppliers, then their dues.',
        'template_title' => 'Download the template',
        'template' => 'Fill the "data" sheet and keep the first row as it is. The "guide" sheet explains every column.',
        'file' => '.xlsx or .csv (save as "CSV UTF-8"), up to :mb MB and 5,000 rows.',
        'safe' => 'Nothing is saved yet. You see every row first.',
    ],
    'actions' => [
        'template' => 'Template: :type', 'check' => 'Check the file', 'apply' => 'Save :n valid rows', 'cancel' => 'Cancel', 'another' => 'Import another file',
        'error_report' => 'Download error report', 'download' => 'Download',
    ],
    'preview' => [
        'title' => 'Check: :type', 'caption' => 'Rows of the file', 'total' => 'Rows', 'valid' => 'Valid', 'rejected' => 'Rejected', 'warned' => 'Valid with a warning',
        'no_undo' => 'Only valid rows are saved. An import cannot be undone.', 'working' => 'Saving. Keep this page open.',
        'first' => 'Showing :shown of :total rows, rejected rows first.',
    ],
    'states' => ['valid' => 'Valid', 'warning' => 'Warning', 'rejected' => 'Rejected'],
    'done' => ['title' => ':type imported', 'text' => ':success rows saved, :failed rows rejected.'],
    'status' => ['previewed' => 'Checked, not saved', 'completed' => 'Saved', 'failed' => 'Failed'],
    'fields' => [
        'row' => 'Row', 'state' => 'Result', 'data' => 'Data', 'reason' => 'Reason', 'time' => 'Time', 'type' => 'Type', 'file' => 'File', 'total' => 'Rows', 'success' => 'Saved',
        'failed' => 'Rejected', 'status' => 'Status', 'user' => 'User', 'report' => 'Error report', 'all_types' => 'All types', 'all_status' => 'All statuses',
    ],
    'empty' => ['types' => 'Your role cannot import any kind of data.', 'history' => 'Nothing has been imported yet.', 'filtered' => 'No imports match these filters.'],
    'toast' => ['applied' => ':n rows saved.'],
    'note' => 'Excel import #:id',
    'errors' => [
        'type' => 'Choose what to import.', 'file_required' => 'Choose a file first.', 'file_type' => 'Only .xlsx and .csv files are accepted.', 'file_size' => 'The file is larger than 5 MB.',
        'store_failed' => 'The file could not be stored. Try again.', 'unreadable' => 'The file could not be read. Save it again as .xlsx and retry.', 'too_big' => 'The file holds too much data.',
        'csv_encoding' => 'The CSV is not UTF-8. In Excel choose "Save as" and then "CSV UTF-8".',
        'wrong_template' => 'Wrong template: the first row does not match the columns of this import. Download the template again.',
        'too_many_rows' => 'The file has more than :max rows. Split it into smaller files.', 'no_rows' => 'The file has no data rows.',
        'products_first' => 'Import the products first.', 'retailers_first' => 'Import the retailers first.', 'suppliers_first' => 'Import the suppliers first.',
        'not_pending' => 'This file was already saved or belongs to another user. Upload it again.',
        'failed' => 'The import failed and nothing was saved. Upload the file again.', 'failed_row' => 'Nothing was saved. Row :row: :reason',
    ],
    'reasons' => [
        'required' => 'required', 'too_long' => 'longer than :max characters', 'number' => 'must be a number with at most :scale decimals', 'negative' => 'cannot be negative', 'positive' => 'must be more than 0',
        'yes_no' => 'write Y or N', 'date' => 'write the date as YYYY-MM-DD', 'future' => 'cannot be in the future', 'phone' => 'must be 11 digits starting with 01',
        'repeated' => 'already used in row :row of this file', 'taken' => 'already used by ":name"', 'similar' => 'very similar to the existing supplier ":name"',
        'deleted_name' => 'this name belongs to a deleted entry, use another name', 'extra_columns' => 'the row has more columns than the template',
        'scientific' => 'Excel shortened this number, format the column as text and type it again',
        'large_unit_pair' => 'fill both large_unit and large_unit_qty, or neither', 'more_than_one' => 'must be more than 1', 'same_unit' => 'must differ from base_unit', 'price_too_big' => 'the large unit price becomes too big',
        'above_mrp' => 'higher than the MRP', 'vat_ignored' => 'ignored, VAT is switched off', 'vat_unknown' => 'no such VAT category',
        'limit_forbidden' => 'you are not allowed to set a credit limit',
        'sku_unknown' => 'no product has this SKU', 'has_opening' => 'this product already has opening stock', 'has_stock' => 'this product already has stock movements, use a stock adjustment',
        'expiry_required' => 'this product tracks expiry, a date is required', 'expired' => 'this date has passed', 'expiry_ignored' => 'ignored, this product does not track expiry',
        'party_unknown' => 'not found', 'has_due' => 'already has an opening due, change it on its own page',
    ],
    'guide' => ['column' => 'Column', 'required' => 'Required', 'note' => 'Note', 'example' => 'Example', 'yes' => 'Yes', 'no' => 'No'],
    'notes' => [
        'products' => [
            'sku' => 'Unique code. A code already in use is rejected.', 'name_bn' => 'Bangla name', 'name_en' => 'English name', 'category' => 'Created if missing', 'brand' => 'Created if missing',
            'base_unit' => 'Smallest unit: Piece, Kg, Litre, Dozen', 'large_unit' => 'Optional bigger unit', 'large_unit_qty' => 'How many base units in the large unit', 'barcode' => 'Unique. Keep the cell as text.',
            'mrp' => 'Taka per base unit', 'wholesale_price' => 'Taka per base unit', 'min_stock' => 'Low-stock alert level in base units', 'vat_category' => 'Name of an existing VAT category',
            'track_expiry' => 'Y or N. Blank = N', 'show_on_website' => 'Y or N. Blank = Y',
        ],
        'retailers' => [
            'code' => 'Blank = automatic', 'shop_name' => 'Name of the shop', 'owner_name' => 'Name of the owner', 'phone' => '11 digits, unique', 'address' => 'Address', 'area' => 'Created if missing', 'credit_limit' => 'Taka. Blank = 0',
        ],
        'suppliers' => ['code' => 'Blank = automatic', 'name' => 'Company name, unique', 'contact_person' => 'Who you talk to', 'phone' => '11 digits', 'address' => 'Address'],
        'opening_stock' => ['sku' => 'Must exist in the products', 'quantity' => 'In the base unit, one row per product', 'unit_cost' => 'Cost of one base unit. Sets the average cost.', 'expiry_date' => 'YYYY-MM-DD. Required if the product tracks expiry.'],
        'retailer_due' => ['retailer_phone' => 'Must exist in the retailers', 'due_amount' => 'Taka the shop owes you', 'as_of_date' => 'YYYY-MM-DD, not in the future'],
        'supplier_due' => ['supplier_name' => 'Must exist in the suppliers', 'due_amount' => 'Taka you owe', 'as_of_date' => 'YYYY-MM-DD, not in the future'],
    ],
];
