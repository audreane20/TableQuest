<?php
// Verify that an existing SQLite database gains phone fields without losing rows.
$migrationFile = tempnam(sys_get_temp_dir(), 'tq-phone-');
$oldDatabase = new \PDO('sqlite:' . $migrationFile);
$oldSchema = preg_replace(
    "/^ phone VARCHAR\\(30\\) NOT NULL DEFAULT '',\\r?\\n/m",
    '',
    file_get_contents(__DIR__ . '/../db/tablequest-phpmyadmin.sql'),
);
$oldDatabase->exec(\App\Model\Database::sqliteSchema($oldSchema));
$oldDatabase->exec(
    "INSERT INTO users (name,email,password_hash,owner_token) VALUES ('Legacy','legacy@example.com','hash','legacy-owner')",
);
$oldDatabase->exec(
    "INSERT INTO reservations (confirmation,owner_token,location_id,table_number,seating,booking_date,booking_time,guests,name,email,requests) VALUES ('TQ-LEGACY','legacy-owner',1,1,'indoor','2026-12-01','18:00',2,'Legacy','legacy@example.com','')",
);
$oldDatabase = null;
$upgraded = \App\Model\Database::connect([
    'dsn' => 'sqlite:' . $migrationFile,
    'db_user' => null,
    'db_password' => null,
]);
check(
    $upgraded->query('SELECT name FROM users WHERE email=\'legacy@example.com\'')->fetchColumn() ===
        'Legacy',
    'Account lost during phone migration',
);
check(
    $upgraded
        ->query('SELECT phone FROM users WHERE email=\'legacy@example.com\'')
        ->fetchColumn() === '',
    'Account phone column not migrated',
);
check(
    $upgraded
        ->query('SELECT phone FROM reservations WHERE confirmation=\'TQ-LEGACY\'')
        ->fetchColumn() === '',
    'Reservation phone column not migrated',
);
$upgraded = null;
unlink($migrationFile);
