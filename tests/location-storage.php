<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';

use App\Model\LocationModel;

$checks = 0;
function checkLocationStorage(bool $ok): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException('Location storage check failed: ' . ($checks + 1));
    }
    $checks++;
}

// Try both versions of the locations table since older installs don't have a deleted column.
foreach ([false, true] as $deletedColumn) {
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE locations(id INTEGER PRIMARY KEY, name TEXT, area TEXT, address TEXT, patio INTEGER, accessible INTEGER'
        . ($deletedColumn ? ', deleted INTEGER DEFAULT 0' : '') . ')');
    $db->exec("INSERT INTO locations(id,name,area,address,patio,accessible) VALUES(7,'Existing cafe','Montreal','Original address',0,1)");
    $before = $db->query('SELECT * FROM locations')->fetchAll(PDO::FETCH_ASSOC);
    $location = LocationModel::find($db, 7);
    checkLocationStorage($location['name'] === 'Existing cafe' && $location['address'] === 'Original address');
    checkLocationStorage($location['patio'] === false && $location['accessible'] === true);
    checkLocationStorage(LocationModel::all($db)[7] === $location);
    checkLocationStorage(LocationModel::find($db, 999) === null);
    checkLocationStorage($before === $db->query('SELECT * FROM locations')->fetchAll(PDO::FETCH_ASSOC));
    if ($deletedColumn) {
        $db->exec('UPDATE locations SET deleted=1 WHERE id=7');
        checkLocationStorage(LocationModel::all($db) === [] && LocationModel::find($db, 7) === null);
    }
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE locations(id INTEGER PRIMARY KEY, data TEXT NOT NULL, deleted INTEGER DEFAULT 0)');
$id = LocationModel::save($db, null, ['name' => 'JSON cafe', 'patio' => true]);
checkLocationStorage(LocationModel::find($db, $id)['name'] === 'JSON cafe');
LocationModel::save($db, $id, ['name' => 'Updated cafe', 'patio' => false]);
checkLocationStorage(LocationModel::all($db)[$id]['patio'] === false);
LocationModel::remove($db, $id);
checkLocationStorage(LocationModel::all($db) === [] && LocationModel::find($db, $id) === null);
echo "$checks location storage checks passed.\n";
