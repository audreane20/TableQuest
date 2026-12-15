<?php
declare(strict_types=1);

$defaults = require __DIR__ . '/../config.example.php';
$localPath = __DIR__ . '/../config.local.php';
if (!is_file($localPath)) {
    return $defaults;
}

$overrides = require $localPath;
if (!is_array($overrides)) {
    throw new RuntimeException('config.local.php must return an array');
}

// Merge individual settings so changing one mail option keeps the other defaults.
return array_replace_recursive($defaults, $overrides);
