<?php
declare(strict_types=1);

require_once __DIR__ . '/report.php';

function build3SourceInfo(): array
{
    $root = dirname(__DIR__);
    $commit = null;
    $state = 'unknown';
    if (file_exists($root . '/.git') && function_exists('exec')) {
        $git = 'git -C ' . escapeshellarg($root);
        $head = exec("$git rev-parse HEAD", $output, $exitCode);
        if ($exitCode === 0) {
            $commit = $head;
            exec("$git status --porcelain", $changes, $exitCode);
            if ($exitCode === 0) {
                $state = $changes ? 'working tree changes' : 'clean';
            }
        }
    }

    // Save file hashes too, since a commit ID alone misses local edits.
    $files = [
        'public/index.php',
        'src/config.php',
        'config.example.php',
        'src/Controller/MemberApiController.php',
        'src/Model/MemberApiModel.php',
        'src/Controller/CatalogApiController.php',
        'src/Middleware/ApiPolicy.php',
        'src/Model/ReservationModel.php',
        'src/Model/AdminModel.php',
        'src/Model/LocationHours.php',
        'src/Model/LocationManager.php',
        'src/Model/LocationModel.php',
        'src/Controller/AdminController.php',
        'tests/location-hours.php',
        'tests/locations-http.php',
        'docs/openapi.yaml',
        'tests/build3.php',
        'tests/build3-http.php',
        'tests/build3-http-cases.php',
        'tests/build2-http.php',
        'tests/build3-evidence.php',
        'tests/report.php',
        'tests/php-command.php',
        'tests/build3-ownership-concurrency.php',
        'tests/build3-ownership-worker.php',
        'tests/build3-booking-concurrency.php',
        'tests/build3-booking-worker.php',
        'tests/build3-checkout-concurrency.php',
        'tests/build3-checkout-worker.php',
        'src/Model/OrderModel.php',
    ];
    $hashes = [];
    foreach ($files as $file) {
        $hashes[$file] = hash_file('sha256', $root . '/' . $file);
    }
    return [
        'sourceCommit' => $commit,
        'sourceState' => $state,
        'sourceFilesSha256' => $hashes,
    ];
}
