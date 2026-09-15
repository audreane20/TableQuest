<?php
return [
    'timezone' => 'America/Toronto',
    // SQLite works immediately. To use MySQL, import db/schema.mysql.sql first.
    'dsn' => 'sqlite:' . __DIR__ . '/var/tablequest.sqlite',
    'db_user' => null,
    'db_password' => null,
    // Example: mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4
    'debug' => false,
];
