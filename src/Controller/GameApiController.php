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
        $rows = $this->database->query('SELECT id, data FROM games WHERE deleted = 0 ORDER BY id')->fetchAll();

        // An empty database result becomes [].
        $games = [];

        foreach ($rows as $row) {
            $games[] = $this->publicGame($row);
        }

        return $this->json($response, $games);
    }

    // GET /api/v1/games/{gameId}
    public function show(Request $request, Response $response, array $args
    ): Response {
        $statement = $this->database->prepare(
            'SELECT id, data FROM games
             WHERE id = :id AND deleted = 0'
        );

        $statement->execute([
            'id' => (int) $args['gameId'],
        ]);

        $row = $statement->fetch();

        if ($row === false) {
            return $this->json($response, ['error' => 'Game not found'], 404
            );
        }

        return $this->json($response, $this->publicGame($row));
    }

    // Convert stored data into the documented public API object.
    private function publicGame(array $row): array
    {
        $data = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $row['id'],
            'name' => $data['name'],
            'priceCents' => (int) $data['price'],
            'genre' => $data['genre'],
            'stock' => (int) $data['stock'],
        ];
    }

    private function json(Response $response, array $data, int $status = 200
    ): Response {
        $response->getBody()->write(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        );

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($status);
    }
}