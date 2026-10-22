<?php
declare(strict_types=1);

namespace App\Controller;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class GameApiController
{
    public function __construct(private PDO $database)
    {
    }

    // GET /api/v1/games
    public function index(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();

        // Validate pagination before using it in calculations.
        $page = $this->positiveInteger($query['page'] ?? '1');
        $limit = $this->positiveInteger($query['limit'] ?? '5');

        if (
            $page === null ||
            $limit === null ||
            $limit > 50
        ) {
            return $this->error(
                $response,
                400,
                'page must be a positive integer; limit must be between 1 and 50.'
            );
        }

        // Prevent an integer overflow for an excessively large page.
        if ($page - 1 > intdiv(PHP_INT_MAX, $limit)) {
            return $this->error($response, 400, 'page is too large.');
        }

        $offset = ($page - 1) * $limit;

        // Exclude games that have been soft-deleted.
        $conditions = ['deleted = 0'];
        $parameters = [];

        // Game fields are stored inside the data JSON column.
        if (isset($query['genre'])) {
            if (!is_string($query['genre']) || trim($query['genre']) === '') {
                return $this->error(
                    $response,
                    400,
                    'genre must be a non-empty string.'
                );
            }

            $conditions[] =
                "JSON_UNQUOTE(JSON_EXTRACT(data, '$.genre')) = :genre";

            $parameters['genre'] = trim($query['genre']);
        }

        if (isset($query['inStock'])) {
            if (
                !is_string($query['inStock']) ||
                !in_array($query['inStock'], ['true', 'false'], true)
            ) {
                return $this->error(
                    $response,
                    400,
                    'inStock must be true or false.'
                );
            }

            $stockExpression =
                "CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.stock')) AS SIGNED)";

            $conditions[] = $query['inStock'] === 'true'
                ? "$stockExpression > 0"
                : "$stockExpression = 0";
        }

        $whereSql = 'WHERE ' . implode(' AND ', $conditions);

        // Count every matching game, before pagination.
        $count = $this->database->prepare(
            "SELECT COUNT(*) FROM games $whereSql"
        );

        $count->execute($parameters);
        $totalItems = (int) $count->fetchColumn();

        // Return only the requested page, in a predictable order.
        $statement = $this->database->prepare(
            "SELECT id, data
             FROM games
             $whereSql
             ORDER BY id
             LIMIT :limit OFFSET :offset"
        );

        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }

        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $games = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $games[] = $this->publicGame($row);
        }

        return $this->json($response, [
            'metadata' => [
                'total_items' => $totalItems,
                'total_pages' => (int) ceil($totalItems / $limit),
                'current_page' => $page,
                'per_page' => $limit
            ],
            'data' => $games
        ]);
    }

    // GET /api/v1/games/{gameId}
    public function show(
        Request $request,
        Response $response,
        array $args
    ): Response {
        $row = $this->findGame((int) $args['gameId']);

        if ($row === false) {
            return $this->error($response, 404, 'Game not found');
        }

        return $this->json($response, $this->publicGame($row));
    }

    // POST /api/v1/games
    public function create(Request $request, Response $response): Response
    {
        $input = $this->readInput($request);

        if ($input === null) {
            return $this->error(
                $response,
                400,
                'Send a valid JSON object.'
            );
        }

        $errors = $this->validateInput($input);

        if ($errors !== []) {
            return $this->error(
                $response,
                422,
                'Validation Failed',
                $errors
            );
        }

        // Supply defaults for the additional storefront fields.
        $data = [
            'name' => trim($input['name']),
            'price' => $input['priceCents'],
            'genre' => trim($input['genre']),
            'stock' => $input['stock'],
            'players' => '',
            'age' => 0,
            'duration' => '',
            'color' => 'ochre',
            'symbol' => '✦',
            'publisher' => '',
            'languages' => '',
            'locations' => [],
            'description_en' => '',
            'description_fr' => '',
            'contents_en' => '',
            'contents_fr' => ''
        ];

        $statement = $this->database->prepare(
            'INSERT INTO games (data, deleted) VALUES (:data, 0)'
        );

        $statement->execute([
            'data' => json_encode($data, JSON_THROW_ON_ERROR)
        ]);

        $id = (int) $this->database->lastInsertId();

        return $this->json(
            $response,
            ['id' => $id] + $this->editableGame($input),
            201
        );
    }

    // PUT /api/v1/games/{gameId}
    public function update(
        Request $request,
        Response $response,
        array $args
    ): Response {
        $input = $this->readInput($request);

        if ($input === null) {
            return $this->error(
                $response,
                400,
                'Send a valid JSON object.'
            );
        }

        $errors = $this->validateInput($input);

        if ($errors !== []) {
            return $this->error(
                $response,
                422,
                'Validation Failed',
                $errors
            );
        }

        $id = (int) $args['gameId'];
        $row = $this->findGame($id);

        if ($row === false) {
            return $this->error($response, 404, 'Game not found');
        }

        // Preserve fields outside the editable API representation.
        $data = json_decode(
            $row['data'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $data['name'] = trim($input['name']);
        $data['price'] = $input['priceCents'];
        $data['genre'] = trim($input['genre']);
        $data['stock'] = $input['stock'];

        $statement = $this->database->prepare(
            'UPDATE games
             SET data = :data
             WHERE id = :id AND deleted = 0'
        );

        $statement->execute([
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'id' => $id
        ]);

        return $this->json(
            $response,
            ['id' => $id] + $this->editableGame($input)
        );
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $result = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        return $result === false ? null : $result;
    }

    private function readInput(Request $request): ?array
    {
        $body = $request->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        try {
            $input = json_decode(
                $body->getContents(),
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $exception) {
            return null;
        }

        // Reject arrays, numbers, strings, and null as the main body.
        if (!$input instanceof \stdClass) {
            return null;
        }

        return get_object_vars($input);
    }

    private function validateInput(array $input): array
    {
        $errors = [];

        foreach (['name', 'genre'] as $field) {
            if (
                !isset($input[$field]) ||
                !is_string($input[$field])
            ) {
                $errors[$field] = "$field is required and must be a string.";
                continue;
            }

            // Count Unicode characters without requiring mbstring.
            $length = preg_match_all('/./us', trim($input[$field]));

            if ($length < 2 || $length > 255) {
                $errors[$field] = "$field must contain 2 to 255 characters.";
            }
        }

        foreach (['priceCents', 'stock'] as $field) {
            if (
                !isset($input[$field]) ||
                !is_int($input[$field]) ||
                $input[$field] < 0
            ) {
                $errors[$field] =
                    "$field is required and must be a non-negative integer.";
            }
        }

        return $errors;
    }

    private function findGame(int $id): array|false
    {
        $statement = $this->database->prepare(
            'SELECT id, data
             FROM games
             WHERE id = :id AND deleted = 0'
        );

        $statement->execute(['id' => $id]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    private function publicGame(array $row): array
    {
        $data = json_decode(
            $row['data'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        return [
            'id' => (int) $row['id'],
            'name' => $data['name'],
            'priceCents' => (int) $data['price'],
            'genre' => $data['genre'],
            'stock' => (int) $data['stock']
        ];
    }

    private function editableGame(array $input): array
    {
        return [
            'name' => trim($input['name']),
            'priceCents' => $input['priceCents'],
            'genre' => trim($input['genre']),
            'stock' => $input['stock']
        ];
    }

    private function error(
        Response $response,
        int $status,
        string $message,
        array $details = []
    ): Response {
        $body = [
            'status' => $status,
            'error' => $message
        ];

        if ($details !== []) {
            $body['details'] = $details;
        }

        return $this->json($response, $body, $status);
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