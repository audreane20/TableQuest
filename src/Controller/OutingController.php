<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Catalog;
use App\Service\Weather;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Composite: local restaurant data plus a validated external weather forecast. */
// Combines a stored location with its weather forecast.
final class OutingController
{
    public function __construct(private Weather $weather) {}

    public function show(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $location = $query['location'] ?? null;
        $locations = Catalog::locations();
        if (
            !is_string($location) ||
            !preg_match('/^[1-3]$/D', $location) ||
            !isset($locations[(int) $location]) ||
            array_diff(array_keys($query), ['location', 'date', 'time'])
        ) {
            $data = ['error' => 'Choose an existing location (1–3), date and reservation time.'];
            $response = $response->withStatus(422);
        } else {
            try {
                $forecast = $this->weather->forecast($query);
                $data = [
                    'location' => $locations[(int) $location],
                    'weather' => $forecast,
                    'sources' => ['location' => 'TableQuest database', 'weather' => 'Open-Meteo'],
                    'degraded' => false,
                ];
            } catch (\InvalidArgumentException) {
                $data = ['error' => 'Invalid reservation date or time.'];
                $response = $response->withStatus(422);
            } catch (\Throwable) {
                // Useful local data survives an unavailable upstream; no invented forecast.
                $data = [
                    'location' => $locations[(int) $location],
                    'weather' => null,
                    'sources' => ['location' => 'TableQuest database', 'weather' => 'Open-Meteo'],
                    'degraded' => true,
                    'warning' =>
                        'Weather temporarily unavailable. Local location data remains available.',
                ];
            }
        }
        $response
            ->getBody()
            ->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
