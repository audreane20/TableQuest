<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Catalog;
use App\Model\ReservationModel;

class Weather
{
    public function forecast(array $query): array
    {
        $location = $query['location'] ?? null;
        $date = $query['date'] ?? null;
        $time = $query['time'] ?? null;
        if (
            !is_string($location) ||
            !preg_match('/^[1-9][0-9]*$/D', $location) ||
            !is_string($date) ||
            !is_string($time) ||
            !in_array($time, ReservationModel::TIMES, true)
        ) {
            throw new \InvalidArgumentException('invalid_booking');
        }
        $zone = new \DateTimeZone('America/Toronto');
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);
        $today = new \DateTimeImmutable('today', $zone);
        if (
            !$day ||
            $day->format('Y-m-d') !== $date ||
            $day < $today ||
            $day > $today->modify('+90 days')
        ) {
            throw new \InvalidArgumentException('invalid_booking');
        }
        $locations = Catalog::locations();
        if (!isset($locations[(int) $location]) ||
            !\App\Model\LocationHours::permits(Catalog::schedules()[(int) $location] ?? [], $date, $time)) {
            throw new \InvalidArgumentException('invalid_booking');
        }
        $base = [
            'date' => $date,
            'time' => $time,
            'area' => $locations[(int) $location]['area'],
            'source' => 'Open-Meteo',
        ];
        // Show two days on each side of the booking so customers can compare patio dates.
        $days = [];
        for ($offset = -2; $offset <= 2; $offset++) {
            $nearby = $day->modify(sprintf('%+d days', $offset));
            $days[] = [
                'date' => $nearby->format('Y-m-d'),
                'selected' => $offset === 0,
                'status' => $nearby < $today ? 'past' : 'outside_forecast',
            ];
        }
        // Skip the request if even the earliest day is beyond the 15-day forecast.
        if ($day->modify('-2 days') > $today->modify('+15 days')) {
            return $base + ['status' => 'outside_forecast', 'days' => $days];
        }
        $selectedLocation = $locations[(int) $location];

        // Keep the existing coordinates for the three original locations.
        $defaults = [
            1 => [45.5019, -73.5674],
            2 => [45.5019, -73.5674],
            3 => [46.8139, -71.208],
        ];

        $latitude = $selectedLocation['latitude'] ?? null;
        $longitude = $selectedLocation['longitude'] ?? null;

        if ($latitude === null && $longitude === null) {
            $coordinates = $defaults[(int) $location] ?? null;
        } elseif (
            is_numeric($latitude) &&
            is_numeric($longitude) &&
            is_finite((float) $latitude) &&
            is_finite((float) $longitude) &&
            abs((float) $latitude) <= 90 &&
            abs((float) $longitude) <= 180
        ) {
            $coordinates = [(float) $latitude, (float) $longitude];
        } else {
            $coordinates = null;
        }

        if ($coordinates === null) {
            throw new \RuntimeException('weather_unavailable');
        }
        $data = $this->request($coordinates, $date);
        $hourly = $data['hourly'] ?? [];
        foreach ($days as &$entry) {
            if (
                $entry['date'] < $today->format('Y-m-d') ||
                $entry['date'] > $today->modify('+15 days')->format('Y-m-d')
            ) {
                continue;
            }
            // The hourly lists line up by index. Find the booking time once for all three readings.
            $index = array_search($entry['date'] . 'T' . $time, $hourly['time'] ?? [], true);
            $entry['status'] = 'unavailable';
            if ($index === false) {
                continue;
            }
            $values = [];
            foreach (['temperature_2m', 'precipitation_probability', 'weather_code'] as $field) {
                $value = $hourly[$field][$index] ?? null;
                if (!is_int($value) && !is_float($value)) {
                    continue 2;
                }
                $values[$field] = $value;
            }
            if (
                $values['precipitation_probability'] < 0 ||
                $values['precipitation_probability'] > 100
            ) {
                continue;
            }
            $entry = array_replace($entry, [
                'status' => 'available',
                'temperatureC' => $values['temperature_2m'],
                'precipitationProbability' => $values['precipitation_probability'],
                'weatherCode' => $values['weather_code'],
            ]);
            $dailyIndex = array_search($entry['date'], $data['daily']['time'] ?? [], true);
            if ($dailyIndex !== false) {
                foreach (
                    [
                        'temperature_2m_min' => 'lowC',
                        'temperature_2m_max' => 'highC',
                        'weather_code' => 'dailyWeatherCode',
                        'precipitation_probability_max' => 'dailyPrecipitationProbability',
                    ]
                    as $field => $public
                ) {
                    $value = $data['daily'][$field][$dailyIndex] ?? null;
                    if (is_int($value) || is_float($value)) {
                        $entry[$public] = $value;
                    }
                }
            }
            $entry['hours'] = [];
            $reservationTemperatures = [];
            foreach ($hourly['time'] ?? [] as $i => $timestamp) {
                if (!is_string($timestamp) || !str_starts_with($timestamp, $entry['date'] . 'T')) {
                    continue;
                }
                $hour = substr($timestamp, 11, 5);
                // For a 6 pm booking, include the 6 and 7 pm readings and leave out 8 pm.
                $endTime = sprintf('%02d:00', (int) substr($time, 0, 2) + 2);
                $temperature = $hourly['temperature_2m'][$i] ?? null;
                if (
                    $hour >= $time &&
                    $hour < $endTime &&
                    (is_int($temperature) || is_float($temperature))
                ) {
                    $reservationTemperatures[] = $temperature;
                }
                $chance = $hourly['precipitation_probability'][$i] ?? null;
                $entry['hours'][] = [
                    'time' => substr($timestamp, 11, 5),
                    'precipitationProbability' =>
                        (is_int($chance) || is_float($chance)) && $chance >= 0 && $chance <= 100
                            ? $chance
                            : null,
                ];
            }
            if (count($reservationTemperatures) === 2) {
                $entry['reservationLowC'] = min($reservationTemperatures);
                $entry['reservationHighC'] = max($reservationTemperatures);
            }
        }
        unset($entry);
        if (!array_filter($days, static fn($entry) => $entry['status'] === 'available')) {
            throw new \RuntimeException('weather_unavailable');
        }
        return $base + $days[2] + ['days' => $days];
    }

    protected function request(array $coordinates, string $date): array
    {
        // Only the local test server can force a weather outage here.
        if (
            PHP_SAPI === 'cli-server' &&
            getenv('TABLEQUEST_BUILD1_FIXTURE') &&
            getenv('TABLEQUEST_WEATHER_FAILURE') === '1'
        ) {
            throw new \RuntimeException('weather_unavailable');
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('weather_unavailable');
        }
        $zone = new \DateTimeZone('America/Toronto');
        $day = new \DateTimeImmutable($date, $zone);
        $today = new \DateTimeImmutable('today', $zone);
        $url =
            'https://api.open-meteo.com/v1/forecast?' .
            http_build_query([
                'latitude' => $coordinates[0],
                'longitude' => $coordinates[1],
                'timezone' => 'America/Toronto',
                'hourly' => 'temperature_2m,precipitation_probability,weather_code',
                'daily' =>
                    'temperature_2m_min,temperature_2m_max,weather_code,precipitation_probability_max',
                'start_date' => max($today, $day->modify('-2 days'))->format('Y-m-d'),
                'end_date' => min($today->modify('+15 days'), $day->modify('+2 days'))->format(
                    'Y-m-d',
                ),
            ]);
                $raw = $this->fetch($url);
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new \RuntimeException('weather_unavailable');
        }

        return $data;
    }

    protected function fetch(string $url): string
    {
        $handle = curl_init($url);
        $caBundle = ini_get('curl.cainfo');
        if (is_string($caBundle) && is_file($caBundle)) {
            curl_setopt($handle, CURLOPT_CAINFO, $caBundle);
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        $raw = '';
        curl_setopt($handle, CURLOPT_WRITEFUNCTION, static function ($handle, string $chunk) use (
            &$raw,
        ): int {
            if (strlen($raw) + strlen($chunk) > 1048576) {
                return 0;
            }
            $raw .= $chunk;
            return strlen($chunk);
        });
        $completed = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($completed === false || $status !== 200) {
            throw new \RuntimeException('weather_unavailable');
        }
        return $raw;
    }
}
