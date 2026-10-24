<?php

declare(strict_types=1);

namespace App\Controller;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class Lab7ApiController
{
    public function __construct(
        private PDO $database,
        private ?array $user
    ) {
    }

    // Return the session token used to protect editing requests.
    public function session(Request $request, Response $response): Response
    {
        if (!$this->user) {
            return $this->json(
                $response,
                ['error' => 'Please log in to TableQuest first.'],
                401
            );
        }

        if (empty($this->user['is_admin'])) {
            return $this->json(
                $response,
                ['error' => 'An administrator account is required.'],
                403
            );
        }

        return $this->json($response, [
            'csrf' => $_SESSION['csrf'],
        ]);
    }

    // Read a filtered and paginated collection.
    public function index(
        Request $request,
        Response $response,
        array $args
    ): Response {
        $resource = $args['resource'];

        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json(
                $response,
                ['error' => 'Resource not found.'],
                404
            );
        }

        $query = $request->getQueryParams();

        $page = filter_var(
            $query['page'] ?? 1,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 100000]]
        );

        $limit = filter_var(
            $query['limit'] ?? 2,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 50]]
        );

        if (
            $page === false ||
            $limit === false ||
            !is_string($query['name'] ?? '')
        ) {
            return $this->json(
                $response,
                ['error' => 'Invalid page, limit, or name parameter.'],
                400
            );
        }

        $filter = trim($query['name'] ?? '');

        // The table name is restricted to the whitelist above.
        $statement = $this->database->query(
            "SELECT id, data
             FROM $resource
             WHERE deleted = 0
             ORDER BY id"
        );

        $items = [];

        foreach ($statement as $row) {
            $item = $this->publicItem($row, $resource);

            if (
                $filter !== '' &&
                stripos($item['name'], $filter) === false
            ) {
                continue;
            }

            $items[] = $item;
        }

        $total = count($items);
        $offset = ($page - 1) * $limit;

        return $this->json($response, [
            'metadata' => [
                'total_items' => $total,
                'total_pages' => (int) ceil($total / $limit),
                'current_page' => $page,
                'per_page' => $limit,
            ],
            'data' => array_slice($items, $offset, $limit),
        ]);
    }

    // PUT edits a resource; PATCH changes stock or patio availability.
    public function update(
        Request $request,
        Response $response,
        array $args
    ): Response {
        if (!$this->user) {
            return $this->json(
                $response,
                ['error' => 'Please log in first.'],
                401
            );
        }

        if (empty($this->user['is_admin'])) {
            return $this->json(
                $response,
                ['error' => 'Administrator access required.'],
                403
            );
        }

        $token = $request->getHeaderLine('X-CSRF-Token');

        if (
            $token === '' ||
            !hash_equals($_SESSION['csrf'] ?? '', $token)
        ) {
            return $this->json(
                $response,
                ['error' => 'Invalid session token. Refresh the client.'],
                403
            );
        }

        $resource = $args['resource'];

        if (!in_array($resource, ['games', 'locations'], true)) {
            return $this->json(
                $response,
                ['error' => 'Resource not found.'],
                404
            );
        }

        $contentType = strtolower(
            trim(explode(';', $request->getHeaderLine('Content-Type'))[0])
        );

        if ($contentType !== 'application/json') {
            return $this->json(
                $response,
                ['error' => 'Send application/json.'],
                415
            );
        }

        // Read and decode the JSON body ourselves.
        $request->getBody()->rewind();
        $raw = $request->getBody()->getContents();

        try {
            $object = json_decode(
                $raw,
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $exception) {
            return $this->json(
                $response,
                ['error' => 'Malformed JSON.'],
                400
            );
        }

        if (!$object instanceof \stdClass) {
            return $this->json(
                $response,
                ['error' => 'The JSON body must be an object.'],
                400
            );
        }

        $input = (array) $object;
        $patch = $request->getMethod() === 'PATCH';
        $errors = [];

        if (!$patch) {
            $textFields = $resource === 'games'
                ? ['name', 'genre']
                : ['name', 'area', 'address'];

            foreach ($textFields as $field) {
                if (
                    !isset($input[$field]) ||
                    !is_string($input[$field]) ||
                    strlen(trim($input[$field])) < 2 ||
                    strlen(trim($input[$field])) > 255
                ) {
                    $errors[$field] =
                        "$field must contain between 2 and 255 characters.";
                }
            }

            if ($resource === 'games') {
                foreach (['priceCents', 'stock'] as $field) {
                    if (
                        !isset($input[$field]) ||
                        !is_int($input[$field]) ||
                        $input[$field] < 0 ||
                        $input[$field] > 100000000
                    ) {
                        $errors[$field] =
                            "$field must be a nonnegative integer.";
                    }
                }

                $genres = $this->database
                    ->query('SELECT code FROM genres')
                    ->fetchAll(PDO::FETCH_COLUMN);

                if (
                    is_string($input['genre'] ?? null) &&
                    !in_array($input['genre'], $genres, true)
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
                $input['stock'] > 100000000
            ) {
                $errors['stock'] =
                    'Stock must be a nonnegative integer.';
            }
        }

        if ($resource === 'locations') {
            if (
                !array_key_exists('patio', $input) ||
                !is_bool($input['patio'])
            ) {
                $errors['patio'] = 'Patio must be true or false.';
            }
        }

        if ($errors !== []) {
            return $this->json($response, [
                'status' => 422,
                'error' => 'Validation Failed',
                'details' => $errors,
            ], 422);
        }

        $statement = $this->database->prepare(
            "SELECT id, data
             FROM $resource
             WHERE id = :id AND deleted = 0"
        );

        $statement->execute(['id' => (int) $args['id']]);
        $row = $statement->fetch();

        if ($row === false) {
            return $this->json(
                $response,
                ['error' => 'Record not found.'],
                404
            );
        }

        // Preserve fields that are not exposed in this editing form.
        $stored = json_decode(
            $row['data'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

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
        }

        $encoded = json_encode(
            $stored,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );

        $save = $this->database->prepare(
            "UPDATE $resource
             SET data = :data
             WHERE id = :id AND deleted = 0"
        );

        $save->execute([
            'data' => $encoded,
            'id' => (int) $args['id'],
        ]);

        return $this->json(
            $response,
            $this->publicItem(
                ['id' => $args['id'], 'data' => $encoded],
                $resource
            )
        );
    }

    private function publicItem(array $row, string $resource): array
    {
        $data = json_decode(
            $row['data'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if ($resource === 'games') {
            return [
                'id' => (int) $row['id'],
                'name' => $data['name'],
                'genre' => $data['genre'],
                'priceCents' => (int) $data['price'],
                'stock' => (int) $data['stock'],
            ];
        }

        return [
            'id' => (int) $row['id'],
            'name' => $data['name'],
            'area' => $data['area'],
            'address' => $data['address'],
            'patio' => (bool) $data['patio'],
        ];
    }

    private function json(
        Response $response,
        array $data,
        int $status = 200
    ): Response {
        $response->getBody()->write(
            json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            )
        );

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($status);
    }
}