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

// Run the same complete game workflow in every supported request format.
function formatTestXml(mixed $value, string $name = 'request'): string
{
    $type = is_array($value) ? (array_is_list($value) ? 'array' : 'object')
        : (is_int($value) ? 'integer' : (is_bool($value) ? 'boolean' : 'string'));
    $content = '';
    if (is_array($value)) {
        foreach ($value as $key => $child) {
            $content .= formatTestXml($child, is_int($key) ? 'item' : $key);
        }
    } else {
        $content = htmlspecialchars(is_bool($value) ? ($value ? 'true' : 'false') : (string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
    return '<'.$name.' type="'.$type.'">'.$content.'</'.$name.'>';
}
foreach (['application/json','application/xml','application/yaml'] as $mediaType) {
    $encode = static fn(array $value): string => match ($mediaType) {
        'application/xml' => formatTestXml($value),
        'application/yaml' => Symfony\Component\Yaml\Yaml::dump($value, 10, 2),
        default => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    };
    $formatPayload = ['name'=>'Format café & cards','genre'=>'family','priceCents'=>2500,'stock'=>3,'details'=>$details];
    $formatPayload['details']['description_fr'] = 'Cartes & café : été.';
    $formatPayload['details']['locations'] = [1,2];
    [$status,$created] = req2('POST','/api/v1/games',$encode($formatPayload),['Content-Type'=>$mediaType]);
    check2($status===201 && $created['priceCents']===2500 && $created['stock']===3, "$mediaType creates a game with typed values");
    $formatId=$created['id'];
    $stored=App\Model\GameModel::find($db,$formatId);
    check2($stored['description_fr']===$formatPayload['details']['description_fr'] && $stored['locations']===[1,2], "$mediaType preserves nested details, accents and location arrays");
    check2(req2('GET','/api/v1/games/'.$formatId)[1]===$created, "$mediaType creation has matching database readback");
    $formatPayload['name']='Edited format game';
    $formatPayload['priceCents']=2700;
    [$status,$edited]=req2('PUT','/api/v1/games/'.$formatId,$encode($formatPayload),['Content-Type'=>$mediaType]);
    check2($status===200 && $edited['name']==='Edited format game' && $edited['priceCents']===2700, "$mediaType PUT updates game details");
    [$status,$edited]=req2('PATCH','/api/v1/games/'.$formatId,$encode(['stock'=>8]),['Content-Type'=>$mediaType]);
    check2($status===200 && $edited['stock']===8 && $edited['priceCents']===2700, "$mediaType PATCH changes only stock");
    [$status,$deleted]=req2('DELETE','/api/v1/games/'.$formatId,null,['Accept'=>$mediaType]);
    check2($status===204 && ($deleted===null || $deleted===''), "$mediaType DELETE returns no content");
    check2(req2('GET','/api/v1/games/'.$formatId)[0]===404, "$mediaType removed game is no longer returned");
}

$report = ['testedAt' => date(DATE_ATOM), 'database' => 'isolated SQLite in memory',
    'passed' => count($checks) - $before, 'checks' => array_slice($checks, $before)];
file_put_contents(__DIR__ . '/../docs/responses/representations-current.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo 'Passed ' . $report['passed'] . " representation and validation checks.\n";
