<?php
// Private local configuration, excluded from Git. Fill the three Gmail values below.
// Use a Google App Password, not your normal Google password.
return [
    'dsn' => 'mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4',
    'db_user' => 'root',
    'db_password' => '',
    'app_url' => 'http://localhost/TableQuest/public',
    'mail' => [
        'transport' => 'smtp',
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '', // Your full Gmail address
        'password' => '', // Your Google App Password
        'from_email' => '', // Same Gmail address
        'from_name' => 'TableQuest',
        'outbox' => __DIR__.'/var/mail',
    ],
];
