<?php
declare(strict_types=1);

namespace App\Controller;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class OrderApiController
{
    public function __construct(private PDO $database)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            return $this->json(
                $response,
                ['error' => 'You must log in to view your orders.'],
                401
            );
        }

        $params = $request->getQueryParams();

        // Validate the optional status filter.
        $status = $params['status'] ?? '';

        if (!is_string($status) || strlen(trim($status)) > 30) {
            return $this->json(
                $response,
                ['error' => 'status must be a string of at most 30 characters.'],
                400
            );
        }

        $status = trim($status);

        // Validate the optional confirmation-code filter.
        $confirmation = $params['confirmation'] ?? '';

        if (!is_string($confirmation)) {
            return $this->json(
                $response,
                ['error' => 'confirmation must be a string.'],
                400
            );
        }

        $confirmation = strtoupper(trim($confirmation));

        if (
            $confirmation !== ''
            && !preg_match('/^TQ-[A-F0-9]{16}$/D', $confirmation)
        ) {
            return $this->json(
                $response,
                ['error' => 'confirmation must be TQ- followed by 16 hexadecimal characters.'],
                400
            );
        }

        // Validate pagination.
        $page = filter_var($params['page'] ?? 1, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        $limit = filter_var($params['limit'] ?? 10, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100],
        ]);

        if ($page === false || $limit === false) {
            return $this->json(
                $response,
                ['error' => 'page must be positive; limit must be between 1 and 100.'],
                400
            );
        }

        // Restrict results to the logged-in user.
        $where = ' WHERE user_id = :user_id';
        $filters = [];

        if ($status !== '') {
            $where .= ' AND status = :status';
            $filters[':status'] = $status;
        }

        if ($confirmation !== '') {
            $where .= ' AND confirmation = :confirmation';
            $filters[':confirmation'] = $confirmation;
        }

        // Count orders using the same filters as the list query.
        $count = $this->database->prepare(
            'SELECT COUNT(*) FROM orders' . $where
        );

        $count->bindValue(':user_id', $userId, PDO::PARAM_INT);

        foreach ($filters as $parameter => $value) {
            $count->bindValue($parameter, $value, PDO::PARAM_STR);
        }

        $count->execute();
        $total = (int) $count->fetchColumn();

        $totalPages = (int) ceil($total / $limit);
        $orders = [];

        // Return an empty list if the requested page has no results.
        if ($page <= $totalPages) {
            $query = $this->database->prepare(
                'SELECT id, confirmation, status, total, created_at
                 FROM orders' . $where . '
                 ORDER BY id DESC
                 LIMIT :limit OFFSET :offset'
            );

            $query->bindValue(':user_id', $userId, PDO::PARAM_INT);

            foreach ($filters as $parameter => $value) {
                $query->bindValue($parameter, $value, PDO::PARAM_STR);
            }

            $query->bindValue(':limit', $limit, PDO::PARAM_INT);
            $query->bindValue(
                ':offset',
                ($page - 1) * $limit,
                PDO::PARAM_INT
            );

            $query->execute();
            $orders = $query->fetchAll(PDO::FETCH_ASSOC);
        }

        return $this->json($response, [
            'metadata' => [
                'total_items' => $total,
                'total_pages' => $totalPages,
                'current_page' => $page,
                'per_page' => $limit,
            ],
            'data' => $orders,
        ]);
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