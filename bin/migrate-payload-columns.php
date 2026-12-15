<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Model\PayloadSchema;

// This checks that the backup file exists. Test a restore separately before running this.
if ($argc !== 3 || $argv[1] !== '--verified-backup' ||
    !is_file($argv[2]) || !is_readable($argv[2]) || filesize($argv[2]) === 0) {
    fwrite(STDERR, "Stop application writes and verify a private backup by restoring it separately.\n");
    fwrite(STDERR, "Usage: php bin/migrate-payload-columns.php --verified-backup <backup-file>\n");
    exit(1);
}

$config = require __DIR__ . '/../src/config.php';
$db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
foreach (PayloadSchema::migrate($db) as $table => $count) {
    echo "$table: $count rows migrated and verified.\n";
}
PayloadSchema::requireNormalized($db);
echo "Location and order payload columns are absent.\n";
