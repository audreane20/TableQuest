<?php
// Put local passwords and API keys in config.local.php or the environment.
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
            'reservation_created_client' => ['en' => 9, 'fr' => 10],
            'reservation_created_admin' => ['en' => 19, 'fr' => 20],
            'reservation_edited_client' => ['en' => 15, 'fr' => 16],
            'reservation_edited_admin' => ['en' => 11, 'fr' => 12],
            'reservation_cancelled_client' => ['en' => 17, 'fr' => 18],
            'reservation_cancelled_admin' => ['en' => 13, 'fr' => 14],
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
