<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$config = array_replace_recursive(
    require __DIR__ . '/../config.example.php',
    is_file(__DIR__ . '/../config.local.php') ? require __DIR__ . '/../config.local.php' : [],
);
$db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$columns = App\Model\GameSchema::columns($db);
$remove = array_values(array_intersect(['color', 'symbol'], $columns));
if (!$remove) {
    echo "Game decoration is already outside the database.\n";
    exit();
}
$rows = $db->query('SELECT * FROM games ORDER BY id')->fetchAll();
$folder = __DIR__ . '/../var/database-backups';
if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
    throw new RuntimeException('Cannot create backup directory');
}
file_put_contents($folder . '/.htaccess', "Require all denied\n");
$backup = json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
$path =
    $folder .
    '/before-decoration-removal-' .
    date('Ymd-His') .
    '-' .
    bin2hex(random_bytes(3)) .
    '.json';
if (file_put_contents($path, $backup, LOCK_EX) !== strlen($backup)) {
    throw new RuntimeException('Backup failed');
}
foreach ($remove as $column) {
    $db->exec('ALTER TABLE games DROP COLUMN ' . $column);
}
foreach ($rows as &$row) {
    foreach ($remove as $column) {
        unset($row[$column]);
    };
}
unset($row);
if ($rows !== $db->query('SELECT * FROM games ORDER BY id')->fetchAll()) {
    throw new RuntimeException('Game verification failed');
}
echo 'Removed game color/symbol columns; all other game values preserved. Private backup: ' .
    basename($path) .
    "\n";
