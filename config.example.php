<?php
return [
    'timezone' => 'America/Toronto',
    'dsn' => 'sqlite:' . __DIR__ . '/var/tablequest.sqlite',
    'db_user' => null,
    'db_password' => null,
    'debug' => false,
    'app_url' => 'http://localhost/TableQuest/public',
    'mail' => [
        'transport' => 'disabled',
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
