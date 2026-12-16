<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/report.php';
require_once __DIR__ . '/php-command.php';
// Use the demo databases so the requests can't change the café's real data.
require __DIR__ . '/../bin/build1-fixtures.php';
$root = dirname(__DIR__);
$checks = [];
function httpCheck(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks[] = $message;
}
$db = App\Model\Database::connect([
    'dsn' => 'sqlite:' . $root . '/var/build1/populated.sqlite',
    'db_user' => null,
    'db_password' => null,
]);
$q = $db->prepare('SELECT id FROM users WHERE email=?');
$q->execute(['build2-http@example.test']);
$id = $q->fetchColumn();
if (!$id) {
    $u = (new App\Model\UserModel($db))->register(
        'HTTP Test',
        'build2-http@example.test',
        'SyntheticPassword123',
        'SyntheticPassword123',
    );
    $id = $u['id'];
}
$db->prepare('INSERT OR IGNORE INTO admin_users (user_id) VALUES (?)')->execute([$id]);
// Close the setup query so the server can write to the SQLite file.
$q->closeCursor();
$q = null;
$db = null;
$port = (int) ($argv[1] ?? 8090);
if ($port < 1024 || $port > 65535) {
    throw new RuntimeException('Use an unprivileged port');
}
$base = 'http://127.0.0.1:' . $port;
$cookie = tempnam(sys_get_temp_dir(), 'tq-cookie-');
$log = $root . '/var/build1/build2-http-server.log';
$env = array_replace(getenv(), [
    'TABLEQUEST_BUILD1_FIXTURE' => 'populated',
    'TABLEQUEST_WEATHER_FAILURE' => '1',
]);
$process = proc_open(
    testPhpCommand('-S', '127.0.0.1:' . $port, '-t', 'public', 'public/router.php'),
    [
        0 => ['pipe', 'r'],
        // Keep the server output and errors together for this run.
        1 => ['file', $log, 'w'],
        2 => ['redirect', 1],
    ],
    $pipes,
    $root,
    $env,
);
if (!is_resource($process)) {
    throw new RuntimeException('Cannot start test server');
}
function send2(string $method, string $path, ?string $body = null, array $headers = []): array
{
    global $base, $cookie;
    $h = curl_init($base . $path);
    curl_setopt_array($h, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($h, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($h);
    if ($raw === false) {
        throw new RuntimeException(curl_error($h));
    }
    $status = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
    $size = curl_getinfo($h, CURLINFO_HEADER_SIZE);
    return [$status, substr($raw, $size), substr($raw, 0, $size)];
}
try {
    for ($n = 0; $n < 40; $n++) {
        try {
            $ready = send2('GET', '/api/v1/games');
            break;
        } catch (Throwable) {
            usleep(100000);
        }
    }
    httpCheck(($ready[0] ?? 0) === 200, 'Public entry point boots');
    httpCheck(send2('GET', '/admin/locations/new')[0] === 303, 'Location editor requires login');
    [$status, $html] = send2('GET', '/shop');
    httpCheck(
        $status === 200 && str_contains($html, 'data-games-api="/api/v1/games"') &&
            str_contains($html, 'href="/games/1"') && str_contains($html, 'Catan'),
        'Shop uses the collection and links to the first game',
    );
    [$status, $html] = send2('GET', '/games/1');
    httpCheck(
        $status === 200 && str_contains($html, 'data-games-api="/api/v1/games/1"') &&
            str_contains($html, 'data-game-id="1"') && str_contains($html, 'Catan'),
        'Product page uses the matching item endpoint',
    );
    httpCheck(send2('GET', '/games/999999')[0] === 404, 'Unknown game shows the error page');
    [$status, $js] = send2('GET', '/assets/app.js');
    httpCheck($status === 200 && str_contains($js, 'fetch(catalog.dataset.gamesApi'), 'Shop script served');
    [$status, $html] = send2('GET', '/login');
    preg_match('/name="csrf"\s+value="([^"]+)"/', $html, $m);
    httpCheck($status === 200 && isset($m[1]), 'Login form supplies CSRF');
    [$status] = send2(
        'POST',
        '/login',
        http_build_query([
            'csrf' => $m[1],
            'email' => 'build2-http@example.test',
            'password' => 'SyntheticPassword123',
        ]),
        ['Content-Type: application/x-www-form-urlencoded'],
    );
    httpCheck($status === 303, 'Real session login succeeds');
    [$status, $html] = send2('GET', '/book');
    httpCheck(
        $status === 200 && str_contains($html, 'data-api="/api/v1/outing"'),
        'Booking page uses the outing forecast',
    );
    [$status, $body] = send2('GET', '/api/v1/client-session');
    $token = json_decode($body, true)['csrf'] ?? '';
    httpCheck($status === 200 && $token !== '', 'Administrator token returned for cookie session');
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'X-CSRF-Token: ' . $token,
    ];
    require __DIR__ . '/locations-http.php';
    [$status, $body] = send2(
        'POST',
        '/api/v1/games',
        json_encode([
            'name' => 'HTTP demo game',
            'genre' => 'family',
            'priceCents' => 2500,
            'stock' => 3,
        ]),
        $headers,
    );
    $game = json_decode($body, true);
    $gid = $game['id'] ?? 0;
    httpCheck($status === 201 && $gid > 0, 'Real POST route creates game');
    [$status, $body] = send2('GET', '/api/v1/games/' . $gid);
    httpCheck(
        $status === 200 && json_decode($body, true) === $game,
        'Real item route proves readback',
    );
    [$status, $body] = send2('PATCH', '/api/v1/games/' . $gid, '{"stock":4}', $headers);
    httpCheck(
        $status === 200 && json_decode($body, true)['stock'] === 4,
        'Real PATCH route saves stock',
    );
    [$status, $body] = send2('GET', '/api/v1/games/' . $gid, null, ['Accept: application/xml']);
    httpCheck(
        $status === 200 && simplexml_load_string($body) !== false,
        'Public middleware returns valid XML',
    );
    // Send these through Slim so routing and middleware get tested too.
    [$status, $body] = send2('GET', '/api/v1/games/' . $gid, null, ['Accept: application/yaml']);
    httpCheck($status === 200 && \Symfony\Component\Yaml\Yaml::parse($body)['id'] === $gid,
        'Public middleware returns YAML with integer ID');
    foreach (['application/xml' => '<request type="object"><stock type="integer">6</stock></request>',
        'application/yaml' => "stock: 6\n"] as $type => $payload) {
        [$status, $body] = send2('PATCH', '/api/v1/games/' . $gid, $payload,
            ['Content-Type: ' . $type, 'Accept: application/json', 'X-CSRF-Token: ' . $token]);
        httpCheck($status === 200 && json_decode($body, true)['stock'] === 6,
            'Real PATCH route accepts ' . $type);
    }
    [$status] = send2('PATCH', '/api/v1/games/' . $gid, '<request>',
        ['Content-Type: application/xml', 'X-CSRF-Token: ' . $token]);
    httpCheck($status === 400, 'Real route rejects malformed XML without parser warnings');
    [$status] = send2('PATCH', '/api/v1/games/' . $gid, str_repeat(' ', 65537), $headers);
    httpCheck($status === 413, 'Real route rejects oversized body before parsing');
    [$status, $body, $h] = send2('GET', '/api/v1/games?limit=0');
    httpCheck(
        $status === 400 &&
            isset(json_decode($body, true)['error']) &&
            str_contains($h, 'X-Request-ID:'),
        'Validation failure is safe JSON with request ID',
    );
    [$status, $body] = send2('GET', '/api/v1/missing');
    httpCheck(
        $status === 404 && isset(json_decode($body, true)['error']),
        'Framework errors are JSON through real error middleware',
    );
    $q = http_build_query([
        'location' => '1',
        'date' => date('Y-m-d', strtotime('+1 day')),
        'time' => '18:00',
    ]);
    [$status, $body] = send2('GET', '/api/v1/outing?' . $q);
    $outing = json_decode($body, true);
    httpCheck(
        $status === 200 &&
            $outing['degraded'] &&
            $outing['weather'] === null &&
            isset($outing['location']),
        'Real composite route has controlled upstream failure',
    );
    $consumer = proc_open(
        testPhpCommand($root . '/bin/php-consumer.php', $base, '1'),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $consumerPipes);
    if (!is_resource($consumer)) {
        throw new RuntimeException('Could not start PHP consumer');
    }
    fclose($consumerPipes[0]);
    $consumerOutput = stream_get_contents($consumerPipes[1]);
    $consumerError = stream_get_contents($consumerPipes[2]);
    fclose($consumerPipes[1]);
    fclose($consumerPipes[2]);
    httpCheck(proc_close($consumer) === 0 && $consumerError === '' &&
        str_contains($consumerOutput, 'Weather unavailable; the local location is still available.'),
        'PHP consumer reads the composite and explains the degraded forecast');
    [$status, $body] = send2('DELETE', '/api/v1/games/' . $gid, null, $headers);
    httpCheck($status === 204 && $body === '', 'Real DELETE returns empty 204');
    [$status] = send2('GET', '/api/v1/games/' . $gid);
    httpCheck($status === 404, 'Deleted item no longer reads');
    $build3 = defined('TABLEQUEST_BUILD3_HTTP');
    if ($build3) {
        require __DIR__ . '/build3-http-cases.php';
    }
    $report = [
        'php' => PHP_VERSION,
        'database' => 'isolated SQLite fixtures',
        'mode' => 'Local HTTP requests with cookie login and simulated weather failure',
        'passed' => count($checks),
        'checks' => $checks,
    ];
    if ($build3) {
        $report['testedAt'] = date(DATE_ATOM);
        $report += build3SourceInfo();
    }
    $build = $build3 ? 3 : 2;
    saveTestReport("build$build-http.json", $report);
    echo 'Passed ' . count($checks) . " Build $build HTTP checks.\n";
} finally {
    proc_terminate($process);
    proc_close($process);
    unlink($cookie);
}
