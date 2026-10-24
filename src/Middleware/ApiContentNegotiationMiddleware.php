<?php
declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ApiContentNegotiationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private string $basePath
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $path = $request->getUri()->getPath();
        $apiPath = rtrim($this->basePath, '/') . '/api';

        // Apply these checks only to API requests.
        if ($path !== $apiPath && !str_starts_with($path, $apiPath . '/')) {
            return $handler->handle($request);
        }

        if (!$this->acceptsJson($request->getHeaderLine('Accept'))) {
            return $this->error(
                406,
                'Not Acceptable. This API only provides application/json.'
            );
        }

        $method = strtoupper($request->getMethod());

        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $contentType = strtolower(trim(
                explode(';', $request->getHeaderLine('Content-Type'), 2)[0]
            ));

            if ($contentType !== 'application/json') {
                return $this->error(
                    415,
                    'Unsupported Media Type. Please send application/json.'
                );
            }
        }

        return $handler->handle($request);
    }

    private function acceptsJson(string $accept): bool
    {
        // An omitted Accept header permits any response format.
        if (trim($accept) === '') {
            return true;
        }

        $bestSpecificity = -1;
        $bestQuality = 0.0;

        foreach (explode(',', $accept) as $entry) {
            $parts = explode(';', strtolower(trim($entry)));
            $mediaType = trim(array_shift($parts));

            $specificity = match ($mediaType) {
                'application/json' => 2,
                'application/*' => 1,
                '*/*' => 0,
                default => -1,
            };

            if ($specificity < 0) {
                continue;
            }

            $quality = 1.0;

            foreach ($parts as $parameter) {
                $pair = explode('=', trim($parameter), 2);

                if (trim($pair[0]) === 'q') {
                    $value = trim($pair[1] ?? '');
                    $quality = is_numeric($value) ? (float) $value : 0.0;

                    if ($quality < 0 || $quality > 1) {
                        $quality = 0.0;
                    }
                }
            }

            // A specific JSON rule takes priority over a wildcard.
            if ($specificity > $bestSpecificity) {
                $bestSpecificity = $specificity;
                $bestQuality = $quality;
            } elseif ($specificity === $bestSpecificity) {
                $bestQuality = max($bestQuality, $quality);
            }
        }

        return $bestQuality > 0;
    }

    private function error(int $status, string $message): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status);

        $response->getBody()->write(json_encode(
            [
                'status' => $status,
                'error' => $message,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ));

        return $response->withHeader(
            'Content-Type',
            'application/json; charset=UTF-8'
        );
    }
}