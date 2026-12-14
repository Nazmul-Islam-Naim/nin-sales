<?php

// Defaults; spec 025 will override from Settings.
return [
    'max_attempts' => 5,
    'lock_minutes' => 15,
    'trusted_proxies' => env('TRUSTED_PROXIES'), // '*' or comma-separated IPs; empty = none
];
