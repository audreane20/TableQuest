<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$directory = __DIR__ . '/../var/build1';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
foreach (['populated', 'empty'] as $name) {
    $path = $directory . '/' . $name . '.sqlite';
    if (is_file($path)) {
        $legacy = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if (
            $legacy
                ->query("SELECT name FROM sqlite_master WHERE type='table' AND name='games'")
                ->fetchColumn()
        ) {
            App\Model\GameSchema::migrate($legacy);
        }
        App\Model\PayloadSchema::migrate($legacy);
        $legacy = null;
    }
    $db = App\Model\Database::connect([
        'dsn' => 'sqlite:' . $directory . '/' . $name . '.sqlite',
        'db_user' => null,
        'db_password' => null,
    ]);
    // Only the dedicated demonstration databases are reset, never the configured database.
    $db->exec('DELETE FROM games');
    App\Model\Catalog::seedLocations($db);
    if ($name === 'populated') {
        App\Model\Catalog::seed($db);
    }
    echo $name . ': ' . $db->query('SELECT COUNT(*) FROM games')->fetchColumn() . " games\n";
}
