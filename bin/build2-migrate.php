<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config.example.php';
if (is_file(__DIR__ . '/../config.local.php')) {
    $local = require __DIR__ . '/../config.local.php';
    if (!is_array($local)) {
        throw new RuntimeException('config.local.php must return an array');
    }
    $config = array_replace_recursive($config, $local);
}
$db = App\Model\Database::connect($config);
echo App\Model\Catalog::seedLocations($db) .
    " synthetic locations inserted; existing locations preserved.\n";
echo "Existing games, users, orders and reservations preserved. No automatic game reseed.\n";
