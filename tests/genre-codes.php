<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$db = App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
App\Model\Catalog::useDatabase($db);
App\Model\Catalog::seed($db);
$count = 0;
function genreCheck(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $count++;
}
// Give a game an old category code and check that it still belongs to that category after migration.
$old = 'genre-' . str_repeat('a', 40);
$db->prepare('INSERT INTO genres VALUES(?,?,?)')->execute([
    $old,
    'Classic Card Games',
    'Jeux de cartes classiques',
]);
$db->prepare('UPDATE games SET genre=? WHERE id=1')->execute([$old]);
$before = App\Model\GameModel::find($db, 1);
$map = App\Model\GenreModel::migrate($db);
genreCheck($map[$old] === 'classic-card-games', 'Readable migration code');
$after = App\Model\GameModel::find($db, 1);
$expected = $before;
$expected['genre'] = 'classic-card-games';
genreCheck($after === $expected, 'Only genre may change');
genreCheck(
    App\Model\Catalog::genres()['classic-card-games']['name_fr'] === 'Jeux de cartes classiques',
    'French label preserved',
);
genreCheck(App\Model\GenreModel::migrate($db) === [], 'Migration repeatable');
genreCheck(
    App\Model\GenreModel::choose($db, 'CLASSIC CARD GAMES') === 'classic-card-games',
    'Repeat names reuse category',
);
genreCheck(
    App\Model\GenreModel::choose($db, 'Classic-Card-Games') === 'classic-card-games-2',
    'Distinct names do not overwrite colliding slugs',
);
genreCheck(App\Model\GenreModel::choose($db, 'Family') === 'family', 'Built-in category unchanged');
genreCheck(
    App\Model\GenreModel::choose($db, 'Cooperative Puzzles') === 'cooperative-puzzles',
    'Future categories readable',
);
$label = str_repeat('Long word ', 8);
genreCheck(strlen(App\Model\GenreModel::choose($db, $label)) <= 64, 'Code fits database and API');
echo "Passed $count readable-genre checks.\n";
