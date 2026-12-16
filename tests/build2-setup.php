<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/report.php';
use App\Controller\CatalogApiController;
use App\Model\Catalog;
use App\Model\Database;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
date_default_timezone_set('America/Toronto');
// Start with a fresh catalogue so the same filters give the same results on each run.
$db = Database::connect(['dsn' => 'sqlite::memory:', 'db_user' => null, 'db_password' => null]);
Catalog::seed($db);
Catalog::seedLocations($db);
Catalog::useDatabase($db);
$_SESSION = ['csrf' => 'synthetic-token'];
$checks = [];
function check2(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks[] = $message;
}
$fake = new class extends App\Service\Weather {
    public bool $fail = false;
    protected function request(array $coordinates, string $date): array
    {
        if ($this->fail) {
            throw new RuntimeException('Synthetic timeout');
        }
        return [
            'hourly' => [
                'time' => [$date . 'T18:00', $date . 'T19:00'],
                'temperature_2m' => [12, 10],
                'precipitation_probability' => [20, 25],
                'weather_code' => [3, 3],
            ],
        ];
    }
};
function app2(?array $user): Slim\App
{
    global $db, $fake;
    $app = AppFactory::create();
    $api = new CatalogApiController($db, $user);
    $app->get('/api/v1/games/{id:[0-9]+}/editor', [$api, 'editor']);
    $app->post('/api/v1/games/{id:[0-9]+}/image', [$api, 'image']);
    $app->get('/api/v1/client-session', [$api, 'session']);
    $app->get('/api/v1/{resource:games|locations}', [$api, 'index']);
    $app->post('/api/v1/{resource:games|locations}', [$api, 'update']);
    $app->map(['PUT', 'PATCH'], '/api/v1/{resource:games|locations}/{id:[0-9]+}', [$api, 'update']);
    $app->delete('/api/v1/{resource:games|locations}/{id:[0-9]+}', [$api, 'delete']);
    $app->get('/api/v1/{resource:games|locations}/{id:[0-9]+}', [$api, 'show']);
    $app->get('/api/v1/outing', [new App\Controller\OutingController($fake), 'show']);
    $app->addRoutingMiddleware();
    $app->add(new App\Middleware\ApiPolicy());
    return $app;
}
$app = app2(['is_admin' => 1]);
function req2(
    string $method,
    string $path,
    ?string $body = null,
    array $headers = [],
    ?Slim\App $target = null,
): array {
    global $app;
    $r = (new ServerRequestFactory())->createServerRequest($method, 'http://localhost' . $path);
    parse_str(parse_url($path, PHP_URL_QUERY) ?? '', $q);
    $r = $r
        ->withQueryParams($q)
        ->withHeader('Accept', 'application/json')
        ->withHeader('X-CSRF-Token', 'synthetic-token');
    if ($body !== null) {
        $r->getBody()->write($body);
        $r = $r->withHeader('Content-Type', 'application/json');
    }
    foreach ($headers as $k => $v) {
        $r = $r->withHeader($k, $v);
    }
    $res = ($target ?? $app)->handle($r);
    $raw = (string) $res->getBody();
    return [
        $res->getStatusCode(),
        $raw === ''
            ? null
            : (str_starts_with($res->getHeaderLine('Content-Type'), 'application/json')
                ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR)
                : $raw),
        $res,
    ];
}
