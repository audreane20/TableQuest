<?php
declare(strict_types=1);

use App\Controller\OutingController;
use App\Model\Catalog;
use App\Model\Database;
use App\Service\Weather;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

// This local QA page lets us try a failed forecast without waiting for an actual outage.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET', true, 405);
    exit;
}

require __DIR__ . '/../vendor/autoload.php';
date_default_timezone_set('America/Toronto');

$database = Database::connect(['dsn' => 'sqlite::memory:', 'db_user' => null, 'db_password' => null]);
Catalog::seedLocations($database);
Catalog::useDatabase($database);

$weather = new class extends Weather {
    protected function fetch(string $url): string
    {
        throw new RuntimeException('Simulated weather provider outage.');
    }
};
$query = array_replace([
    'location' => '1',
    'date' => date('Y-m-d', strtotime('+1 day')),
    'time' => '18:00',
], $_GET);
$request = (new ServerRequestFactory())->createServerRequest('GET', '/qa-weather-outage.php')
    ->withQueryParams($query);
$response = (new OutingController($weather))->show($request, new Response());

http_response_code($response->getStatusCode());
header('Content-Type: ' . $response->getHeaderLine('Content-Type'));
header('Cache-Control: no-store');
echo (string) $response->getBody();
