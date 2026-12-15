<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
use App\Model\GameSchema;
use App\Model\GameModel;
$count = 0;
function verifyMigration(bool $condition, string $message): void
{
    global $count;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $count++;
}
$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec('PRAGMA foreign_keys=ON');
// Recreate the old games table where all the details were saved in one JSON field.
$db->exec(
    'CREATE TABLE games(id INTEGER PRIMARY KEY AUTOINCREMENT,data TEXT NOT NULL,deleted INTEGER NOT NULL DEFAULT 0)',
);
$db->exec(
    'CREATE TABLE order_items(order_id INTEGER,game_id INTEGER,name TEXT,unit_price INTEGER,quantity INTEGER,FOREIGN KEY(game_id) REFERENCES games(id))',
);
$game = [
    'name' => 'Jeu d’été',
    'price' => 997,
    'stock' => 5,
    'genre' => 'family',
    'age' => 7,
    'image' => '/assets/games/example.png',
    'locations' => [3, 1],
    'description_fr' => 'Échangez les cartes.',
];
$db->prepare('INSERT INTO games(id,data,deleted) VALUES (?,?,?)')->execute([
    7,
    json_encode($game, JSON_THROW_ON_ERROR),
    0,
]);
$db->prepare('INSERT INTO games(id,data,deleted) VALUES (?,?,?)')->execute([
    9,
    json_encode($game + ['publisher' => 'Old publisher'], JSON_THROW_ON_ERROR),
    1,
]);
$db->exec("INSERT INTO order_items VALUES (42,7,'Original receipt',997,2)");
verifyMigration(GameSchema::migrate($db) === 2, 'Both active and deleted games must migrate');
verifyMigration(!in_array('data', GameSchema::columns($db), true), 'JSON game column still exists');
$actual = GameModel::find($db, 7);
foreach ($game as $key => $value) {
    if ($key === 'locations') {
        sort($value);
    }
    verifyMigration($actual[$key] === $value, 'Changed field: ' . $key);
}
verifyMigration(GameModel::find($db, 9) === null, 'Soft-deleted game became visible');
verifyMigration(
    (int) $db->query('SELECT deleted FROM games WHERE id=9')->fetchColumn() === 1,
    'Deleted flag lost',
);
verifyMigration(
    $db->query('SELECT name FROM order_items')->fetchColumn() === 'Original receipt',
    'Receipt snapshot changed',
);
verifyMigration(
    (int) $db->query('SELECT game_id FROM order_items')->fetchColumn() === 7,
    'Receipt game ID changed',
);
verifyMigration(GameSchema::migrate($db) === 0, 'Migration must be repeatable');
$new = GameModel::save($db, null, $game);
verifyMigration($new > 9, 'Next ID must not collide with existing records');
$db2 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db2->exec('CREATE TABLE games(id INTEGER PRIMARY KEY,data TEXT,deleted INTEGER)');
$db2->exec("INSERT INTO games VALUES (1,'not JSON',0)");
try {
    GameSchema::migrate($db2);
    throw new RuntimeException('Invalid legacy JSON accepted');
} catch (JsonException) {
    verifyMigration(
        GameSchema::columns($db2) === ['id', 'data', 'deleted'],
        'Invalid legacy record changed the schema',
    );
}
echo "Passed $count game-column migration checks.\n";
