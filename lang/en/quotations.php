<?php

// spec: 030-inbox-and-quotation
return [
    'title' => 'Quotations', 'subtitle' => 'Prices offered to customers. Stock and dues do not change until an order is made.',
    'create' => 'New quotation', 'create_subtitle' => 'Pick a retailer and products and set the prices. Stock and dues do not change.', 'header' => 'Quotation details',
    'search' => 'Search quotation number or shop', 'all_states' => 'All states', 'state_label' => 'State',
    'state' => ['open' => 'Open', 'expired' => 'Expired', 'ordered' => 'Ordered', 'cancelled' => 'Cancelled'],
    'number' => 'Number', 'retailer' => 'Retailer', 'date' => 'Date', 'valid_until' => 'Valid until', 'total' => 'Total', 'created_by' => 'Created by', 'note' => 'Note',
    'empty' => 'No quotations yet', 'empty_text' => 'Create the first one to give a customer written prices.', 'no_match' => 'No quotation matches the filters',
    'save' => 'Save quotation', 'back' => 'All quotations', 'to_order' => 'Make order', 'copy' => 'Copy to new', 'cancel' => 'Cancel quotation',
    'cancel_title' => 'Cancel quotation :no?', 'cancel_text' => 'No order can be made from it afterwards. You can still copy it to a new quotation.', 'keep' => 'Keep it',
    'saved' => 'Quotation saved.', 'cancelled_toast' => 'Quotation cancelled.', 'from' => 'Order from quotation :no', 'copy_of' => 'Copy of quotation :no',
    'request' => 'Website request', 'invoice' => 'Invoice', 'list_price' => 'List price :price', 'expired_hint' => 'Expired. An order made now uses today\'s prices.',
    'notes' => [
        'expired' => 'The quotation has expired, so today\'s prices are used.',
        'price_moved' => ':name: quoted at :quoted, list price is now :now.',
        'unavailable' => ':name is no longer sold, so it was left out.',
    ],
    'errors' => [
        'valid_until' => 'The valid-until date cannot be before the quotation date.', 'not_open' => 'This quotation is no longer open.',
        'already_ordered' => 'An order was already made from this quotation.', 'other_retailer' => 'The order must be for the same retailer as the quotation.',
    ],
];
