<?php

// spec: 030-inbox-and-quotation
return [
    'title' => 'Website requests', 'subtitle' => 'What customers asked for on the website', 'new_count' => 'new', 'search' => 'Search name, phone or request number',
    'all' => 'All', 'status_label' => 'Status', 'all_types' => 'Orders and quotations', 'type_label' => 'Wants',
    'status' => ['new' => 'New', 'contacted' => 'Contacted', 'done' => 'Done', 'cancelled' => 'Cancelled'],
    'type' => ['order' => 'Order', 'quotation' => 'Quotation'],
    'reference' => 'Number', 'customer' => 'Customer', 'items' => 'Products', 'received' => 'Received', 'items_count' => ':n',
    'empty' => 'No requests yet', 'empty_text' => 'While the website is on, customer requests appear here.', 'no_match' => 'No request matches the filters',
    'back' => 'All requests', 'make_order' => 'Make order', 'make_quotation' => 'Make quotation', 'from' => 'Website request :ref, :name',
    'contact' => 'Contact', 'name' => 'Name', 'phone' => 'Phone', 'shop_name' => 'Shop', 'address' => 'Address', 'note' => 'Customer wrote', 'none' => '—',
    'lines' => 'Requested products', 'product' => 'Product', 'unit' => 'Unit', 'qty' => 'Quantity', 'mrp' => 'MRP at that time', 'gone' => 'No longer available',
    'retailer' => 'Retailer', 'matched' => 'Phone number matches', 'no_retailer' => 'No retailer has this phone number.', 'pick' => 'Pick a retailer', 'change' => 'Change',
    'add_retailer' => 'Create new retailer', 'retailer_search' => 'Search name, code or phone', 'retailer_none' => 'No retailer found', 'cancel_pick' => 'Never mind',
    'handling' => 'Progress', 'staff_note' => 'Internal note', 'staff_note_hint' => 'The customer does not see this.', 'saved' => 'Saved.', 'handled' => 'Last change: :name, :time',
    'documents' => 'Created from this', 'invoice' => 'Invoice', 'invoice_void' => 'void',
    'errors' => [
        'has_invoice' => 'An invoice was made from this request, so its status cannot change.',
        'already_done' => 'This request is already done.', 'cancelled' => 'This request was cancelled.',
    ],
];
