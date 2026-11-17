<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/build3-evidence.php';
require_once __DIR__ . '/build3-ownership-concurrency.php';
require_once __DIR__ . '/build3-booking-concurrency.php';
require_once __DIR__ . '/build3-checkout-concurrency.php';
use App\Model\{Database, Catalog, UserModel};
use App\Controller\MemberApiController;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;
date_default_timezone_set('America/Toronto');
$mysql = in_array('--mysql', $argv, true);
$testDatabase = null;
if ($mysql) {
    // Never select or reset the configured application database.
    $config = array_replace(require __DIR__ . '/../config.example.php', is_file(__DIR__ . '/../config.local.php') ? require __DIR__ . '/../config.local.php' : []);
    $dsn = preg_replace('/;dbname=[^;]*/i', '', $config['dsn']);
    if (!str_starts_with($dsn, 'mysql:')) { throw new RuntimeException('MySQL configuration required.'); }
    try {
        $setup = new PDO($dsn, $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (Throwable) {
        fwrite(STDERR, "MySQL connection unavailable; no MySQL tests performed.\n");
        exit(2);
    }
    $testDatabase = 'tq_build3_test_' . bin2hex(random_bytes(6));
    $setup->exec("CREATE DATABASE `$testDatabase` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $setup->exec("USE `$testDatabase`");
    $schema = file_get_contents(__DIR__ . '/../db/tablequest-phpmyadmin.sql');
    $schema = preg_replace('/^\s*(?:CREATE DATABASE\b[^;]*|USE\s+\w+)\s*;\s*$/mi', '', $schema);
    if (preg_match('/\b(?:USE|DROP|TRUNCATE)\s/i', $schema)) { throw new RuntimeException('Unsafe fixture schema.'); }
    $setup->exec($schema);
    $db = Database::connect(['dsn' => $dsn . ';dbname=' . $testDatabase, 'db_user' => $config['db_user'], 'db_password' => $config['db_password']]);
    // Keep the synthetic schema for SQL/peer inspection. No DROP or reset command is used.
} else {
    $db = Database::connect(['dsn' => 'sqlite::memory:', 'db_user' => null, 'db_password' => null]);
}
Catalog::seed($db);
Catalog::seedLocations($db);
Catalog::useDatabase($db);
$users = new UserModel($db);
$alice = $users->register('Synthetic Alice', 'alice@example.test', 'SyntheticPassword123', 'SyntheticPassword123');
$bob = $users->register('Synthetic Bob', 'bob@example.test', 'SyntheticPassword123', 'SyntheticPassword123');
$_SESSION = ['csrf' => 'synthetic-csrf'];
$checks = [];
function b3(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks[] = $message;
}
function memberApp(?array $user): Slim\App {
    global $db;
    $app = AppFactory::create();
    $api = new MemberApiController($db, $user);
    $app->get('/api/v1/locations/{id:[0-9]+}/games', [new App\Controller\CatalogApiController($db, $user), 'locationGames']);
    $app->get('/api/v1/session', [$api, 'handle']);
    $app->map(['GET', 'PUT'], '/api/v1/{resource:cart}', [$api, 'handle']);
    $app->map(['GET', 'POST'], '/api/v1/{resource:reservations|orders}', [$api, 'handle']);
    $app->map(['GET', 'PUT', 'DELETE'], '/api/v1/{resource:reservations}/{id:[0-9]+}', [$api, 'handle']);
    $app->post('/api/v1/{resource:orders}/{mode:quote}', [$api, 'handle']);
    $app->get('/api/v1/{resource:orders}/{id:TQ-[A-F0-9]+}', [$api, 'handle']);
    $app->get('/api/v1/empty-object', function ($r, $s) { $s->getBody()->write('{}'); return $s->withHeader('Content-Type', 'application/json'); });
    $app->options('/api/v1/cart', fn($r, $s) => $s->withStatus(200));
    $app->addRoutingMiddleware();
    $app->add(new App\Middleware\ApiPolicy());
    return $app;
}
function xmlValue(string $name, mixed $value): string {
    $type = is_object($value) ? 'object' : (is_array($value) ? (array_is_list($value) ? 'array' : 'object') : (is_int($value) ? 'integer' : (is_bool($value) ? 'boolean' : ($value === null ? 'null' : 'string'))));
    $text = '';
    if (is_array($value) || is_object($value)) {
        foreach ($value as $key => $child) { $text .= xmlValue(is_int($key) ? 'item' : $key, $child); }
    } elseif ($value !== null) {
        $text = htmlspecialchars(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
    return '<' . $name . ' type="' . $type . '">' . $text . '</' . $name . '>';
}
function readXml(SimpleXMLElement $node): mixed {
    $type = (string) $node['type'];
    if ($type === 'array' || $type === 'object') {
        $value = [];
        foreach ($node->children() as $key => $child) {
            if ($type === 'array') { $value[] = readXml($child); } else { $value[$key] = readXml($child); }
        }
        return $value;
    }
    return match($type) { 'integer' => (int) (string) $node, 'number' => (float) (string) $node, 'boolean' => (string) $node === 'true', 'null' => null, default => (string) $node };
}
function contract3(mixed $value, array $schema, string $path = 'response'): void {
    global $contract;
    if (isset($schema['$ref'])) { $schema = $contract['components']['schemas'][basename($schema['$ref'])]; }
    if ($value === null && ($schema['nullable'] ?? false)) { return; }
    if (isset($schema['oneOf'])) {
        $matches = 0;
        foreach ($schema['oneOf'] as $choice) {
            try { contract3($value, $choice, $path); $matches++; } catch (RuntimeException) {}
        }
        if ($matches !== 1) { throw new RuntimeException("OpenAPI oneOf mismatch at $path"); }
        return;
    }
    $valid = match($schema['type'] ?? '') { 'object' => is_array($value), 'array' => is_array($value) && array_is_list($value), 'integer' => is_int($value), 'string' => is_string($value), 'boolean' => is_bool($value), 'number' => is_int($value) || is_float($value), default => true };
    if (!$valid) { throw new RuntimeException("OpenAPI type mismatch at $path"); }
    if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) { throw new RuntimeException("OpenAPI enum mismatch at $path"); }
    if (isset($schema['pattern']) && !preg_match('~' . $schema['pattern'] . '~D', $value)) { throw new RuntimeException("OpenAPI pattern mismatch at $path"); }
    if (($schema['type'] ?? '') === 'object') {
        foreach ($schema['required'] ?? [] as $key) { if (!array_key_exists($key, $value)) { throw new RuntimeException("OpenAPI missing $path.$key"); } }
        foreach ($value as $key => $child) {
            if (isset($schema['properties'][$key])) { contract3($child, $schema['properties'][$key], "$path.$key"); }
            elseif (($schema['additionalProperties'] ?? true) === false) { throw new RuntimeException("OpenAPI unknown $path.$key"); }
        }
    }
    if (($schema['type'] ?? '') === 'array') { foreach ($value as $key => $child) { contract3($child, $schema['items'], "$path.$key"); } }
}
$contract = json_decode(file_get_contents(__DIR__ . '/../docs/openapi.yaml'), true, 512, JSON_THROW_ON_ERROR);
$contractMessages = 0;
function call3(Slim\App $app, string $method, string $path, mixed $input = null, string $in = 'application/json', string $out = 'application/json', string $csrf = 'synthetic-csrf', ?Closure $onBodyRead = null): array {
    $r = (new ServerRequestFactory())->createServerRequest($method, 'http://localhost' . $path)->withHeader('Accept', $out)->withHeader('Content-Type', $in)->withHeader('X-CSRF-Token', $csrf);
    parse_str(parse_url($path, PHP_URL_QUERY) ?? '', $query);
    $r = $r->withQueryParams($query);
    if ($input !== null) {
        $raw = is_string($input) ? $input : match($in) { 'application/xml' => xmlValue('request', (object) $input), 'application/yaml' => Yaml::dump((object) $input, 20, 2, Yaml::DUMP_OBJECT_AS_MAP), default => json_encode($input, JSON_THROW_ON_ERROR) };
        $r->getBody()->write($raw);
        if ($onBodyRead !== null) {
            // Deterministic test-only scheduling point before the writer transaction.
            $resource = fopen('php://memory', 'r+');
            fwrite($resource, $raw);
            $r = $r->withBody(new class($resource, $onBodyRead) extends Slim\Psr7\Stream {
                public function __construct($resource, private ?Closure $callback) {
                    parent::__construct($resource);
                }
                public function rewind(): void {
                    $callback = $this->callback;
                    $this->callback = null;
                    if ($callback !== null) { $callback(); }
                    parent::rewind();
                }
            });
        }
    }
    $s = $app->handle($r);
    $raw = (string) $s->getBody();
    $data = $raw === '' ? null : match(explode(';', $s->getHeaderLine('Content-Type'))[0]) { 'application/xml' => readXml(simplexml_load_string($raw)), 'application/yaml' => Yaml::parse($raw), default => json_decode($raw, true, 32, JSON_THROW_ON_ERROR) };
    global $contract, $contractMessages;
    $route = parse_url($path, PHP_URL_PATH);
    $route = substr($route, strlen('/api/v1'));
    $route = preg_replace('~/locations/[0-9]+/games$~', '/locations/{id}/games', $route);
    $route = preg_replace('~/reservations/[0-9]+$~', '/reservations/{id}', $route);
    $route = preg_replace('~/orders/TQ-[A-F0-9]+$~', '/orders/{confirmation}', $route);
    $op = $contract['paths'][$route][$method === 'HEAD' ? 'get' : strtolower($method)] ?? null;
    if ($op) {
        $documented = $op['responses'][(string) $s->getStatusCode()] ?? null;
        if (isset($documented['$ref'])) { $documented = $contract['components']['responses'][basename($documented['$ref'])]; }
        if (!$documented) { throw new RuntimeException('Undocumented status for ' . $route); }
        if ($s->getStatusCode() === 204 || $method === 'HEAD') {
            if ($raw !== '') { throw new RuntimeException('204 and HEAD must be empty'); }
        } else {
            // XML is checked against its typed envelope and the same semantic schema as JSON/YAML.
            contract3($data, $documented['content']['application/json']['schema']);
            if (!str_starts_with($s->getHeaderLine('Content-Type'), $out === 'text/plain' ? 'application/json' : (str_contains($out, ';q=') ? 'application/xml' : $out))) { throw new RuntimeException('Unexpected negotiated Content-Type'); }
        }
        if (!$s->hasHeader('X-Request-ID') || $s->getHeaderLine('Vary') !== 'Accept' || $s->getHeaderLine('Cache-Control') !== 'no-store') { throw new RuntimeException('Missing policy headers'); }
        $contractMessages++;
    }
    return [$s->getStatusCode(), $data, $s, $raw];
}
$app = memberApp($alice);
$other = memberApp($bob);
$guest = memberApp(null);
$log = tempnam(sys_get_temp_dir(), 'tq-b3-log-');
$oldLog = ini_set('error_log', $log);
try {
    b3(call3($guest, 'GET', '/api/v1/session')[0] === 401, 'Missing identity gets 401');
    b3($users->authenticate('alice@example.test', 'incorrect') === null, 'Invalid password does not authenticate');
    $hash = $db->query("SELECT password_hash FROM users WHERE email='alice@example.test'")->fetchColumn();
    b3(password_verify('SyntheticPassword123', $hash) && $hash !== 'SyntheticPassword123', 'Stored password is a verifiable hash');
    b3(call3(memberApp(array_replace($alice, ['blocked' => 1])), 'GET', '/api/v1/session')[0] === 401, 'Blocked member gets 401');
    b3(call3($app, 'PUT', '/api/v1/cart', ['game_id' => 1, 'quantity' => 1], csrf: '')[0] === 403, 'Missing CSRF gets 403');
    b3(call3($app, 'PUT', '/api/v1/cart', ['game_id' => 1, 'quantity' => 1], csrf: 'incorrect')[0] === 403, 'Invalid CSRF gets 403');
    b3(call3($app, 'GET', '/api/v1/session')[1]['role'] === 'customer', 'Customer role comes from server identity');
    $booking = ['location_id' => 1, 'seating' => 'indoor', 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '18:00', 'guests' => 2, 'name' => 'Synthetic Alice', 'email' => 'alice@example.test', 'phone' => '5145550100', 'requests' => 'Café & cards'];
    foreach (App\Service\Representation::TYPES as $in) {
        foreach (App\Service\Representation::TYPES as $out) {
            $label = "$in -> $out";
            [$status, $row, $response] = call3($app, 'POST', '/api/v1/reservations', $booking, $in, $out);
            b3($status === 201 && $row['guests'] === 2 && !isset($row['owner_token']) && $response->hasHeader('Location'), "$label reservation create typed and private");
            $id = $row['id'];
            b3(call3($other, 'GET', '/api/v1/reservations/' . $id, out: $out)[0] === 404, "$label cross-user read denied");
            b3(call3($other, 'PUT', '/api/v1/reservations/' . $id, $booking, $in, $out)[0] === 404, "$label cross-user update denied");
            b3(call3($other, 'DELETE', '/api/v1/reservations/' . $id, out: $out)[0] === 404, "$label cross-user cancel denied");
            b3(call3($other, 'GET', '/api/v1/reservations')[1]['metadata']['total_items'] === 0, "$label collection excludes other user");
            [$status, $edited] = call3($app, 'PUT', '/api/v1/reservations/' . $id, array_replace($booking, ['guests' => 3]), $in, $out);
            b3($status === 200 && $edited['guests'] === 3, "$label reservation PUT updates");
            $sql = $db->prepare('SELECT guests FROM reservations WHERE id=?'); $sql->execute([$id]);
            b3((int) $sql->fetchColumn() === 3, "$label SQL confirms reservation update");
            b3(call3($app, 'PUT', '/api/v1/reservations/' . $id, $booking + ['user_id' => $bob['id']], $in, $out)[0] === 422, "$label ownership injection rejected");
            b3(call3($app, 'DELETE', '/api/v1/reservations/' . $id, out: $out)[0] === 204, "$label cancellation empty 204");
            $sql = $db->prepare('SELECT COUNT(*) FROM reservation_slots WHERE reservation_id=?'); $sql->execute([$id]);
            b3((int) $sql->fetchColumn() === 0 && call3($app, 'GET', '/api/v1/reservations/' . $id)[1]['status'] === 'Cancelled', "$label SQL confirms released slot and retained history");
            b3(call3($app, 'PUT', '/api/v1/reservations/' . $id, $booking, $in, $out)[0] === 409, "$label cannot resurrect cancellation");
            b3(call3($app, 'PUT', '/api/v1/cart', ['game_id' => 1, 'quantity' => 1], $in, $out)[0] === 200, "$label cart update");
            $address = ['name' => 'Synthetic Alice', 'email' => 'alice@example.test', 'phone' => '5145550100', 'address' => '123 Test Street', 'city' => 'Montreal', 'province' => 'QC', 'postal' => 'H2X 1Y4', 'billing_same' => '1', 'method' => 'pickup'];
            [$status, $quote] = call3($app, 'POST', '/api/v1/orders/quote', $address, $in, $out);
            b3($status === 200 && isset($quote['token']), "$label reviewed order quote");
            $before = (int) $db->query('SELECT stock FROM games WHERE id=1')->fetchColumn();
            [$status, $order] = call3($app, 'POST', '/api/v1/orders', ['token' => $quote['token']], $in, $out);
            b3($status === 201 && isset($order['confirmation']), "$label order creation");
            $code = $order['confirmation'];
            b3(call3($app, 'POST', '/api/v1/orders', ['token' => $quote['token']], $in, $out)[1] === $order, "$label duplicate order retry returns same confirmation");
            b3((int) $db->query('SELECT stock FROM games WHERE id=1')->fetchColumn() === $before - 1, "$label duplicate retry decrements SQL stock once");
            b3(call3($other, 'GET', '/api/v1/orders/' . $code, out: $out)[0] === 404, "$label cross-user order denied");
            $read = call3($app, 'GET', '/api/v1/orders/' . $code, out: $out);
            b3($read[0] === 200 && !isset($read[1]['checkout_token']), "$label owned order omits private retry token");
        }
    }
    foreach ([['application/json','{',400], ['application/xml','<!DOCTYPE request><request type="object"/>',400], ['application/yaml','value: [',400], ['text/plain','x',415], ['application/json',str_repeat(' ',65537),413]] as [$in,$body,$expected]) {
        b3(call3($app, 'POST', '/api/v1/reservations', $body, $in)[0] === $expected, "$in malformed/unsupported/bounded input returns $expected");
    }
    foreach (['?page=0','?limit=51','?status=Unknown','?date=2026-02-30','?date=2026-11-15%00','?date=2026-11-15suffix','?date=','?page[]=1','?user_id=1'] as $query) {
        b3(call3($app, 'GET', '/api/v1/reservations' . $query)[0] === 400, "Invalid collection $query rejected");
    }
    b3(call3($app, 'GET', '/api/v1/reservations?page=999')[1]['data'] === [], 'Page beyond end returns empty array');
    b3(call3($app, 'GET', '/api/v1/reservations?status=Cancelled&limit=2')[1]['metadata']['total_items'] === 9, 'Collection counts filtered owned rows');
    b3(call3($app, 'GET', '/api/v1/cart', out: 'text/plain')[0] === 406, 'Unsupported response type gets 406');
    b3(call3($app, 'GET', '/api/v1/cart', out: 'application/json;q=0, application/*;q=0.5')[2]->getHeaderLine('Content-Type') === 'application/xml; charset=UTF-8', 'Specific q=0 excludes JSON wildcard match');
    $xml = call3($app, 'GET', '/api/v1/empty-object', out: 'application/xml')[3];
    b3(str_contains($xml, '<response type="object"></response>'), 'XML preserves empty object');
    foreach (App\Service\Representation::TYPES as $out) {
        b3(call3($app, 'OPTIONS', '/api/v1/cart', out: $out)[3] === '', "$out empty OPTIONS does not encode JSON");
    }
    $beforeRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
    $beforeSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
    foreach (App\Service\Representation::TYPES as $media) {
        foreach (['', '2026-02-30', '2026-11-15suffix'] as $badDate) {
            foreach (['POST', 'PUT'] as $method) {
                $path = '/api/v1/reservations' . ($method === 'PUT' ? '/' . $id : '');
                b3(call3($app, $method, $path, array_replace($booking, ['date' => $badDate]), $media, $media)[0] === 422, "$media $method malformed date returns structured 422");
            }
        }
        if ($media !== 'application/xml') {
            foreach (['POST', 'PUT'] as $method) {
                $path = '/api/v1/reservations' . ($method === 'PUT' ? '/' . $id : '');
                b3(call3($app, $method, $path, array_replace($booking, ['date' => "2026-11-15\0"]), $media, $media)[0] === 422, "$media $method NUL date returns 422 rather than 500");
            }
        }
        foreach (['/api/v1/session', '/api/v1/cart', '/api/v1/reservations', '/api/v1/reservations/' . $id, '/api/v1/orders', '/api/v1/orders/' . $code] as $path) {
            $get = call3($app, 'GET', $path, out: $media);
            $head = call3($app, 'HEAD', $path, out: $media, csrf: '');
            b3($head[0] === $get[0] && $head[3] === '' && $head[2]->getHeaderLine('Content-Type') === $get[2]->getHeaderLine('Content-Type'), "$media HEAD $path matches GET status/type without CSRF or body");
        }
        $head = call3($guest, 'HEAD', '/api/v1/session', out: $media, csrf: '');
        b3($head[0] === 401 && $head[3] === '', "$media unauthenticated HEAD remains bodyless 401");
        $head = call3($other, 'HEAD', '/api/v1/orders/' . $code, out: $media, csrf: '');
        b3($head[0] === 404 && $head[3] === '', "$media cross-user HEAD remains bodyless 404");
    }
    b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $beforeRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $beforeSlots, 'Malformed dates and HEAD leave reservation rows and slots unchanged');
    $sampleResponse = call3($app, 'GET', '/api/v1/orders/TQ-DEADBEEF?secret=PRIVATE_QUERY', out: 'application/json');
    $logs = file_get_contents($log);
    b3(!str_contains($logs, 'PRIVATE_QUERY') && !str_contains($logs, 'DEADBEEF') && !str_contains($logs, 'synthetic-csrf') && !str_contains($logs, 'alice@example.test') && !str_contains($logs, 'SyntheticPassword123'), 'Request logs omit path identifiers, query values, credentials and bodies');
    b3(str_contains($logs, 'request_id') && str_contains($logs, 'duration_ms'), 'Safe request logs retain request IDs and timing');
    $safeLogSample = null;
    foreach (preg_split('/\R/', trim($logs)) as $line) {
        // PHP's file logger may prepend a timestamp; parse only the JSON record.
        $start = strpos($line, '{');
        if ($start === false) { continue; }
        $record = json_decode(substr($line, $start), true, 16);
        if (is_array($record) && ($record['request_id'] ?? '') === $sampleResponse[2]->getHeaderLine('X-Request-ID')) {
            $safeLogSample = $record;
        }
    }
    b3(is_array($safeLogSample) && array_keys($safeLogSample) === ['request_id', 'method', 'path', 'status', 'duration_ms'], 'safeLogSample is a parsed request record with only allowlisted fields');
    b3($safeLogSample['path'] === '/api/v1/[redacted]' && $safeLogSample['method'] === 'GET' && $sampleResponse[0] === 400 && $safeLogSample['status'] === $sampleResponse[0] && is_numeric($safeLogSample['duration_ms']), 'safeLogSample contains the actual redacted path and verified response status');
    foreach (App\Service\Representation::TYPES as $out) {
        $read = call3($guest, 'GET', '/api/v1/locations/1/games', out: $out);
        b3($read[0] === 200 && count($read[1]) > 0 && is_int($read[1][0]['priceCents']), "$out public location membership returns typed games");
        b3(call3($guest, 'GET', '/api/v1/locations/999999/games', out: $out)[0] === 404, "$out missing location membership gets 404");
    }
    b3(call3($guest, 'GET', '/api/v1/locations/1/games?user_id=1')[0] === 400, 'Membership endpoint rejects unknown query controls');
    // Fill the actual scarce slots, then prove rejected writes leave both tables unchanged.
    $booking['time'] = '16:00';
    $occupied = [];
    for ($i = 0; $i < 5; $i++) { $occupied[] = call3($app, 'POST', '/api/v1/reservations', $booking)[1]['id']; }
    $beforeRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
    $beforeSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
    foreach (App\Service\Representation::TYPES as $out) {
        b3(call3($app, 'POST', '/api/v1/reservations', $booking, out: $out)[0] === 409, "$out capacity conflict is structured");
        b3(call3($app, 'POST', '/api/v1/reservations', array_replace($booking, ['guests' => '2']), out: $out)[0] === 422, "$out strict validation is structured");
    }
    b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $beforeRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $beforeSlots, 'Rejected over-capacity and invalid mutations leave SQL rows unchanged');
    $booking['time'] = '18:00';
    $move = call3($app, 'POST', '/api/v1/reservations', $booking)[1]['id'];
    $beforeRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
    $beforeSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
    $booking['time'] = '16:00';
    b3(call3($app, 'PUT', '/api/v1/reservations/' . $move, $booking)[0] === 409, 'Moving reservation into full slot returns 409');
    b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $beforeRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $beforeSlots, 'Failed reservation move rolls back original slot and row');
    $guard = new App\Model\MemberApiModel($db);
    $beforeRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
    $beforeSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
    try {
        $guard->replaceReservation($move, $bob['owner_token'], $booking);
        throw new RuntimeException('Expected transactional ownership rejection');
    } catch (InvalidArgumentException $e) {
        b3($e->getMessage() === 'not_found', 'Transactional reservation writer independently rejects another owner');
    }
    b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $beforeRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $beforeSlots, 'Transactional ownership rejection preserves rows and capacity');
    // Reproduce reassignment between a stale ownership observation and PUT's write.
    b3($guard->reservation($move, $alice['owner_token']) !== null, 'Race fixture starts with Alice owning the reservation');
    $reassignedRows = $reassignedSlots = null;
    $reassigned = false;
    // MariaDB uses an independently committed connection; SQLite uses its in-memory connection.
    $reassignDb = $mysql ? $setup : $db;
    $raceInput = array_replace($booking, ['time' => '20:00', 'guests' => 4]);
    $race = call3($app, 'PUT', '/api/v1/reservations/' . $move, $raceInput,
        onBodyRead: function () use ($db, $reassignDb, $move, $alice, $bob, &$reassigned, &$reassignedRows, &$reassignedSlots): void {
            if ($db->inTransaction()) { throw new RuntimeException('Reassignment must precede the PUT transaction'); }
            $q = $reassignDb->prepare('UPDATE reservations SET owner_token=? WHERE id=? AND owner_token=?');
            $q->execute([$bob['owner_token'], $move, $alice['owner_token']]);
            $reassigned = $q->rowCount() === 1;
            $reassignedRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
            $reassignedSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
        });
    b3($reassigned, 'Ownership reassignment commits before reservation PUT transaction');
    b3($race[0] === 404, 'PUT rejects stale owner after reassignment instead of editing by ID');
    b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $reassignedRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $reassignedSlots, 'Stale-owner PUT preserves reassigned row and reservation slots exactly');
    b3($guard->reservation($move, $bob['owner_token']) !== null && $guard->reservation($move, $alice['owner_token']) === null, 'Reassignment remains owned exclusively by the new owner');
    b3(call3($other, 'PUT', '/api/v1/reservations/' . $move, $raceInput)[0] === 200, 'New owner can update after stale-owner denial');
    if ($mysql) {
        // Explicit fault injection, not simultaneous writers: distinguish each SQL failure.
        foreach ([
            ['BEFORE UPDATE ON reservations', 1062, 500, 'Unrelated duplicate constraint is not capacity'],
            ['BEFORE INSERT ON reservation_slots', 1452, 500, 'Slot foreign-key failure is not capacity'],
            ['BEFORE INSERT ON reservation_slots', 1062, 409, 'Duplicate slot claim maps to capacity conflict'],
            ['BEFORE UPDATE ON reservations', 1213, 500, 'Injected deadlock error is not capacity'],
        ] as [$event, $errno, $expected, $label]) {
            $beforeRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
            $beforeSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
            $state = $errno === 1213 ? '40001' : '23000';
            $db->exec("CREATE TRIGGER build3_reservation_failure $event FOR EACH ROW SIGNAL SQLSTATE '$state' SET MYSQL_ERRNO=$errno, MESSAGE_TEXT='Synthetic database failure'");
            try {
                b3(call3($other, 'PUT', '/api/v1/reservations/' . $move, $raceInput)[0] === $expected, $label);
            } finally { $db->exec('DROP TRIGGER build3_reservation_failure'); }
            b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $beforeRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $beforeSlots, "$label preserves row and slots");
        }
    }
    $concurrentOwnership = $mysql
        ? concurrentOwnership3($db, $setup, ['dsn' => $dsn . ';dbname=' . $testDatabase, 'user' => $config['db_user'], 'password' => $config['db_password']], $move, $bob['owner_token'], $alice['owner_token'], $raceInput)
        : ['mode' => 'not run on in-memory SQLite'];
        if ($mysql) {
    $retryModel = new App\Model\ReservationModel($db);
    $retryBooking = array_replace($booking, [
        'date' => date('Y-m-d', strtotime('+40 days')),
        'time' => '12:00',
        'seating' => 'indoor',
    ]);

    foreach ([1213, 1205] as $errorNumber) {
        $db->exec('SET @tq_booking_attempts = 0');

        $db->exec(
            "CREATE TRIGGER build3_booking_retry
             BEFORE INSERT ON reservation_slots
             FOR EACH ROW
             BEGIN
                 SET @tq_booking_attempts =
                     @tq_booking_attempts + 1;

                 IF @tq_booking_attempts = 1 THEN
                     SIGNAL SQLSTATE '40001'
                     SET MYSQL_ERRNO = $errorNumber,
                         MESSAGE_TEXT = 'Synthetic retryable failure';
                 END IF;
             END"
        );

        $owner = 'synthetic-retry-' . $errorNumber;

        try {
            $retryModel->book($retryBooking, $owner);

            b3(
                (int) $db->query(
                    'SELECT @tq_booking_attempts'
                )->fetchColumn() === 2,
                "$errorNumber succeeds on the second attempt"
            );

            $history = $retryModel->history($owner);

            b3(
                count($history) === 1,
                "$errorNumber creates exactly one reservation"
            );

            $slotCount = $db->prepare(
                'SELECT COUNT(*) FROM reservation_slots
                 WHERE reservation_id=?'
            );
            $slotCount->execute([$history[0]['id']]);

            b3(
                (int) $slotCount->fetchColumn() === 1,
                "$errorNumber creates exactly one table slot"
            );

            b3(
                !$db->inTransaction(),
                "$errorNumber leaves no transaction open"
            );
        } finally {
            $db->exec('DROP TRIGGER build3_booking_retry');
        }

        $retryModel->cancel((int) $history[0]['id'], $owner);

        $beforeRows = $db->query(
            'SELECT * FROM reservations ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $beforeSlots = $db->query(
            'SELECT * FROM reservation_slots ORDER BY reservation_id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $db->exec('SET @tq_booking_attempts = 0');

        $db->exec(
            "CREATE TRIGGER build3_booking_retry
            BEFORE INSERT ON reservation_slots
            FOR EACH ROW
            BEGIN
                SET @tq_booking_attempts = @tq_booking_attempts + 1;

                SIGNAL SQLSTATE '40001'
                SET MYSQL_ERRNO = $errorNumber,
                    MESSAGE_TEXT = 'Synthetic persistent failure';
            END"
        );

        try {
            $retryModel->book($retryBooking, 'persistent-' . $errorNumber);
            throw new RuntimeException('Expected retry exhaustion');
        } catch (\PDOException $e) {
            b3(
                (int) ($e->errorInfo[1] ?? 0) === $errorNumber,
                "$errorNumber preserves the final database error"
            );
        } finally {
            $db->exec('DROP TRIGGER build3_booking_retry');
        }

        b3(
            (int) $db->query(
                'SELECT @tq_booking_attempts'
            )->fetchColumn() === 3,
            "$errorNumber stops after exactly three attempts"
        );

        b3(
            !$db->inTransaction(),
            "$errorNumber exhaustion leaves no transaction open"
        );

        b3(
            $db->query('SELECT * FROM reservations ORDER BY id')
                ->fetchAll(PDO::FETCH_ASSOC) === $beforeRows,
            "$errorNumber exhaustion leaves reservations unchanged"
        );

        b3(
            $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')
                ->fetchAll(PDO::FETCH_ASSOC) === $beforeSlots,
            "$errorNumber exhaustion leaves slots unchanged"
        );
    }
}

if ($mysql) {
    concurrentBooking3(
        $db,
        $setup,
        [
            'dsn' => $dsn . ';dbname=' . $testDatabase,
            'user' => $config['db_user'],
            'password' => $config['db_password'],
        ],
        $booking
    );
}

    if ($mysql) {
        concurrentCheckout3($db, $setup, [
            'dsn' => $dsn . ';dbname=' . $testDatabase,
            'user' => $config['db_user'],
            'password' => $config['db_password'],
        ], $address);
    }

    // Inject a database failure after stock mutation in a disposable fixture only.
    call3($app, 'PUT', '/api/v1/cart', ['game_id' => 1, 'quantity' => 1]);
    $quote = call3($app, 'POST', '/api/v1/orders/quote', $address)[1];
    $beforeOrders = (int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $beforeStock = (int) $db->query('SELECT stock FROM games WHERE id=1')->fetchColumn();
    $db->exec($mysql ? "CREATE TRIGGER build3_fail BEFORE INSERT ON order_items FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'" : "CREATE TRIGGER build3_fail BEFORE INSERT ON order_items BEGIN SELECT RAISE(ABORT, 'Synthetic failure'); END");
    try {
        b3(call3($app, 'POST', '/api/v1/orders', ['token' => $quote['token']])[0] === 500, 'Injected database failure produces safe structured 500');
    } finally { $db->exec('DROP TRIGGER build3_fail'); }
    b3((int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $beforeOrders && (int) $db->query('SELECT stock FROM games WHERE id=1')->fetchColumn() === $beforeStock, 'Failed order rolls back inserted order and stock mutation');
    b3(call3($app, 'GET', '/api/v1/cart')[1] === [['game_id' => 1, 'quantity' => 1]], 'Failed order preserves customer cart');
    b3(call3($app, 'POST', '/api/v1/orders', ['token' => $quote['token']])[0] === 201, 'Retry succeeds after synthetic database failure is removed');
    b3($contractMessages > 180, 'Actual success and error messages match OpenAPI schemas across JSON XML YAML');
    $report = ['testedAt' => date(DATE_ATOM), 'sourceCommit' => trim((string) shell_exec('git rev-parse HEAD')), 'sourceState' => 'working tree changes; not a committed candidate', 'php' => PHP_VERSION, 'database' => $mysql ? 'MySQL/MariaDB synthetic schema ' . $testDatabase : 'isolated SQLite in memory', 'serverVersion' => $db->getAttribute(PDO::ATTR_SERVER_VERSION), 'mode' => 'Slim dispatch; not a browser or network test; no upstream calls', 'contractMessages' => $contractMessages, 'passed' => count($checks), 'checks' => $checks];
    $report['sourceFilesSha256'] = build3SourceHashes();
    $report['safeLogSample'] = $safeLogSample;
    $report['concurrentOwnership'] = $concurrentOwnership;
    $report['ownershipRegression'] = ['schedule' => 'deterministic reassignment before PUT transaction; not a simultaneous stress test', 'reassignmentConnection' => $mysql ? 'separate MariaDB connection, autocommit' : 'same isolated SQLite in-memory connection', 'expectedStatus' => 404, 'actualStatus' => $race[0], 'rowAndSlotsUnchanged' => true];
    file_put_contents(__DIR__ . '/../docs/responses/build3-' . ($mysql ? 'mysql' : 'sqlite') . '.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo 'Passed ' . count($checks) . ' Build 3 checks (' . ($mysql ? 'MySQL/MariaDB' : 'SQLite') . ").\n";
    if ($mysql) { echo 'Synthetic schema retained for peer inspection: ' . $testDatabase . "\n"; }
} finally {
    ini_set('error_log', $oldLog ?: '');
    unlink($log);
}
