<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
// Export catalogue content only. Accounts, orders, credentials and sessions stay local.
$config = array_replace_recursive(
    require __DIR__ . '/../config.example.php',
    is_file(__DIR__ . '/../config.local.php') ? require __DIR__ . '/../config.local.php' : [],
);
$db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->beginTransaction();
try {
    $games = App\Model\GameRepository::all($db, true);
    $genres = $db->query('SELECT code,name_en,name_fr FROM genres ORDER BY code')->fetchAll();
    $db->commit();
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $error;
}
$literal = static fn(string $text): string => $text === ''
    ? "''"
    : 'CONVERT(0x' . bin2hex($text) . ' USING utf8mb4)';
$sql =
    "-- TableQuest shared catalogue snapshot\n-- Generated: " .
    (new DateTimeImmutable('now', new DateTimeZone('America/Toronto')))->format(DATE_ATOM) .
    "\n";
$sql .=
    "-- Run the game-column migration first. Select your database in phpMyAdmin, then import this file.\n-- Includes game details, stock, soft-delete flags and categories only.\n-- Existing games are matched by trimmed, case-insensitive name; local IDs are preserved.\n-- Existing stock for matching names is replaced by this snapshot.\n-- Back up first and pause catalogue edits/checkouts during import.\n-- Pull the matching public/assets/games/shared images before importing.\n-- No account, order, cart, reservation or credential data is included.\n\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n\n";
foreach ($genres as $genre) {
    $code = $literal($genre['code']);
    $en = $literal($genre['name_en']);
    $fr = $literal($genre['name_fr']);
    $sql .= "INSERT INTO genres (code,name_en,name_fr) VALUES ($code,$en,$fr)\nON DUPLICATE KEY UPDATE name_en=VALUES(name_en),name_fr=VALUES(name_fr);\n\n";
}
$public = realpath(__DIR__ . '/../public');
$shared = __DIR__ . '/../public/assets/games/shared';
foreach ($games as $row) {
    $game = $row;
    unset($game['id']);
    if (!is_string($game['name'] ?? null) || trim($game['name']) === '') {
        throw new RuntimeException('Game name is missing');
    }
    if (isset($game['image']) && str_starts_with($game['image'], '/assets/uploads/games/')) {
        $image = realpath($public . $game['image']);
        $uploads = realpath($public . '/assets/uploads/games');
        if (
            !$image ||
            !$uploads ||
            !str_starts_with(strtolower($image), strtolower($uploads . DIRECTORY_SEPARATOR))
        ) {
            throw new RuntimeException('Game image is missing or outside uploads');
        }
        $info = getimagesize($image);
        $extension = $info
            ? [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][
                    $info[2]
                ] ?? null
            : null;
        if (!$extension) {
            throw new RuntimeException('Unsupported game image');
        }
        $name = hash_file('sha256', $image) . '.' . $extension;
        if (!is_dir($shared) && !mkdir($shared, 0755, true) && !is_dir($shared)) {
            throw new RuntimeException('Cannot create shared image folder');
        }
        if (!is_file($shared . '/' . $name) && !copy($image, $shared . '/' . $name)) {
            throw new RuntimeException('Cannot copy shared image');
        }
        $game['image'] = '/assets/games/shared/' . $name;
    }
    $name = $literal(mb_strtolower(trim($game['name']), 'UTF-8'));
    $values = array_replace(
        App\Model\GameRepository::DEFAULTS,
        array_intersect_key($game, App\Model\GameRepository::DEFAULTS),
    );
    $values['deleted'] = (int) $row['deleted'];
    $encoded = [];
    foreach ($values as $key => $value) {
        $encoded[$key] = is_int($value) ? (string) $value : $literal((string) $value);
    }
    $assignments = [];
    foreach ($encoded as $key => $value) {
        $assignments[] = "`$key`=$value";
    }
    $sql .= '-- Game: ' . str_replace(["\r", "\n"], ' ', $game['name']) . "\n";
    $sql .= "SET @tq_catalog_id = (SELECT id FROM games WHERE LOWER(TRIM(name)) = $name ORDER BY id LIMIT 1);\n";
    $sql .= 'UPDATE games SET ' . implode(',', $assignments) . " WHERE id=@tq_catalog_id;\n";
    $sql .=
        'INSERT INTO games (`' .
        implode('`,`', array_keys($encoded)) .
        '`) SELECT ' .
        implode(',', array_values($encoded)) .
        " WHERE @tq_catalog_id IS NULL;\n";
    $sql .= "SET @tq_catalog_id = COALESCE(@tq_catalog_id,LAST_INSERT_ID());\n";
    $sql .= "DELETE FROM game_locations WHERE game_id=@tq_catalog_id;\n";
    foreach ($game['locations'] as $location) {
        $sql .=
            'INSERT INTO game_locations (game_id,location_id) VALUES (@tq_catalog_id,' .
            (int) $location .
            ");\n";
    }
    $sql .= "\n";
}
$sql .= "COMMIT;\n";
$path = __DIR__ . '/../db/catalog.sql';
if (file_put_contents($path, $sql, LOCK_EX) === false) {
    throw new RuntimeException('Cannot write catalogue snapshot');
}
echo 'Exported ' .
    count($games) .
    ' games and ' .
    count($genres) .
    ' categories to db/catalog.sql. No private records exported.' .
    PHP_EOL;
