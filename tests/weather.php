<?php
declare(strict_types=1);
use Slim\Psr7\Response;

// Supply our own hourly readings so the tests don't depend on today's forecast.
$weatherFake = new class extends \App\Service\Weather {
    public bool $fail = false;
    public bool $missing = false;
    public int $calls = 0;
    public array $coordinates = [];
    protected function request(array $coordinates, string $date): array
    {
        $this->calls++;
        $this->coordinates = $coordinates;
        if ($this->fail) {
            throw new RuntimeException('upstream failed');
        }
        $hourly = [
            'time' => [],
            'temperature_2m' => [],
            'precipitation_probability' => [],
            'weather_code' => [],
        ];
        for ($offset = -2; $offset <= 2; $offset++) {
            foreach (['17:00', '18:00', '19:00', '20:00'] as $hour) {
                $hourly['time'][] =
                    date('Y-m-d', strtotime($date . sprintf(' %+d days', $offset))) . 'T' . $hour;
                $hourly['temperature_2m'][] = $this->missing
                    ? null
                    : ($hour === '19:00'
                        ? 10.5
                        : ($hour === '17:00'
                            ? -5
                            : 12.5));
                $hourly['precipitation_probability'][] = 80;
                $hourly['weather_code'][] = 61;
            }
        }
        $daily = [
            'time' => [],
            'temperature_2m_min' => [],
            'temperature_2m_max' => [],
            'weather_code' => [],
            'precipitation_probability_max' => [],
        ];
        for ($offset = -2; $offset <= 2; $offset++) {
            $daily['time'][] = date('Y-m-d', strtotime($date . sprintf(' %+d days', $offset)));
            $daily['temperature_2m_min'][] = -3.2;
            $daily['temperature_2m_max'][] = 14.6;
            $daily['weather_code'][] = 61;
            $daily['precipitation_probability_max'][] = 90;
        }
        return ['hourly' => $hourly, 'daily' => $daily];
    }
};
$weatherController = new \App\Controller\WeatherController($weatherFake);
$weatherQuery = [
    'location' => '1',
    'date' => date('Y-m-d', strtotime('+1 day')),
    'time' => '18:00',
];
$weatherGet = fn(array $q) => $weatherController->forecast(
    $factory->createServerRequest('GET', '/api/weather')->withQueryParams($q),
    new Response(),
);
$weatherResponse = $weatherGet($weatherQuery);
$weatherBody = json_decode((string) $weatherResponse->getBody(), true);
check(
    $weatherResponse->getStatusCode() === 200 &&
        $weatherBody['temperatureC'] === 12.5 &&
        $weatherBody['precipitationProbability'] === 80,
    'Weather forecast mapping failed',
);
check(
    $weatherBody['days'][2]['lowC'] === -3.2 && $weatherBody['days'][2]['highC'] === 14.6,
    'Daily extremes must come from daily forecast',
);
check(
    count($weatherBody['days'][2]['hours']) === 4 &&
        $weatherBody['days'][2]['hours'][0]['time'] === '17:00',
    'Precipitation must include hours outside reservation',
);
check(
    $weatherBody['days'][2]['reservationLowC'] === 10.5 &&
        $weatherBody['days'][2]['reservationHighC'] === 12.5,
    'Temperature range must exclude hours outside reservation',
);
check(
    $weatherBody['days'][2]['dailyPrecipitationProbability'] === 90,
    'Daily chance confused with reservation-hour chance',
);
$weatherGet(array_replace($weatherQuery, ['location' => '3']));
check($weatherFake->coordinates === [46.8139, -71.208], 'Weather city selection failed');
$weatherCalls = $weatherFake->calls;
$weatherFar = json_decode(
    (string) $weatherGet(
        array_replace($weatherQuery, ['date' => date('Y-m-d', strtotime('+20 days'))]),
    )->getBody(),
    true,
);
check(
    $weatherFar['status'] === 'outside_forecast' && $weatherFake->calls === $weatherCalls,
    'Distant date called provider',
);
check(
    count($weatherBody['days']) === 5 &&
        $weatherBody['days'][2]['selected'] &&
        $weatherBody['days'][0]['status'] === 'past',
    'Five-day strip or past-date handling failed',
);
$weatherEdge = json_decode(
    (string) $weatherGet(
        array_replace($weatherQuery, ['date' => date('Y-m-d', strtotime('+15 days'))]),
    )->getBody(),
    true,
);
check(
    $weatherEdge['days'][2]['status'] === 'available' &&
        $weatherEdge['days'][3]['status'] === 'outside_forecast',
    'Forecast horizon exceeded',
);
foreach (
    [
        ['date' => '2026-02-30'],
        ['location' => ['1']],
        ['location' => '99'],
        ['date' => date('Y-m-d', strtotime('-1 day'))],
        ['time' => '18:30'],
    ]
    as $invalid
) {
    check(
        $weatherGet(array_replace($weatherQuery, $invalid))->getStatusCode() === 422,
        'Invalid weather query accepted',
    );
}
$weatherFake->fail = true;
check($weatherGet($weatherQuery)->getStatusCode() === 503, 'Weather outage not reported');
$weatherFake->fail = false;
$weatherFake->missing = true;
check(
    $weatherGet($weatherQuery)->getStatusCode() === 503,
    'Missing forecast became invented weather',
);
