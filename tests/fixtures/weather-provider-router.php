<?php
declare(strict_types=1);

date_default_timezone_set('America/Toronto');
header('Content-Type: application/json');

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

switch ($path) {
    case '/health':
        echo '{"fixture":"tablequest-weather-provider"}';
        return;

    case '/quota':
        http_response_code(429);
        echo '{"error":true,"reason":"Synthetic quota limit"}';
        return;

    case '/error':
        http_response_code(503);
        echo '{"error":true,"reason":"Synthetic provider outage"}';
        return;

    case '/malformed':
        echo '{"hourly":';
        return;

    case '/missing':
        echo '{"hourly":{"time":[]}}';
        return;

    case '/invalid-shape':
        echo '{"hourly":{"time":"not an array"}}';
        return;

    case '/oversized':
        echo str_repeat('x', 1048577);
        return;

    case '/timeout':
        // Wait longer than the eight-second limit so the client times out.
        sleep(9);
        echo '{}';
        return;

    case '/success':
        $date = date('Y-m-d', strtotime('+1 day'));
        echo json_encode([
            'hourly' => [
                'time' => [$date . 'T18:00', $date . 'T19:00'],
                'temperature_2m' => [12.5, 10.5],
                'precipitation_probability' => [20, 30],
                'weather_code' => [3, 3],
            ],
        ], JSON_THROW_ON_ERROR);
        return;

    default:
        http_response_code(404);
        echo '{"error":true}';
}
