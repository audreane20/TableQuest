<?php
declare(strict_types=1);

// One-time transfer into an already imported, empty TableQuest MySQL schema.
// Set TABLEQUEST_MYSQL_DSN, TABLEQUEST_MYSQL_USER and TABLEQUEST_MYSQL_PASSWORD.
require __DIR__.'/../vendor/autoload.php';

use App\Model\Database;

$dsn = getenv('TABLEQUEST_MYSQL_DSN') ?: '';
if (!str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "Set TABLEQUEST_MYSQL_DSN to a mysql: DSN.\n");
    exit(1);
}

$tables = [
    'users', 'reservations', 'games', 'auth_attempts', 'account_security',
    'account_tokens', 'admin_users', 'cart_items', 'favorites', 'reservation_slots',
];
$source = new PDO('sqlite:'.__DIR__.'/../var/tablequest.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$target = Database::connect([
    'dsn'=>$dsn,
    'db_user'=>getenv('TABLEQUEST_MYSQL_USER') ?: '',
    'db_password'=>getenv('TABLEQUEST_MYSQL_PASSWORD') ?: '',
]);
if ($target->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') throw new RuntimeException('Target is not MySQL.');

// Refuse to merge with existing data: duplicate IDs or ownership tokens could attach
// reservations and saved items to the wrong account.
foreach ($tables as $table) {
    if ((int)$target->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() !== 0) {
        throw new RuntimeException("MySQL table $table is not empty; transfer stopped before copying rows.");
    }
}

$counts = [];
$target->beginTransaction();
try {
    foreach ($tables as $table) {
        $rows = $source->query("SELECT * FROM `$table`")->fetchAll();
        $counts[$table] = count($rows);
        if (!$rows) continue;
        $columns = array_keys($rows[0]);
        $sql = "INSERT INTO `$table` (".implode(',', array_map(static fn(string $column): string => "`$column`", $columns)).') VALUES ('.implode(',', array_fill(0, count($columns), '?')).')';
        $insert = $target->prepare($sql);
        foreach ($rows as $row) $insert->execute(array_values($row));
    }
    $target->commit();
} catch (Throwable $error) {
    if ($target->inTransaction()) $target->rollBack();
    throw $error;
}

foreach ($counts as $table=>$count) {
    $copied = (int)$target->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    if ($copied !== $count) throw new RuntimeException("Verification failed for $table: SQLite $count, MySQL $copied.");
    echo "$table: $copied\n";
}
