<?php
declare(strict_types=1);

// Bind results to uncommitted source contents as well as the base commit.
function build3SourceHashes(): array
{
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
        'docs/openapi.yaml',
        'tests/build3.php',
        'tests/build3-http.php',
        'tests/build3-http-cases.php',
        'tests/build2-http.php',
        'tests/build3-evidence.php',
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
        $hashes[$file] = hash_file('sha256', dirname(__DIR__) . '/' . $file);
    }
    return $hashes;
}
