<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\GameModel;
use App\Model\GenreModel;
use App\Model\LocationModel;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class CatalogApiController
{
    public function __construct(private PDO $database, private ?array $user) {}

    // Return the session token used to protect editing requests.
    public function session(Request $request, Response $response): Response
    {
        if (!$this->user) {
            return $this->json($response, ['error' => 'Please log in to TableQuest first.'], 401);
        }

        if (empty($this->user['is_admin'])) {
            return $this->json(
                $response,
                ['error' => 'An administrator account is required.'],
                403,
            );
        }

        return $this->json($response, [
            'csrf' => $_SESSION['csrf'],
        ]);
    }

    // Keep the original bare game array; query parameters request a paginated envelope.
    public function index(Request $request, Response $response, array $args): Response
    {
        $resource = $args['resource'];

        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json($response, ['error' => 'Resource not found.'], 404);
        }

        $query = $request->getQueryParams();
        $allowed = ['page', 'limit', 'name', 'genre', 'sort', 'direction'];
        foreach ($query as $key => $value) {
            if (!in_array($key, $allowed, true) || !is_string($value)) {
                return $this->json($response, ['error' => 'Invalid query parameter.'], 400);
            }
        }
        $page = filter_var($query['page'] ?? '1', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);
        $limit = filter_var($query['limit'] ?? '2', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 50],
        ]);
        $sorts =
            $resource === 'games' ? ['id', 'name', 'priceCents', 'stock'] : ['id', 'name', 'area'];
        $sort = $query['sort'] ?? 'id';
        $direction = $query['direction'] ?? 'asc';
        if (
            $page === false ||
            $limit === false ||
            strlen($query['name'] ?? '') > 100 ||
            strlen($query['genre'] ?? '') > 64 ||
            !in_array($sort, $sorts, true) ||
            !in_array($direction, ['asc', 'desc'], true) ||
            ($resource !== 'games' && isset($query['genre']))
        ) {
            return $this->json($response, ['error' => 'Invalid collection parameters.'], 400);
        }
        if ($resource === 'games') {
            $result = GameModel::collection(
                $this->database,
                $query,
                $page,
                $limit,
                $sort,
                $direction,
            );
            $items = array_map(
                fn(array $row): array => $this->publicItem($row, 'games'),
                $result['rows'],
            );
            if ($query === []) {
                return $this->json($response, $items);
            }
            $total = $result['total'];
            $pages = (int) ceil($total / $limit);
            $link = static fn(int $number): string => $request->getUri()->getPath() .
                '?' .
                http_build_query(array_replace($query, ['page' => $number, 'limit' => $limit]));
            return $this->json($response, [
                'metadata' => [
                    'total_items' => $total,
                    'total_pages' => $pages,
                    'current_page' => $page,
                    'per_page' => $limit,
                ],
                'data' => $items,
                'links' => [
                    'self' => $link($page),
                    'first' => $link(1),
                    'previous' => $page > 1 ? $link($page - 1) : null,
                    'next' => $page < $pages ? $link($page + 1) : null,
                ],
            ]);
        }
        $rows = LocationModel::all($this->database);
        $items = [];
        foreach ($rows as $row) {
            $item = $this->publicItem($row, $resource);
            if (isset($query['name']) && stripos($item['name'], trim($query['name'])) === false) {
                continue;
            }
            $items[] = $item;
        }
        usort($items, static function ($a, $b) use ($sort, $direction) {
            $comparison = is_string($a[$sort])
                ? strcasecmp($a[$sort], $b[$sort])
                : $a[$sort] <=> $b[$sort];
            // ID breaks ties, making the ordering deterministic.
            $comparison = $comparison ?: $a['id'] <=> $b['id'];
            return $direction === 'asc' ? $comparison : -$comparison;
        });
        $total = count($items);
        $pages = (int) ceil($total / $limit);
        $link = static function (int $number) use ($request, $query, $limit): string {
            return $request->getUri()->getPath() .
                '?' .
                http_build_query(array_replace($query, ['page' => $number, 'limit' => $limit]));
        };
        return $this->json($response, [
            'metadata' => [
                'total_items' => $total,
                'total_pages' => $pages,
                'current_page' => $page,
                'per_page' => $limit,
            ],
            'data' => array_slice($items, ($page - 1) * $limit, $limit),
            'links' => [
                'self' => $link($page),
                'first' => $link(1),
                'previous' => $page > 1 ? $link($page - 1) : null,
                'next' => $page < $pages ? $link($page + 1) : null,
            ],
        ]);
    }

    // PUT edits a resource; PATCH changes stock or patio availability.
    public function update(Request $request, Response $response, array $args): Response
    {
        if (!$this->user) {
            return $this->json($response, ['error' => 'Please log in first.'], 401);
        }

        if (empty($this->user['is_admin'])) {
            return $this->json($response, ['error' => 'Administrator access required.'], 403);
        }

        $token = $request->getHeaderLine('X-CSRF-Token');

        if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
            return $this->json(
                $response,
                ['error' => 'Invalid session token. Refresh the client.'],
                403,
            );
        }

        $resource = $args['resource'];

        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json($response, ['error' => 'Resource not found.'], 404);
        }

        $contentType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));

        if (!in_array($contentType, \App\Service\Representation::TYPES, true)) {
            return $this->json($response, ['error' => 'Send application/json, application/xml or application/yaml.'], 415);
        }
        // Bound the read before parsing, including bodies without Content-Length.
        $request->getBody()->rewind();
        $raw = '';
        $stream = $request->getBody();
        // A stream may return fewer bytes than requested, so keep reading up to the cap.
        while (!$stream->eof() && strlen($raw) < 65537) {
            $chunk = $stream->read(65537 - strlen($raw));
            if ($chunk === '') {
                break;
            }
            $raw .= $chunk;
        }
        if (strlen($raw) > 65536) {
            return $this->json($response, ['error' => 'Request body exceeds 64 KiB.'], 413);
        }
        try {
            $object = \App\Service\Representation::decode($raw, $contentType);
        } catch (\InvalidArgumentException) {
            return $this->json($response, ['error' => 'Malformed body or invalid object structure.'], 400);
        }

        $input = (array) $object;
        $patch = $request->getMethod() === 'PATCH';
        $creating = $request->getMethod() === 'POST';
        $errors = [];
        $fields = $patch
            ? ($resource === 'games'
                ? ['stock']
                : ['patio'])
            : ($resource === 'games'
                ? ['name', 'genre', 'priceCents', 'stock', 'details']
                : ['name', 'area', 'address', 'patio', 'latitude', 'longitude']);
        if (array_diff(array_keys($input), $fields)) {
            $errors['body'] = 'Unknown fields are not accepted.';
        }
        $details = null;
        if (!$patch && $resource === 'games' && array_key_exists('details', $input)) {
            if (!($input['details'] instanceof \stdClass)) {
                $errors['details'] = 'Game details must be an object.';
            } else {
                $details = (array) $input['details'];
                $detailFields = [
                    'players',
                    'duration',
                    'publisher',
                    'languages',
                    'age',
                    'locations',
                    'description_en',
                    'description_fr',
                    'contents_en',
                    'contents_fr',
                    'new_genre',
                    'new_genre_fr',
                ];
                if (array_diff(array_keys($details), $detailFields)) {
                    $errors['details'] = 'Unknown game details are not accepted.';
                }
                foreach (['players', 'duration', 'publisher', 'languages', 'description_en',
                    'description_fr', 'contents_en', 'contents_fr', 'age', 'locations'] as $required) {
                    if (!array_key_exists($required, $details)) {
                        $errors[$required] = 'This game detail is required.';
                    }
                }
                foreach ($details as $key => $value) {
                    if ($key === 'age') {
                        if (!is_int($value) || $value < 0 || $value > 100) {
                            $errors[$key] = 'Age must be an integer between 0 and 100.';
                        }
                    } elseif ($key === 'locations') {
                        if (!is_array($value) || !array_is_list($value)) {
                            $errors[$key] = 'Locations must be a list of IDs.';
                        } else {
                            foreach ($value as $location) {
                                if (
                                    !is_int($location) ||
                                    !isset(\App\Model\Catalog::locations()[$location])
                                ) {
                                    $errors[$key] = 'Choose existing locations.';
                                }
                            }
                        }
                    } elseif (!is_string($value)) {
                        $errors[$key] = 'Text is required.';
                    } else {
                        $optional = in_array($key, ['new_genre', 'new_genre_fr'], true);
                        $maximum = $optional ? 80 :
                            ((str_starts_with($key, 'description') || str_starts_with($key, 'contents')) ? 4000 : 150);
                        if ((!$optional && trim($value) === '') || mb_strlen(trim($value)) > $maximum) {
                            $errors[$key] = "Enter text within the $maximum character limit.";
                        }
                    }
                }
            }
        }

        if (!$patch) {
            $textFields = $resource === 'games' ? ['name', 'genre'] : ['name', 'area', 'address'];

            foreach ($textFields as $field) {
                $maximum = $resource === 'games' ? ($field === 'genre' ? 64 : 150) : 255;
                if (
                    !isset($input[$field]) ||
                    !is_string($input[$field]) ||
                    strlen(trim($input[$field])) < 2 ||
                    mb_strlen(trim($input[$field])) > $maximum
                ) {
                    $errors[$field] = "$field must contain between 2 and $maximum characters.";
                }
            }

            if ($resource === 'games') {
                foreach (['priceCents', 'stock'] as $field) {
                    if (
                        !isset($input[$field]) ||
                        !is_int($input[$field]) ||
                        $input[$field] < 0 ||
                        $input[$field] > ($field === 'stock' ? \App\Model\GameModel::MAX_STOCK : \App\Model\GameModel::MAX_PRICE)
                    ) {
                        $errors[$field] = "$field must be a nonnegative integer.";
                    }
                }

                $genres = GenreModel::codes($this->database);

                if (
                    is_string($input['genre'] ?? null) &&
                    !in_array($input['genre'], $genres, true) &&
                    !(
                        is_string($details['new_genre'] ?? null) &&
                        trim($details['new_genre']) !== ''
                    )
                ) {
                    $errors['genre'] =
                        'Choose an existing genre, such as strategy, family, or party.';
                }
            }
        }

        if ($patch && $resource === 'games') {
            if (
                !isset($input['stock']) ||
                !is_int($input['stock']) ||
                $input['stock'] < 0 ||
                $input['stock'] > \App\Model\GameModel::MAX_STOCK
            ) {
                $errors['stock'] = 'Stock must be a nonnegative integer.';
            }
        }

        if ($resource === 'locations') {
    if (!array_key_exists('patio', $input) || !is_bool($input['patio'])) {
        $errors['patio'] = 'Patio must be true or false.';
    }

    if (!$patch) {
        $latitude = $input['latitude'] ?? null;
        $longitude = $input['longitude'] ?? null;

        if (($latitude === null) !== ($longitude === null)) {
            $errors['coordinates'] =
                'Provide both latitude and longitude, or leave both null.';
        }

        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            $value = $input[$field] ?? null;

            if ($value !== null && (
                (!is_int($value) && !is_float($value)) ||
                !is_finite((float) $value) ||
                abs((float) $value) > $limit
            )) {
                $errors[$field] =
                    "$field must be a number between -$limit and $limit.";
            }
        }
    }
}

        if ($errors !== []) {
            return $this->json(
                $response,
                [
                    'status' => 422,
                    'error' => 'Validation Failed',
                    'details' => $errors,
                ],
                422,
            );
        }

        // The website's full editor reuses the existing rich-game validation,
        // custom category handling and transaction, through the versioned API.
        if ($details !== null) {
            $id = $creating ? null : (int) $args['id'];
            if ($id) {
                if (!GameModel::find($this->database, $id)) {
                    return $this->json($response, ['error' => 'Game not found.'], 404);
                }
            }
            $form = $details;
            foreach (['name', 'genre', 'stock'] as $key) {
                $form[$key] = (string) $input[$key];
            }
            $form['price'] = (string) $input['priceCents'];
            $form['age'] = (string) ($details['age'] ?? '');
            foreach ($details['locations'] ?? [] as $location) {
                $form['location_' . $location] = 'yes';
            }
            unset($form['locations']);
            try {
                $id = GameModel::saveDetails($this->database, $id, $form);
            } catch (\InvalidArgumentException) {
                return $this->json(
                    $response,
                    ['error' => 'Check the required game details and field limits.'],
                    422,
                );
            }
            $game = GameModel::find($this->database, $id);
            if ($creating) {
                $response = $response->withHeader(
                    'Location',
                    rtrim($request->getUri()->getPath(), '/') . '/' . $id,
                );
            }
            return $this->json($response, $this->publicItem($game, 'games'), $creating ? 201 : 200);
        }

        if ($creating) {
            // Defaults keep the existing shop/detail templates compatible with API-created games.
            $stored =
                $resource === 'games'
                    ? [
                        'players' => '2–4',
                        'age' => 8,
                        'duration' => '30',
                        'publisher' => '',
                        'languages' => 'EN / FR',
                        'locations' => [],
                        'description_en' => '',
                        'description_fr' => '',
                        'contents_en' => '',
                        'contents_fr' => '',
                    ]
                    : ['color' => 'sage', 'accessible' => true];
        } else {
            $stored =
                $resource === 'games'
                    ? GameModel::find($this->database, (int) $args['id'])
                    : LocationModel::find($this->database, (int) $args['id']);
            if ($stored === null) {
                return $this->json($response, ['error' => 'Record not found.'], 404);
            }
        }

        if (!$patch) {
            foreach ($textFields as $field) {
                $stored[$field] = trim($input[$field]);
            }

            if ($resource === 'games') {
                // The database calls this field "price".
                $stored['price'] = $input['priceCents'];
            }
        }

        if ($resource === 'games') {
            $stored['stock'] = $input['stock'];
        } else {
            $stored['patio'] = $input['patio'];

            if (!$patch) {
                $stored['latitude'] = $input['latitude'] ?? null;
                $stored['longitude'] = $input['longitude'] ?? null;
            }
        }

        if ($resource === 'games') {
            if ($patch) {
                $id = (int) $args['id'];
                GameModel::updateStock($this->database, $id, $input['stock']);
            } else {
                $id = GameModel::save(
                    $this->database,
                    $creating ? null : (int) $args['id'],
                    $stored,
                );
            }
            if ($creating) {
                $response = $response->withHeader(
                    'Location',
                    rtrim($request->getUri()->getPath(), '/') . '/' . $id,
                );
            }
            return $this->json(
                $response,
                $this->publicItem(GameModel::find($this->database, $id), 'games'),
                $creating ? 201 : 200,
            );
        }
        $id = LocationModel::save($this->database, $creating ? null : (int) $args['id'], $stored);
        if ($creating) {
            $response = $response->withHeader(
                'Location',
                rtrim($request->getUri()->getPath(), '/') . '/' . $id,
            );
        }
        return $this->json(
            $response,
            $this->publicItem(array_replace($stored, ['id' => $id]), 'locations'),
            $creating ? 201 : 200,
        );
    }

    // Complete the planned public location membership read without changing existing GETs.
    public function locationGames(Request $request, Response $response, array $args): Response
    {
        if ($request->getQueryParams() !== []) {
            return $this->json($response, ['error' => 'Unknown query parameters.'], 400);
        }
        $id = (int) $args['id'];
        if (!LocationModel::find($this->database, $id)) {
            return $this->json($response, ['error' => 'Location not found.'], 404);
        }
        $items = [];
        foreach (GameModel::all($this->database) as $game) {
            if (in_array($id, $game['locations'], true)) {
                $items[] = $this->publicItem($game, 'games');
            }
        }
        return $this->json($response, $items);
    }
    public function show(Request $request, Response $response, array $args): Response
    {
        $resource = $args['resource'];
        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json($response, ['error' => 'Resource not found.'], 404);
        }
        $row =
            $resource === 'games'
                ? GameModel::find($this->database, (int) $args['id'])
                : LocationModel::find($this->database, (int) $args['id']);
        return $row === null
            ? $this->json($response, ['error' => 'Record not found.'], 404)
            : $this->json($response, $this->publicItem($row, $resource));
    }

    public function editor(Request $request, Response $response, array $args): Response
    {
        if (!$this->user) {
            return $this->json($response, ['error' => 'Please log in first.'], 401);
        }
        if (empty($this->user['is_admin'])) {
            return $this->json($response, ['error' => 'Administrator access required.'], 403);
        }
        $game = GameModel::find($this->database, (int) $args['id']);
        if (!$game) {
            return $this->json($response, ['error' => 'Game not found.'], 404);
        }
        unset($game['deleted']);
        return $this->json($response, $game);
    }

    public function image(Request $request, Response $response, array $args): Response
    {
        if (!$this->user) {
            return $this->json($response, ['error' => 'Please log in first.'], 401);
        }
        if (empty($this->user['is_admin'])) {
            return $this->json($response, ['error' => 'Administrator access required.'], 403);
        }
        $token = $request->getHeaderLine('X-CSRF-Token');
        if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
            return $this->json($response, ['error' => 'Invalid session token.'], 403);
        }
        if (!GameModel::find($this->database, (int) $args['id'])) {
            return $this->json($response, ['error' => 'Game not found.'], 404);
        }
        $file = $request->getUploadedFiles()['game_image'] ?? null;
        if (!($file instanceof \Psr\Http\Message\UploadedFileInterface)) {
            return $this->json($response, ['error' => 'Choose a JPEG, PNG or WebP image.'], 422);
        }
        $path = null;
        try {
            $path = \App\Service\GameImage::save($file);
            if (!$path) {
                return $this->json($response, ['error' => 'Choose an image.'], 422);
            }
            // Update just the image so a simultaneous stock update is preserved.
            if (!GameModel::updateImage($this->database, (int) $args['id'], $path)) {
                unlink(__DIR__ . '/../../public' . $path);
                return $this->json($response, ['error' => 'Game not found.'], 404);
            }
        } catch (\InvalidArgumentException) {
            return $this->json(
                $response,
                ['error' => 'Choose a JPEG, PNG or WebP image under 5 MB and 6000 pixels.'],
                422,
            );
        } catch (\Throwable $error) {
            if ($path) {
                unlink(__DIR__ . '/../../public' . $path);
            }
            throw $error;
        }
        return $this->json($response, ['image' => $path]);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        if (!$this->user) {
            return $this->json($response, ['error' => 'Please log in first.'], 401);
        }
        if (empty($this->user['is_admin'])) {
            return $this->json($response, ['error' => 'Administrator access required.'], 403);
        }
        $token = $request->getHeaderLine('X-CSRF-Token');
        if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
            return $this->json($response, ['error' => 'Invalid session token.'], 403);
        }
        $resource = $args['resource'];
        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json($response, ['error' => 'Resource not found.'], 404);
        }
        if ($resource === 'games') {
            GameModel::remove($this->database, (int) $args['id']);
            return $response->withStatus(204);
        }
        LocationModel::remove($this->database, (int) $args['id']);
        return $response->withStatus(204);
    }

    private function publicItem(array $row, string $resource): array
    {
        $data = $row;

        if ($resource === 'games') {
            return [
                'id' => (int) $row['id'],
                'name' => $data['name'],
                'priceCents' => (int) $data['price'],
                'genre' => $data['genre'],
                'stock' => (int) $data['stock'],
            ];
        }

        return [
            'id' => (int) $row['id'],
            'name' => $data['name'],
            'area' => $data['area'],
            'address' => $data['address'],
            'patio' => (bool) $data['patio'],
            'latitude' => isset($data['latitude'])
            ? (float) $data['latitude']
            : null,
        'longitude' => isset($data['longitude'])
            ? (float) $data['longitude']
            : null,
        ];
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response
            ->getBody()
            ->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
