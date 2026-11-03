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
