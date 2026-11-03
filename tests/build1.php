<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
$base = $argv[1] ?? 'http://127.0.0.1:8086';
$empty = $argv[2] ?? 'http://127.0.0.1:8087';
$checks = 0;
function verify(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
}
function getJson(string $url, int $expected): array
{
    $context = stream_context_create([
        'http' => [
            'ignore_errors' => true,
            'timeout' => 10,
            'header' => "Accept: application/json\r\n",
        ],
    ]);
    $body = file_get_contents($url, false, $context);
    $headers = $http_response_header ?? [];
    preg_match('/HTTP\/\S+ (\d+)/', $headers[0] ?? '', $match);
    verify((int) ($match[1] ?? 0) === $expected, 'Unexpected HTTP status for ' . $url);
    verify(
        (bool) preg_grep('/^Content-Type: application\/json/i', $headers),
        'Missing JSON content type',
    );
    $json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    return [
        'url' => $url,
        'expectedStatus' => $expected,
        'actualStatus' => (int) $match[1],
        'contentType' => 'application/json',
        'body' => $json,
    ];
}
$db = new PDO('sqlite:' . __DIR__ . '/../var/build1/populated.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$before = $db->query('SELECT * FROM games ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
verify(App\Model\Catalog::seed($db) === 0, 'Seeding must preserve a nonempty database');
$item = getJson($base . '/api/v1/games/1', 200);
$missing = getJson($base . '/api/v1/games/999999', 404);
$list = getJson($base . '/api/v1/games', 200);
$emptyList = getJson($empty . '/api/v1/games', 200);
verify(count($list['body']) === 6, 'Expected six synthetic games');
verify($emptyList['body'] === [], 'Expected an empty array');
verify($missing['body'] === ['error' => 'Game not found'], 'Wrong missing-item response');
$row = $before[0];
$stored = $row;
verify($item['body'] === $list['body'][0], 'Item and list disagree');
verify(
    $item['body']['id'] === (int) $row['id'] &&
        $item['body']['name'] === $stored['name'] &&
        $item['body']['priceCents'] === $stored['price'],
    'Database and API disagree',
);
foreach ($list['body'] as $game) {
    verify(
        array_keys($game) === ['id', 'name', 'priceCents', 'genre', 'stock'],
        'Unexpected response fields',
    );
    verify(
        is_int($game['id']) &&
            is_string($game['name']) &&
            is_int($game['priceCents']) &&
            is_string($game['genre']) &&
            is_int($game['stock']),
        'Unexpected field types',
    );
}
// Change only the isolated fixture to prove both handlers read the database.
try {
    $changed = $stored;
    $changed['name'] = 'Database proof';
    $db->prepare('UPDATE games SET name=? WHERE id=1')->execute([$changed['name']]);
    verify(
        getJson($base . '/api/v1/games/1', 200)['body']['name'] === 'Database proof',
        'Item response is stale/hardcoded',
    );
    verify(
        getJson($base . '/api/v1/games', 200)['body'][0]['name'] === 'Database proof',
        'List response is stale/hardcoded',
    );
} finally {
    $db->prepare('UPDATE games SET name=? WHERE id=1')->execute([$row['name']]);
}
verify(
    $before === $db->query('SELECT * FROM games ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    'Fixture was not restored',
);
verify(
    getJson($base . '/api/v1/games', 200)['body'] === $list['body'],
    'Populated response changed after empty test',
);
$spec = json_decode(
    file_get_contents(__DIR__ . '/../docs/openapi.yaml'),
    true,
    512,
    JSON_THROW_ON_ERROR,
);
verify(
    isset($spec['paths']['/games']['get'], $spec['paths']['/games/{gameId}']['get']),
    'Missing documented GET routes',
);
verify(
    file_get_contents(__DIR__ . '/../docs/openapi.yaml') ===
        file_get_contents(__DIR__ . '/../openapi.yaml'),
    'OpenAPI copies differ',
);
$report = [
    'testedAt' => date(DATE_ATOM),
    'database' => 'isolated SQLite fixtures',
    'checks' => $checks,
    'databaseRow' => [
        'id' => (int) $row['id'],
        'name' => $stored['name'],
        'price' => $stored['price'],
    ],
    'fixtureRestored' => true,
    'results' => [$item, $missing, $list, $emptyList],
];
file_put_contents(
    __DIR__ . '/../docs/responses/build1-current.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
);
echo "Passed $checks Build 1 checks; actual responses saved in docs/responses/build1-current.json\n";
