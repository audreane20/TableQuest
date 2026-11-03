<?php
declare(strict_types=1);
require __DIR__ . '/build2.php';

// Use the same in-memory database as Build 2; never load config.local.php.
App\Model\Catalog::seed($db);
$before = count($checks);
$json = req2('GET', '/api/v1/games')[1];
[$status, $yaml] = req2('GET', '/api/v1/games', null, ['Accept' => 'application/yaml']);
check2($status === 200 && Symfony\Component\Yaml\Yaml::parse($yaml) === $json,
    'YAML collection preserves JSON values and integer types');
foreach (['application/json', 'application/xml', 'application/yaml'] as $type) {
    $body = match ($type) {
        'application/json' => '{"stock":7}',
        'application/xml' => '<request type="object"><stock type="integer">7</stock></request>',
        'application/yaml' => "stock: 7\n",
    };
    $result = req2('PATCH', '/api/v1/games/1', $body, ['Content-Type' => $type]);
    check2($result[0] === 200 && $result[1]['stock'] === 7, "$type input persists stock");
}
foreach ([
    ['application/xml', '<request type="object"><stock type="string">7</stock></request>', 422],
    ['application/yaml', 'stock: "7"', 422],
    ['application/xml', '<request>', 400],
    ['application/xml', '<!DOCTYPE request [<!ENTITY secret SYSTEM "file:///not-read">]><request type="object"/>', 400],
    ['application/xml', '<request type="object"><stock type="integer">1</stock><stock type="integer">2</stock></request>', 400],
    ['application/yaml', 'stock: [', 400],
    ['application/yaml', "first: &value [1]\nstock: *value", 400],
    ['application/yaml', '- 7', 400],
    ['application/json', str_repeat(' ', 65537), 413],
    ['application/json', '{"stock":100001}', 422],
] as [$type, $body, $expected]) {
    check2(req2('PATCH', '/api/v1/games/1', $body, ['Content-Type' => $type])[0] === $expected,
        "$type rejects invalid input with $expected: " . substr($body, 0, 45));
}
$original = App\Model\GameModel::find($db, 1);
$details = array_intersect_key($original, array_flip(['players', 'duration', 'publisher',
    'languages', 'age', 'locations', 'description_en', 'description_fr', 'contents_en', 'contents_fr']));
$payload = ['name' => 'Format test', 'genre' => 'family', 'priceCents' => 10000000,
    'stock' => 100000, 'details' => $details];
check2(req2('POST', '/api/v1/games', json_encode($payload))[0] === 201,
    'Full editor accepts the shared upper price and stock limits');
$payload['stock']++;
$result = req2('POST', '/api/v1/games', json_encode($payload));
check2($result[0] === 422 && isset($result[1]['details']['stock']),
    'Full editor identifies stock above the shared limit');
$payload['stock'] = 1;
$payload['details']['description_en'] = '';
$result = req2('POST', '/api/v1/games', json_encode($payload));
check2($result[0] === 422 && isset($result[1]['details']['description_en']),
    'Full editor identifies an empty required description');
$payload['details'] = $details;
unset($payload['details']['age']);
$result = req2('POST', '/api/v1/games', json_encode($payload));
check2($result[0] === 422 && isset($result[1]['details']['age']), 'Missing rich detail is named');

// Check booleans and null as well as the simple game fields.
$query = http_build_query(['location' => '1', 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '18:00']);
$fake->fail = true;
$expected = req2('GET', '/api/v1/outing?' . $query)[1];
$yaml = req2('GET', '/api/v1/outing?' . $query, null, ['Accept' => 'application/yaml'])[1];
check2(Symfony\Component\Yaml\Yaml::parse($yaml) === $expected,
    'YAML degraded composite preserves boolean and null values');
check2(req2('GET', '/api/v1/games?name=nomatchinggame', null,
    ['Accept' => 'application/yaml'])[0] === 200, 'Empty filtered collection supports YAML');
check2(req2('PATCH', '/api/v1/locations/1', "patio: false\n",
    ['Content-Type' => 'application/yaml'])[1]['patio'] === false, 'YAML preserves false patio');
$xml = '<request type="object"><patio type="boolean">true</patio></request>';
check2(req2('PATCH', '/api/v1/locations/1', $xml,
    ['Content-Type' => 'application/xml'])[1]['patio'] === true, 'XML preserves true patio');
$report = ['testedAt' => date(DATE_ATOM), 'database' => 'isolated SQLite in memory',
    'passed' => count($checks) - $before, 'checks' => array_slice($checks, $before)];
file_put_contents(__DIR__ . '/../docs/responses/representations-current.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo 'Passed ' . $report['passed'] . " representation and validation checks.\n";
