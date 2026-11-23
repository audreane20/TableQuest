<?php
return [
    'timezone' => 'America/Toronto',
    // SQLite works immediately. For MySQL, import db/tablequest-phpmyadmin.sql first.
    'dsn' => 'sqlite:' . __DIR__ . '/var/tablequest.sqlite',
    'db_user' => null,
    'db_password' => null,
    // Example: mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4
    'debug' => false,
    // Server-side key: enable Places API (New), restrict the key to that API.
    'google_places_key' => getenv('TABLEQUEST_GOOGLE_PLACES_KEY') ?: '',
    // Explicit origin: never build account links from a client-supplied Host header.
    'app_url' => 'http://localhost/TableQuest/public',
    'mail' => [
        'transport' => 'disabled', // brevo, smtp, file (local testing), or disabled
        'brevo_api_key' => getenv('TABLEQUEST_BREVO_API_KEY') ?: '',
        'templates' => [
            'reservation_created_client' => ['en' => 9, 'fr' => 10],
            'reservation_created_admin' => ['en' => 19, 'fr' => 20],
            'reservation_edited_client' => ['en' => 15, 'fr' => 16],
            'reservation_edited_admin' => ['en' => 11, 'fr' => 12],
            'reservation_cancelled_client' => ['en' => 17, 'fr' => 18],
            'reservation_cancelled_admin' => ['en' => 13, 'fr' => 14],
            'order_customer' => ['en' => 1, 'fr' => 2],
            'reset' => ['en' => 3, 'fr' => 4],
            'order_admin' => ['en' => 5, 'fr' => 6],
            'verify' => ['en' => 7, 'fr' => 8],
        ],
        'host' => '',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',
        'from_email' => '',
        'from_name' => 'TableQuest',
        'outbox' => __DIR__ . '/var/mail',
    ],
];
