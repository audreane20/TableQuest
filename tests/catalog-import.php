<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$config = array_replace_recursive(
    require __DIR__ . '/../config.example.php',
    require __DIR__ . '/../config.local.php',
);
$db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    throw new RuntimeException('MySQL required');
}
$source = App\Model\GameRepository::all($db, true);
$sql = file_get_contents(__DIR__ . '/../db/catalog.sql');
if (
    !$sql ||
    preg_match('/^\s*(?:DROP|TRUNCATE|USE)\s/im', $sql) ||
    preg_match('/^\s*DELETE\s+FROM\s+(?!game_locations\b)/im', $sql)
) {
    throw new RuntimeException('Unexpected destructive statement in snapshot');
}
$test = 'tq_catalog_test_' . bin2hex(random_bytes(6));
try {
    $db->exec("CREATE DATABASE `$test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("USE `$test`");
    $definitions = [];
    foreach (App\Model\GameSchema::COLUMNS as $name => $definition) {
        $definitions[] = "`$name` $definition";
    }
    $db->exec(
        'CREATE TABLE games(id INTEGER PRIMARY KEY AUTO_INCREMENT,' .
            implode(',', $definitions) .
            ',deleted INTEGER NOT NULL DEFAULT 0) ENGINE=InnoDB',
    );
    App\Model\GameSchema::migrate($db);
    $db->exec(
        'CREATE TABLE genres(code VARCHAR(64) PRIMARY KEY,name_en VARCHAR(80) NOT NULL,name_fr VARCHAR(80) NOT NULL) ENGINE=InnoDB',
    );
    $db->exec('CREATE TABLE orders(id INTEGER PRIMARY KEY,details TEXT NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO orders VALUES(1,'retain this receipt')");
    App\Model\GameRepository::save(
        $db,
        7,
        ['name' => 'Unrelated teammate game', 'stock' => 19],
        true,
    );
    App\Model\GameRepository::save($db, 41, ['name' => 'UNO', 'stock' => 999], true);
    $unrelated = App\Model\GameRepository::find($db, 7);
    $db->exec($sql);
    $first = App\Model\GameRepository::all($db, true);
    $db->exec($sql);
    if (App\Model\GameRepository::all($db, true) !== $first) {
        throw new RuntimeException('Repeated import changed data or IDs');
    }
    if (App\Model\GameRepository::find($db, 7) !== $unrelated) {
        throw new RuntimeException('Unrelated local ID overwritten');
    }
    if (
        $db->query('SELECT details FROM orders WHERE id=1')->fetchColumn() !== 'retain this receipt'
    ) {
        throw new RuntimeException('Receipt changed');
    }
    if ((int) $db->query("SELECT id FROM games WHERE LOWER(name)='uno'")->fetchColumn() !== 41) {
        throw new RuntimeException('UNO ID changed');
    }
    foreach ($source as $row) {
        $expected = $row;
        unset($expected['id'], $expected['color'], $expected['symbol']);
        if (
            isset($expected['image']) &&
            str_starts_with($expected['image'], '/assets/uploads/games/')
        ) {
            $image = __DIR__ . '/../public' . $expected['image'];
            $type = getimagesize($image)[2];
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][
                $type
            ];
            $expected['image'] = '/assets/games/shared/' . hash_file('sha256', $image) . '.' . $ext;
            if (!is_file(__DIR__ . '/../public' . $expected['image'])) {
                throw new RuntimeException('Shared image missing');
            }
        }
        $q = $db->prepare('SELECT * FROM games WHERE LOWER(TRIM(name))=?');
        $q->execute([mb_strtolower(trim($expected['name']))]);
        $rows = $q->fetchAll();
        if (count($rows) !== 1) {
            throw new RuntimeException('Missing or duplicated game');
        }
        $actual = App\Model\GameRepository::hydrate($db, $rows[0]);
        unset($actual['id'], $actual['color'], $actual['symbol']);
        if ($actual != $expected) {
            throw new RuntimeException('Catalogue fields or memberships differ');
        }
    }
    echo 'PASS: ' .
        count($source) .
        ' normalized games, memberships and images match; repeated import stable; local IDs and receipts preserved.' .
        PHP_EOL;
} finally {
    $db->exec("DROP DATABASE IF EXISTS `$test`");
}
