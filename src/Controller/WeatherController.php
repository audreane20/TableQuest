<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Weather;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class WeatherController
{
    public function __construct(private Weather $weather) {}

    public function forecast(Request $request, Response $response): Response
    {
        // The form needs to tell a bad booking date apart from a weather service outage.
        try {
            $data = $this->weather->forecast($request->getQueryParams());
        } catch (\InvalidArgumentException) {
            $data = ['status' => 'invalid', 'error' => 'invalid_booking'];
            $response = $response->withStatus(422);
        } catch (\Throwable) {
            $data = ['status' => 'unavailable', 'error' => 'weather_unavailable'];
            $response = $response->withStatus(503);
        }
        $response
            ->getBody()
            ->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }
}
