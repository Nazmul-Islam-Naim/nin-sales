<?php

// spec: 032-due-reminders
return [
    'title' => 'Due reminders', 'subtitle' => 'Shops that owe, largest due first', 'history' => 'Reminder history', 'history_subtitle' => 'Who was sent what, and when', 'back' => 'Due list',
    'remind' => 'Remind', 'search' => 'Search by name, code or phone', 'area' => 'Area', 'all_areas' => 'All areas', 'min_due' => 'Owes at least',
    'shop' => 'Shop', 'phone' => 'Phone', 'due' => 'Due', 'last' => 'Last reminder', 'never' => 'Not yet', 'select' => 'Select :name', 'select_page' => 'Select everyone on this page',
    'message' => 'Message', 'parts' => 'As SMS this costs', 'parts_unit' => 'SMS', 'whatsapp' => 'Open in WhatsApp', 'sms' => 'Send SMS', 'cancel' => 'Go back',
    'whatsapp_hint' => 'In WhatsApp you still have to press send.',
    'today' => ':name reminded this shop today at :time (:channel). Continue if you want to send again.',
    'bad_phone' => 'Wrong phone number', 'sms_off' => 'SMS is off. Reminders can go by WhatsApp only.', 'sms_setup' => 'Set up SMS',
    'bulk' => 'SMS to selected shops', 'bulk_title' => 'Bulk SMS', 'bulk_count' => ':n shops will get an SMS. It costs :p SMS.', 'bulk_none' => 'There is no shop to send to.',
    'bulk_today' => ':n shops left out: reminded today.', 'bulk_phone' => ':n shops left out: wrong phone number.', 'bulk_sample' => 'Sample message',
    'bulk_send' => 'Send to all', 'bulk_progress' => 'Sending, keep this page open', 'bulk_done' => 'Finished', 'bulk_sent' => 'Sent', 'bulk_failed' => 'Not sent', 'bulk_unknown' => 'Not certain', 'bulk_skipped' => 'Left out', 'bulk_close' => 'OK', 'bulk_broken' => 'The connection was lost. See the history for who got it.',
    'empty' => 'Nobody owes anything', 'no_match' => 'No shop with a due matches', 'history_empty' => 'No reminders',
    'channel' => ['label' => 'Channel', 'all' => 'All channels', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS'],
    'status' => ['label' => 'State', 'all' => 'All states', 'opened' => 'Opened in WhatsApp', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Not sent', 'unknown' => 'Not certain'],
    'by' => ':name, :time', 'answer' => 'Answer of the company', 'parts_count' => ':n SMS',
    'result' => ['sent' => 'SMS sent.', 'failed' => 'The SMS was not sent.', 'unknown' => 'It is not certain that the SMS went out. Ask the shop before sending again.'],
    'errors' => [
        'no_due' => 'This shop owes nothing.', 'phone' => 'The phone number is wrong. It needs an 11 digit mobile number starting with 01.', 'sms_off' => 'SMS is not on.',
        'just_sent' => 'This shop was sent an SMS just now. Try again in a minute.', 'already_today' => 'This shop was already reminded today.',
        'no_connection' => 'Could not connect to the SMS company.', 'no_answer' => 'The SMS company did not answer in time.',
        'url_https' => 'The address must start with https://.', 'url_host' => 'This address was not found.', 'url_private' => 'An address inside the network is not allowed.',
        'params' => 'Write name=value on each line, for example api_key=your-key.', 'params_missing' => 'SMS needs an API key.', 'params_again' => 'The address changed, so enter the API key again.',
        'save_first' => 'Save the SMS company details first.', 'test_limit' => 'You can test 3 times a minute.',
    ],
];
