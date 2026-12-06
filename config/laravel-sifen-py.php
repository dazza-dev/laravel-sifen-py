<?php

return [
    'test' => env('SIFEN_TEST', true),
    'certificate' => [
        'path' => env('SIFEN_CERTIFICATE_PATH'),
        'password' => env('SIFEN_CERTIFICATE_PASSWORD'),
    ],
    'csc' => [
        'id' => env('SIFEN_CSC_ID'),
        'code' => env('SIFEN_CSC'),
    ],
    'certificate_disk' => env('SIFEN_CERTIFICATE_DISK', 'local'),
    'path' => env('SIFEN_PATH'),
    'batch_check' => [
        'delay' => env('SIFEN_BATCH_CHECK_DELAY', 600),
        'attempts' => env('SIFEN_BATCH_CHECK_ATTEMPTS', 18),
    ],
    'expiry_watch' => [
        'mail' => env('SIFEN_EXPIRY_WATCH_MAIL'),
        'at' => env('SIFEN_EXPIRY_WATCH_AT', '07:00'),
        'certificate_days' => env('SIFEN_EXPIRY_WATCH_CERTIFICATE_DAYS', 30),
        'unsent_hours' => env('SIFEN_EXPIRY_WATCH_UNSENT_HOURS', 48),
        'rejected_days' => env('SIFEN_EXPIRY_WATCH_REJECTED_DAYS', 30),
    ],
];
