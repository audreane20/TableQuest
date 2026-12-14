<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../src/config.php';
$db = App\Model\Database::connect($config);
echo App\Model\Catalog::seedLocations($db) .
    " synthetic locations inserted; existing locations preserved.\n";
echo "Existing games, users, orders and reservations preserved. No automatic game reseed.\n";
