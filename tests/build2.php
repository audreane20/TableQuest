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
$games = req2('GET', '/api/v1/games')[1];
check2(count($games) === 6 && array_is_list($games), 'The demo starts with six games');
check2(req2('GET', '/api/v1/games/1')[1] === $games[0], 'Game 1 matches the first game in the list');
[$status, $missing] = req2('GET', '/api/v1/games/999999');
check2($status === 404 && $missing === ['error' => 'Game not found'], 'A missing game returns the Build 1 error');
[$status, $missing] = req2('GET', '/api/v1/locations/999999');
check2($status === 404 && $missing === ['error' => 'Record not found.'], 'A missing café returns the location error');

$cafes = req2('GET', '/api/v1/locations?sort=name&limit=1')[1];
$nextCafe = req2('GET', $cafes['links']['next'])[1];
check2(
    count($cafes['data']) === 1 && $cafes['metadata']['total_items'] === 3 &&
    $nextCafe['metadata']['current_page'] === 2 &&
    strcasecmp($cafes['data'][0]['name'], $nextCafe['data'][0]['name']) < 0,
    'The next link shows the second café in alphabetical order',
);
$page = req2('GET', '/api/v1/games?name=a&sort=stock&direction=desc&limit=1&page=1')[1];
check2(count($page['data']) === 1, 'The first page contains one matching game');
check2(
    str_contains($page['links']['next'], 'name=a') &&
        str_contains($page['links']['next'], 'sort=stock'),
    'Next keeps the name filter and stock sort',
);
check2(
    req2('GET', $page['links']['next'])[1]['data'][0]['id'] !== $page['data'][0]['id'],
    'Page 2 shows a different game',
);
check2(req2('GET', '/api/v1/games?name=NO_MATCH')[1]['data'] === [], 'An unmatched name returns an empty list');
check2(req2('GET', '/api/v1/games?page=99999')[1]['data'] === [], 'A page past the end is empty');
check2(
    req2('GET', '/api/v1/games?page=3&limit=2')[1]['links']['next'] === null,
    'Last page has no next link',
);
foreach (
    ['page=0', 'limit=51', 'page[]=1', 'sort=data', 'direction=sideways', 'unknown=x', 'name[]=a']
    as $q
) {
    check2(req2('GET', '/api/v1/games?' . $q)[0] === 400, 'Invalid query rejected: ' . $q);
}
$payload = ['name' => 'Build 2 test', 'genre' => 'family', 'priceCents' => 1234, 'stock' => 2];
[$status, $created, $response] = req2('POST', '/api/v1/games', json_encode($payload));
$id = $created['id'];
check2(
    $status === 201 && $response->getHeaderLine('Location') === '/api/v1/games/' . $id,
    'Create returns 201 and Location',
);
check2(
    req2('GET', '/api/v1/games/' . $id)[1] === $created,
    'Created item reads back from database',
);
check2(
    req2('PATCH', '/api/v1/games/' . $id, '{"stock":5}')[1]['stock'] === 5,
    'Stock PATCH persists',
);
$payload['name'] = 'Edited build 2';
check2(
    req2('PUT', '/api/v1/games/' . $id, json_encode($payload))[1]['name'] === $payload['name'],
    'PUT changes record',
);
check2(
    req2('GET', '/api/v1/games/' . $id)[1]['name'] === $payload['name'],
    'Updated record reads back',
);
foreach (
    [
        ['{"stock":"5"}', [], 422],
        ['{bad', [], 400],
        ['[]', [], 400],
        ['{}', ['Content-Type' => 'text/plain'], 415],
        ['{}', [], 422],
    ]
    as [$body, $headers, $status]
) {
    check2(
        req2('POST', '/api/v1/games', $body, $headers)[0] === $status,
        'Invalid write returns ' . $status . ': ' . $body,
    );
}
check2(
    req2('PATCH', '/api/v1/games/' . $id, '{"stock":5}', ['X-CSRF-Token' => 'bad'])[0] === 403,
    'Bad CSRF denied',
);
check2(
    req2('POST', '/api/v1/games', json_encode($payload), [], app2(null))[0] === 401,
    'Anonymous write denied',
);
check2(
    req2('POST', '/api/v1/games', json_encode($payload), [], app2(['is_admin' => 0]))[0] === 403,
    'Customer write denied',
);
check2(req2('DELETE', '/api/v1/games/' . $id)[0] === 204, 'Delete returns 204');
check2(req2('GET', '/api/v1/games/' . $id)[0] === 404, 'Deleted item hidden');
check2(req2('DELETE', '/api/v1/games/' . $id)[0] === 204, 'Repeated delete is harmless');
$db->exec('UPDATE games SET stock=10 WHERE id IN (1,2)');
$tied = req2('GET', '/api/v1/games?name=a&sort=stock&limit=50')[1]['data'];
check2(
    array_column(array_filter($tied, fn($g) => $g['stock'] === 10), 'id') === [1, 2],
    'Equal sort values use unique ID tie-breaker',
);
function xml2(SimpleXMLElement $n): mixed
{
    $children = iterator_to_array($n->children(), false);
    return match ((string) $n['type']) {
        'null' => null,
        'integer' => (int) (string) $n,
        'number' => (float) (string) $n,
        'boolean' => (string) $n === 'true',
        'string' => (string) $n,
        'array' => array_map('xml2', $children),
        default => array_combine(
            array_map(fn($c) => $c->getName(), $children),
            array_map('xml2', $children),
        ),
    };
}
[$status, $xml, $response] = req2('GET', '/api/v1/games?page=1&limit=2', null, [
    'Accept' => 'application/xml',
]);
check2(
    $status === 200 &&
        xml2(simplexml_load_string($xml)) === req2('GET', '/api/v1/games?page=1&limit=2')[1],
    'XML and JSON match in values and types',
);
check2(
    $response->getHeaderLine('Vary') === 'Accept' &&
        $response->getHeaderLine('X-Request-ID') !== '',
    'Request ID and Vary headers present',
);
check2(
    req2('GET', '/api/v1/games', null, ['Accept' => 'text/csv'])[0] === 406,
    'Unsupported Accept returns 406',
);
check2(
    str_starts_with(
        req2('GET', '/api/v1/games', null, [
            'Accept' => 'application/json;q=0, */*;q=1',
        ])[2]->getHeaderLine('Content-Type'),
        'application/xml',
    ),
    'Specific q=0 overrides wildcard',
);
check2(
    str_starts_with(
        req2('GET', '/api/v1/games', null, [
            'Accept' => 'application/xml;q=0.9,application/json;q=0.5',
        ])[2]->getHeaderLine('Content-Type'),
        'application/xml',
    ),
    'Accept quality respected',
);
check2(req2('GET', '/api/v1/unknown')[0] === 404, 'Unknown API route gives safe 404');
[$status, $location] = req2(
    'POST',
    '/api/v1/locations',
    json_encode([
        'name' => 'Test location',
        'area' => 'Montreal',
        'address' => '123 Test Street',
        'patio' => true,
    ]),
);
check2($status === 201, 'Location create works');
$lid = $location['id'];
check2(req2('GET', '/api/v1/locations/' . $lid)[1] === $location, 'Location reads back');
check2(
    req2('PATCH', '/api/v1/locations/' . $lid, '{"patio":false}')[1]['patio'] === false,
    'Patio PATCH works',
);
check2(req2('DELETE', '/api/v1/locations/' . $lid)[0] === 204, 'Location deletion works');
$q = http_build_query([
    'location' => '1',
    'date' => date('Y-m-d', strtotime('+1 day')),
    'time' => '18:00',
]);
[$status, $outing] = req2('GET', '/api/v1/outing?' . $q);
check2(
    $status === 200 &&
        !$outing['degraded'] &&
        $outing['location']['name'] === 'Le Plateau' &&
        $outing['weather']['temperatureC'] === 12,
    'Composite merges database and external adapter',
);
$fake->fail = true;
[$status, $outing] = req2('GET', '/api/v1/outing?' . $q);
check2(
    $status === 200 &&
        $outing['degraded'] &&
        $outing['weather'] === null &&
        isset($outing['location']),
    'The café still appears with a warning when the forecast fails',
);
check2(req2('GET', '/api/v1/outing?location[]=1')[0] === 422, 'Invalid composite input rejected');
check2(Catalog::seedLocations($db) === 0, 'Seeding a second time leaves the cafés alone');
$db->exec('DELETE FROM games');
check2(req2('GET', '/api/v1/games')[1] === [], 'Original empty list stays []');
$report = [
    'testedAt' => date(DATE_ATOM),
    'php' => PHP_VERSION,
    'database' => 'isolated SQLite in memory',
    'mode' => 'Slim requests with a fixed weather response',
    'passed' => count($checks),
    'checks' => $checks,
];
saveTestReport('build2-current.json', $report);
echo 'Passed ' . count($checks) . " Build 2 checks.\n";
