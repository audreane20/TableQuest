<?php
// The MySQL setup should still work if we change or remove the SQL comments.
$schemaSql = file_get_contents(__DIR__ . '/../db/tablequest-phpmyadmin.sql');
$checkoutSql = \App\Model\Database::mysqlCheckoutSchema(preg_replace('/^[ \t]*--.*$/m', '', $schemaSql));
check(
    str_starts_with($checkoutSql, 'CREATE TABLE IF NOT EXISTS locations') &&
    str_contains($checkoutSql, 'CREATE TABLE IF NOT EXISTS orders') &&
    str_contains($checkoutSql, 'CREATE TABLE IF NOT EXISTS checkout_holds') &&
    !preg_match('/^\s*(CREATE DATABASE|USE)\b/im', $checkoutSql),
    'MySQL checkout setup should start at locations and stay in the configured database',
);

// Start with the old SQLite layout and make sure adding phone numbers keeps the existing rows.
$migrationFile = tempnam(sys_get_temp_dir(), 'tq-phone-');
$oldDatabase = new \PDO('sqlite:' . $migrationFile);
$oldSchema = preg_replace(
    "/^ phone VARCHAR\\(30\\) NOT NULL DEFAULT '',\\r?\\n/m",
    '',
    $schemaSql,
);
$oldSchema = preg_replace('/^ contact_\w+ (?:LONGTEXT|TEXT),\r?\n/m', '', $oldSchema);
$oldDatabase->exec(\App\Model\Database::sqliteSchema($oldSchema));
$oldDatabase->exec(
    "INSERT INTO users (name,email,password_hash,owner_token) VALUES ('Legacy','legacy@example.com','hash','legacy-owner')",
);
$oldDatabase->exec(
    "INSERT INTO reservations (confirmation,owner_token,location_id,table_number,seating,booking_date,booking_time,guests,name,email,requests) VALUES ('TQ-LEGACY','legacy-owner',1,1,'indoor','2026-12-01','18:00',2,'Legacy','legacy@example.com','')",
);
$oldDatabase->exec(
    "INSERT INTO orders(user_id,confirmation,checkout_token,subtotal,discount,shipping,tax,total) VALUES(1,'TQ-LEGACY-ORDER','legacy-checkout',1000,0,0,150,1150)",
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
check(
    $upgraded->query("SELECT contact_name FROM orders WHERE confirmation='TQ-LEGACY-ORDER'")->fetchColumn() === null,
    'Legacy order details column not migrated',
);
check(
    (int) $upgraded->query("SELECT total FROM orders WHERE confirmation='TQ-LEGACY-ORDER'")->fetchColumn() === 1150,
    'Legacy receipt changed during details migration',
);
$upgraded->exec("UPDATE orders SET contact_name='Existing contact' WHERE confirmation='TQ-LEGACY-ORDER'");
$upgraded = null;
$upgraded = \App\Model\Database::connect([
    'dsn' => 'sqlite:' . $migrationFile, 'db_user' => null, 'db_password' => null,
]);
check(
    $upgraded->query("SELECT contact_name FROM orders WHERE confirmation='TQ-LEGACY-ORDER'")->fetchColumn() === 'Existing contact',
    'Repeated startup overwrote order details',
);
$upgraded = null;
unlink($migrationFile);
