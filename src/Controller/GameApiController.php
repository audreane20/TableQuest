<?php
declare(strict_types=1);

namespace App\Controller;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class GameApiController
{
    public function __construct(private PDO $database) {}

    public function index(Request $request, Response $response): Response
    {
        $rows = \App\Model\GameModel::publicRows($this->database);

        // Keep an empty catalogue as [] so the client can still loop over it.
        $games = [];

        foreach ($rows as $row) {
            $games[] = $this->publicGame($row);
        }

        return $this->json($response, $games);
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $row = \App\Model\GameModel::find($this->database, (int) $args['gameId']);

        if ($row === null) {
            return $this->json($response, ['error' => 'Game not found'], 404);
        }

        return $this->json($response, $this->publicGame($row));
    }

    // Only send the fields the Build 1 game page uses.
    private function publicGame(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'priceCents' => (int) $row['price'],
            'genre' => $row['genre'],
            'stock' => (int) $row['stock'],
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
