<?php
declare(strict_types=1);

// Stop website writes during transfer. Import the canonical schema into an empty
// target first. This script never changes the website's connection settings.
require __DIR__ . '/../vendor/autoload.php';
use App\Model\Database;
use App\Model\DatabaseTransfer;
$dsn = getenv('TABLEQUEST_MYSQL_DSN') ?: '';
if (!str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "Set TABLEQUEST_MYSQL_DSN to a mysql: DSN.\n");
    exit(1);
}
$path = __DIR__ . '/../var/tablequest.sqlite';
if (!is_file($path)) {
    throw new RuntimeException('Source SQLite database is missing.');
}
$source = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$source->exec('PRAGMA query_only = ON');
$target = Database::connect([
    'dsn' => $dsn,
    'db_user' => getenv('TABLEQUEST_MYSQL_USER') ?: '',
    'db_password' => getenv('TABLEQUEST_MYSQL_PASSWORD') ?: '',
]);
foreach (DatabaseTransfer::copy($source, $target) as $table => $count) {
    echo "$table: $count\n";
}
echo "Verified transfer complete. Source preserved. Update config.local.php only after checking the target.\n";
