<?php
return [
    'timezone' => 'America/Toronto',
    // SQLite works immediately. For MySQL, import db/tablequest-phpmyadmin.sql first.
    'dsn' => 'sqlite:' . __DIR__ . '/var/tablequest.sqlite',
    'db_user' => null,
    'db_password' => null,
    // Example: mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4
    'debug' => false,
    // Explicit origin: never build account links from a client-supplied Host header.
    'app_url' => 'http://localhost/TableQuest/public',
    'mail' => [
        'transport' => 'disabled', // smtp, file (local testing), or disabled
        'host' => '', 'port' => 587, 'encryption' => 'tls',
        'username' => '', 'password' => '',
        'from_email' => '', 'from_name' => 'TableQuest',
        'outbox' => __DIR__.'/var/mail',
    ],
];
