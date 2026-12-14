<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../src/config.php';
$db = App\Model\Database::connect($config);
echo App\Model\Catalog::seed($db) . " synthetic games inserted (nonempty tables are preserved).\n";
