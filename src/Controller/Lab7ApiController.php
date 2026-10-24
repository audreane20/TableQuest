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
        $allowed = ['page', 'limit', 'name', 'genre', 'sort', 'direction'];
        foreach ($query as $key => $value) {
            if (!in_array($key, $allowed, true) || !is_string($value)) {
                return $this->json($response, ['error'=>'Invalid query parameter.'], 400);
            }
        }
        $page = filter_var($query['page'] ?? '1', FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1, 'max_range'=>100000]]);
        $limit = filter_var($query['limit'] ?? '2', FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1, 'max_range'=>50]]);
        $sorts = $resource === 'games' ? ['id','name','priceCents','stock'] : ['id','name','area'];
        $sort = $query['sort'] ?? 'id';
        $direction = $query['direction'] ?? 'asc';
        if ($page === false || $limit === false || strlen($query['name'] ?? '') > 100
            || strlen($query['genre'] ?? '') > 64 || !in_array($sort, $sorts, true)
            || !in_array($direction, ['asc','desc'], true)
            || ($resource !== 'games' && isset($query['genre']))) {
            return $this->json($response, ['error'=>'Invalid collection parameters.'], 400);
        }
        // SQL identifiers come only from the resource allowlist. Values are bound.
        $rows = $this->database->query("SELECT id, data FROM $resource WHERE deleted = 0 ORDER BY id");
        $items = [];
        foreach ($rows as $row) {
            $item = $this->publicItem($row, $resource);
            if (isset($query['name']) && stripos($item['name'], trim($query['name'])) === false) continue;
            if (isset($query['genre']) && $query['genre'] !== '' && $item['genre'] !== $query['genre']) continue;
            $items[] = $item;
        }
        usort($items, static function ($a, $b) use ($sort, $direction) {
            $comparison = is_string($a[$sort]) ? strcasecmp($a[$sort], $b[$sort]) : $a[$sort] <=> $b[$sort];
            // ID breaks ties, making the ordering deterministic.
            $comparison = $comparison ?: $a['id'] <=> $b['id'];
            return $direction === 'asc' ? $comparison : -$comparison;
        });
        // Preserve the original Build 1 array when no collection controls are supplied.
        if ($resource === 'games' && $query === []) return $this->json($response, $items);
        $total = count($items);
        $pages = (int)ceil($total / $limit);
        $link = static function (int $number) use ($request, $query, $limit): string {
            return $request->getUri()->getPath().'?'.http_build_query(array_replace($query, ['page'=>$number, 'limit'=>$limit]));
        };
        return $this->json($response, [
            'metadata'=>['total_items'=>$total, 'total_pages'=>$pages, 'current_page'=>$page, 'per_page'=>$limit],
            'data'=>array_slice($items, ($page - 1) * $limit, $limit),
            'links'=>['self'=>$link($page), 'first'=>$link(1),
                'previous'=>$page > 1 ? $link($page - 1) : null,
                'next'=>$page < $pages ? $link($page + 1) : null],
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
        $creating = $request->getMethod() === 'POST';
        $errors = [];
        $fields = $patch ? ($resource === 'games' ? ['stock'] : ['patio'])
            : ($resource === 'games' ? ['name','genre','priceCents','stock'] : ['name','area','address','patio']);
        if (array_diff(array_keys($input), $fields)) $errors['body'] = 'Unknown fields are not accepted.';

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

        if ($creating) {
            // Defaults keep the existing shop/detail templates compatible with API-created games.
            $stored = $resource === 'games'
                ? ['players'=>'2–4','age'=>8,'duration'=>'30','color'=>'sage','symbol'=>'✦',
                   'publisher'=>'','languages'=>'EN / FR','locations'=>[],
                   'description_en'=>'','description_fr'=>'','contents_en'=>'','contents_fr'=>'']
                : ['color'=>'sage','accessible'=>true];
        } else {
            $statement = $this->database->prepare("SELECT id, data FROM $resource WHERE id = :id AND deleted = 0");
            $statement->execute(['id'=>(int)$args['id']]);
            $row = $statement->fetch();
            if ($row === false) return $this->json($response, ['error'=>'Record not found.'], 404);
            $stored = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);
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
        }

        $encoded = json_encode(
            $stored,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );

        if ($creating) {
            $save = $this->database->prepare("INSERT INTO $resource (data, deleted) VALUES (:data, 0)");
            $save->execute(['data'=>$encoded]);
            $id = (int)$this->database->lastInsertId();
            $response = $response->withHeader('Location', rtrim($request->getUri()->getPath(), '/').'/'.$id);
        } else {
            $id = (int)$args['id'];
            $save = $this->database->prepare("UPDATE $resource SET data = :data WHERE id = :id AND deleted = 0");
            $save->execute(['data'=>$encoded, 'id'=>$id]);
        }
        return $this->json($response, $this->publicItem(['id'=>$id,'data'=>$encoded], $resource), $creating ? 201 : 200);
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $resource = $args['resource'];
        if (!in_array($resource, ['games','locations'], true)) return $this->json($response, ['error'=>'Resource not found.'],404);
        $statement = $this->database->prepare("SELECT id, data FROM $resource WHERE id = :id AND deleted = 0");
        $statement->execute(['id'=>(int)$args['id']]);
        $row = $statement->fetch();
        return $row === false ? $this->json($response, ['error'=>'Record not found.'],404)
            : $this->json($response, $this->publicItem($row,$resource));
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        if (!$this->user) return $this->json($response, ['error'=>'Please log in first.'],401);
        if (empty($this->user['is_admin'])) return $this->json($response, ['error'=>'Administrator access required.'],403);
        $token = $request->getHeaderLine('X-CSRF-Token');
        if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '',$token)) return $this->json($response, ['error'=>'Invalid session token.'],403);
        $resource = $args['resource'];
        if (!in_array($resource,['games','locations'],true)) return $this->json($response,['error'=>'Resource not found.'],404);
        // Soft deletion preserves references in existing orders and reservations. Repeat DELETE is harmless.
        $statement = $this->database->prepare("UPDATE $resource SET deleted = 1 WHERE id = :id AND deleted = 0");
        $statement->execute(['id'=>(int)$args['id']]);
        return $response->withStatus(204);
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
