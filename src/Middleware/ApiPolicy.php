<?php
declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Psr7\Response as ApiResponse;

// Applies the same response formats, error handling and request logs to the API.
final class ApiPolicy
{
    public function __invoke(Request $request, Handler $handler): Response
    {
        if (!str_contains($request->getUri()->getPath(), '/api/v1/')) {
            return $handler->handle($request);
        }
        $id = bin2hex(random_bytes(12));
        $started = microtime(true);
        $format = $this->negotiate($request->getHeaderLine('Accept'));
        try {
            if ($format === null) {
                $response = $this->error(
                    406,
                    'Supported responses: application/json, application/xml, application/yaml.',
                );
            } else {
                $response = $handler->handle($request->withAttribute('request_id', $id));
                // Never expose framework HTML errors through the API.
                if (
                    $response->getStatusCode() >= 400 &&
                    !str_starts_with($response->getHeaderLine('Content-Type'), 'application/json')
                ) {
                    $response = $this->error($response->getStatusCode(), 'Request failed.');
                }
            }
        } catch (\Throwable $exception) {
            $status =
                $exception instanceof \Slim\Exception\HttpException ? $exception->getCode() : 500;
            $response = $this->error(
                $status,
                $status >= 500 ? 'Internal server error.' : 'Request failed.',
            );
        }
        if ($format === 'xml' && !in_array($response->getStatusCode(), [204, 304], true) && $request->getMethod() !== 'OPTIONS') {
            $data = json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . $this->node('response', $data);
            $stream = (new \Slim\Psr7\Factory\StreamFactory())->createStream($xml);
            $response = $response
                ->withBody($stream)
                ->withHeader('Content-Type', 'application/xml; charset=UTF-8');
        }
        if ($format === 'yaml' && !in_array($response->getStatusCode(), [204, 304], true) && $request->getMethod() !== 'OPTIONS') {
            // Decode the JSON object before dumping so empty objects stay distinct from arrays.
            $data = json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
            $yaml = \Symfony\Component\Yaml\Yaml::dump($data, 20, 2,
                \Symfony\Component\Yaml\Yaml::DUMP_OBJECT_AS_MAP);
            $response = $response->withBody((new \Slim\Psr7\Factory\StreamFactory())->createStream($yaml))
                ->withHeader('Content-Type', 'application/yaml; charset=UTF-8');
        }
        // Negotiate the GET representation first, retaining its headers for HEAD.
        if ($request->getMethod() === 'HEAD') {
            $response = $response->withBody((new \Slim\Psr7\Factory\StreamFactory())->createStream(''));
        }
        // No cookies, bodies, credentials or query values go into request logs.
        error_log(
            json_encode(
                [
                    'request_id' => $id,
                    'method' => $request->getMethod(),
                    'path' => preg_replace('~(/api/v1)(?:/.*)?$~', '/api/v1/[redacted]', $request->getUri()->getPath()),
                    'status' => $response->getStatusCode(),
                    'duration_ms' => round((microtime(true) - $started) * 1000, 1),
                ],
                JSON_UNESCAPED_SLASHES,
            ),
        );
        return $response->withHeader('X-Request-ID', $id)->withHeader('Vary', 'Accept')->withHeader('Cache-Control', 'no-store');
    }

    private function error(int $status, string $message): Response
    {
        $response = new ApiResponse($status);
        $response
            ->getBody()
            ->write(json_encode(['error' => $message, 'status' => $status], JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json');
    }

    private function negotiate(string $accept): ?string
    {
        if (trim($accept) === '') {
            return 'json';
        }
        $ranges = [];
        foreach (explode(',', strtolower($accept)) as $part) {
            $parts = array_map('trim', explode(';', $part));
            $quality = 1.0;
            foreach (array_slice($parts, 1) as $parameter) {
                if (str_starts_with($parameter, 'q=')) {
                    $value = substr($parameter, 2);
                    $quality =
                        is_numeric($value) && (float) $value >= 0 && (float) $value <= 1
                            ? (float) $value
                            : 0;
                }
            }
            $ranges[] = [$parts[0], $quality];
        }
        $best = null;
        $bestQuality = 0;
        foreach (['application/json' => 'json', 'application/xml' => 'xml', 'application/yaml' => 'yaml'] as $media => $format) {
            $specificity = -1;
            $quality = 0;
            foreach ($ranges as [$range, $q]) {
                $level =
                    $range === $media
                        ? 2
                        : ($range === 'application/*'
                            ? 1
                            : ($range === '*/*'
                                ? 0
                                : -1));
                if ($level < 0) {
                    continue;
                }
                if ($level > $specificity || ($level === $specificity && $q > $quality)) {
                    $specificity = $level;
                    $quality = $q;
                }
            }
            if ($quality > $bestQuality) {
                $bestQuality = $quality;
                $best = $format;
            }
        }
        return $best;
    }

    // Explicit scalar types make JSON and XML semantically comparable (including null and []).
    private function node(string $name, mixed $value): string
    {
        $type = is_object($value) ? 'object' : (is_array($value)
            ? (array_is_list($value)
                ? 'array'
                : 'object')
            : (is_int($value)
                ? 'integer'
                : (is_float($value)
                    ? 'number'
                    : (is_bool($value)
                        ? 'boolean'
                        : ($value === null
                            ? 'null'
                            : 'string')))));
        $body = '';
        if (is_array($value) || is_object($value)) {
            foreach ($value as $key => $child) {
                $body .= $this->node(is_int($key) ? 'item' : (string) $key, $child);
            }
        } elseif ($value !== null) {
            $body = htmlspecialchars(
                is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
                ENT_XML1 | ENT_QUOTES,
                'UTF-8',
            );
        }
        return '<' . $name . ' type="' . $type . '">' . $body . '</' . $name . '>';
    }
}
