<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Model\{Catalog, Database, LocationModel, ReservationModel};
use App\Controller\OutingController;
use App\Service\Weather;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

date_default_timezone_set('America/Toronto');
if (PHP_SAPI !== 'cli' || !function_exists('curl_init') || !function_exists('proc_open')) {
    throw new RuntimeException('Run with CLI PHP, cURL and proc_open enabled.');
}

$checks = [];
$results = [];
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) { throw new RuntimeException($message); }
    $checks[] = $message;
};

// Use an isolated in-memory database, never config.local.php.
$db = Database::connect(['dsn' => 'sqlite::memory:', 'db_user' => null, 'db_password' => null]);
Catalog::seedLocations($db);
Catalog::useDatabase($db);
$locationId = LocationModel::save($db, null, [
    'name' => 'Synthetic Provider Test', 'area' => 'Synthetic area',
    'address' => 'Synthetic address', 'patio' => true, 'accessible' => true,
    'color' => 'sage', 'latitude' => 48.1, 'longitude' => -70.2,
]);
$check($locationId > 3, 'Fixture uses a stored location beyond IDs 1-3');

// Ask the OS for a free loopback port, then start our own restricted fixture.
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) { throw new RuntimeException('Cannot reserve a local fixture port'); }
$socketName = stream_socket_get_name($socket, false);
$port = (int) substr($socketName, strrpos($socketName, ':') + 1);
fclose($socket);
$origin = 'http://127.0.0.1:' . $port;
$log = tempnam(sys_get_temp_dir(), 'tq-weather-provider-');
$process = null;
$pipes = [];

try {
    $process = proc_open([
        PHP_BINARY, '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'browscap=',
        '-S', '127.0.0.1:' . $port,
        '-t', __DIR__ . '/fixtures',
        __DIR__ . '/fixtures/weather-provider-router.php',
    ], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Cannot start local weather fixture'); }
    fclose($pipes[0]);

    $ready = false;
    $deadline = microtime(true) + 5;
    do {
        $probe = curl_init($origin . '/health');
        curl_setopt_array($probe, [CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 200, CURLOPT_TIMEOUT_MS => 400]);
        $body = curl_exec($probe);
        $status = curl_getinfo($probe, CURLINFO_RESPONSE_CODE);
        unset($probe);
        $ready = $status === 200 && is_string($body) &&
            (json_decode($body, true)['fixture'] ?? null) === 'tablequest-weather-provider';
        if ($ready) { break; }
        if (!proc_get_status($process)['running']) {
            throw new RuntimeException('Local weather fixture exited before readiness');
        }
        usleep(50000);
    } while (microtime(true) < $deadline);
    $check($ready, 'Controlled local HTTP provider is ready');

    $weather = new class($origin) extends Weather {
        public string $scenario = 'success';
        public string $requestedUrl = '';
        public int $calls = 0;
        public function __construct(private string $origin) {}
        protected function fetch(string $url): string
        {
            $this->requestedUrl = $url;
            $this->calls++;
            // Only the destination changes. Exercise the production cURL limits,
            // HTTP-status rejection, JSON decoder and forecast mapping.
            return parent::fetch($this->origin . '/' . $this->scenario);
        }
    };
    $controller = new OutingController($weather);
    $factory = new ServerRequestFactory();
    $query = ['location' => (string) $locationId,
        'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '18:00'];
    $bookings = new ReservationModel($db);
    $booking = ['location_id' => $locationId, 'date' => $query['date'], 'time' => '18:00',
        'seating' => 'indoor', 'guests' => 2, 'name' => 'Synthetic Guest',
        'email' => 'guest@example.test', 'phone' => '5145550100', 'requests' => ''];

    // Timeout runs last: PHP's single-threaded fixture sleeps for nine seconds.
    foreach (['success', 'malformed', 'missing', 'invalid-shape', 'quota', 'error', 'oversized', 'timeout'] as $scenario) {
        $weather->scenario = $scenario;
        $beforeCalls = $weather->calls;
        $started = microtime(true);
        $response = $controller->show(
            $factory->createServerRequest('GET', '/api/v1/outing')->withQueryParams($query), new Response()
        );
        $elapsed = microtime(true) - $started;
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $check($weather->calls === $beforeCalls + 1, "$scenario uses the real HTTP transport once");
        $check($response->getStatusCode() === 200, "$scenario retains a usable composite response");
        $check(($data['location']['id'] ?? null) === $locationId &&
            ($data['location']['name'] ?? '') === 'Synthetic Provider Test', "$scenario preserves the local location");

        if ($scenario === 'success') {
            $check($data['degraded'] === false && $data['weather']['status'] === 'available',
                'Valid provider response produces a non-degraded forecast');
            $check($data['weather']['temperatureC'] === 12.5 &&
                $data['weather']['reservationLowC'] === 10.5 && $data['weather']['reservationHighC'] === 12.5,
                'Real HTTP provider values map to the selected two-hour reservation');
            parse_str((string) parse_url($weather->requestedUrl, PHP_URL_QUERY), $sent);
            $check((float) $sent['latitude'] === 48.1 && (float) $sent['longitude'] === -70.2,
                'Weather request uses the stored coordinates for the new location');
        } else {
            $check($data['degraded'] === true && $data['weather'] === null,
                "$scenario degrades without inventing forecast values");
            $check(isset($data['warning']) && !str_contains($data['warning'], 'Synthetic'),
                "$scenario supplies a safe generic warning");
            $check(count($bookings->available($locationId, 'indoor', $query['date'], '18:00')) === 5,
                "$scenario leaves table availability usable");
            $owner = 'weather-provider-' . $scenario;
            $confirmation = $bookings->book($booking, $owner);
            $check(str_starts_with($confirmation, 'TQ-'), "$scenario does not prevent booking");
            $reservation = $bookings->history($owner)[0];
            $bookings->cancel((int) $reservation['id'], $owner);
            $check(count($bookings->available($locationId, 'indoor', $query['date'], '18:00')) === 5,
                "$scenario cancellation releases its test table");
        }
        if ($scenario === 'timeout') {
            $check($elapsed >= 7 && $elapsed < 12,
                'Slow HTTP provider is cut off near the configured eight-second timeout');
        }
        $results[] = ['case' => $scenario, 'httpStatus' => $response->getStatusCode(),
            'degraded' => $data['degraded'], 'elapsedSeconds' => round($elapsed, 3),
            'response' => $data];
    }

    $sources = [];
    foreach (['src/Service/Weather.php', 'src/Controller/OutingController.php',
        'tests/weather-provider.php', 'tests/fixtures/weather-provider-router.php'] as $path) {
        $sources[$path] = hash_file('sha256', __DIR__ . '/../' . $path);
    }
    file_put_contents(__DIR__ . '/../docs/responses/weather-provider.json', json_encode([
        'testedAt' => date(DATE_ATOM), 'php' => PHP_VERSION, 'database' => 'isolated SQLite in memory',
        'mode' => 'Real cURL to local synthetic provider; composite controller dispatch; no Open-Meteo calls',
        'limits' => 'No live provider success, real quota exhaustion or deployed browser behavior claimed',
        'passed' => count($checks), 'checks' => $checks, 'cases' => $results, 'sourceFilesSha256' => $sources,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo 'Passed ' . count($checks) . " weather-provider checks (local HTTP fixture).\n";
} finally {
    if (is_resource($process)) {
        if (proc_get_status($process)['running']) { proc_terminate($process); }
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        proc_close($process);
    }
    if (is_file($log)) { unlink($log); }
}
