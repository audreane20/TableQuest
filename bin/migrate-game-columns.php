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
if (in_array('data', App\Model\GameSchema::columns($db), true)) {
    $folder = __DIR__ . '/../var/database-backups';
    if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException('Cannot create private backup directory');
    }
    file_put_contents($folder . '/.htaccess', "Require all denied\n");
    $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($mysql) {
        $row = $db->query('SHOW CREATE TABLE games')->fetch(PDO::FETCH_NUM);
        $create = $row[1];
    } else {
        $create = $db
            ->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='games'")
            ->fetchColumn();
    }
    $sql =
        "-- Legacy games backup: restore into a separate database for recovery.\n" .
        $create .
        ";\n";
    foreach ($db->query('SELECT * FROM games ORDER BY id') as $row) {
        $sql .=
            'INSERT INTO games (`' .
            implode('`,`', array_keys($row)) .
            '`) VALUES (' .
            implode(
                ',',
                array_map(
                    fn($v) => $v === null ? 'NULL' : $db->quote((string) $v),
                    array_values($row),
                ),
            ) .
            ");\n";
    }
    $backup =
        $folder .
        '/games-before-columns-' .
        date('Ymd-His') .
        '-' .
        bin2hex(random_bytes(3)) .
        '.sql';
    if (file_put_contents($backup, $sql, LOCK_EX) !== strlen($sql)) {
        throw new RuntimeException('Backup failed; migration stopped');
    }
    echo 'Legacy game backup saved: ' . basename($backup) . PHP_EOL;
}
echo App\Model\GameSchema::migrate($db) .
    " legacy games migrated and verified. Game IDs and existing orders preserved.\n";

$legacyGenres = $db->query('SELECT code FROM genres')->fetchAll(PDO::FETCH_COLUMN);
if (array_filter($legacyGenres, fn($code) => preg_match('/^genre-[a-f0-9]{40}$/D', $code))) {
    $folder = __DIR__ . '/../var/database-backups';
    if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException('Cannot create private backup directory');
    }
    file_put_contents($folder . '/.htaccess', "Require all denied\n");
    $sql = "-- Genre recovery snapshot. Restore into a separate database with the same schema.\n";
    foreach (['genres', 'games'] as $table) {
        foreach ($db->query('SELECT * FROM ' . $table) as $row) {
            $sql .=
                'INSERT INTO ' .
                $table .
                ' (`' .
                implode('`,`', array_keys($row)) .
                '`) VALUES (' .
                implode(
                    ',',
                    array_map(
                        fn($v) => $v === null ? 'NULL' : $db->quote((string) $v),
                        array_values($row),
                    ),
                ) .
                ");\n";
        };
    }
    $backup =
        $folder .
        '/before-readable-genres-' .
        date('Ymd-His') .
        '-' .
        bin2hex(random_bytes(3)) .
        '.sql';
    if (file_put_contents($backup, $sql, LOCK_EX) !== strlen($sql)) {
        throw new RuntimeException('Backup failed; category migration stopped');
    }
    echo 'Private category backup saved: ' . basename($backup) . PHP_EOL;
}
foreach (App\Model\GenreCodes::migrate($db) as $old => $new) {
    echo "Category updated: $new\n";
}
