<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\OrderModel;
use App\Validation\OrderInputValidator;
use InvalidArgumentException;
use JsonException;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Throwable;

final class OrderUpdateApiController
{
    public function __construct(private PDO $database)
    {
    }

    public function update(
        Request $request,
        Response $response,
        array $args
    ): Response {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            return $this->error(
                $response,
                401,
                'You must log in to update an order.'
            );
        }

        try {
            $decoded = json_decode(
                (string) $request->getBody(),
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            return $this->error(
                $response,
                400,
                'Malformed JSON payload.'
            );
        }

        if (!$decoded instanceof \stdClass) {
            return $this->error(
                $response,
                400,
                'The JSON payload must be an object.'
            );
        }

        $input = (array) $decoded;
        $errors = OrderInputValidator::validate($input);

        if ($errors !== []) {
            return $this->error(
                $response,
                422,
                'Validation Failed',
                $errors
            );
        }

        $fields = [
            'name', 'email', 'phone', 'address', 'apartment',
            'city', 'province', 'postal', 'comments', 'method',
            'promo', 'place_id', 'billing_same',
            'billing_address', 'billing_apartment', 'billing_city',
            'billing_province', 'billing_postal', 'billing_place_id',
            'language',
        ];

        $data = [];

        foreach ($fields as $field) {
            if (isset($input[$field])) {
                $data[$field] = trim($input[$field]);
            }
        }

        foreach (
            ['province', 'postal', 'billing_province', 'billing_postal', 'promo']
            as $field
        ) {
            if (isset($data[$field])) {
                $data[$field] = strtoupper($data[$field]);
            }
        }

        try {
            $data = (new OrderModel($this->database))->validate($data);
        } catch (InvalidArgumentException $exception) {
            return $this->error(
                $response,
                422,
                'Validation Failed',
                ['order' => 'The order does not satisfy the checkout rules.']
            );
        }

        $confirmation = $args['confirmation'];

        $this->database->beginTransaction();

        try {
            $lock = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME)
                === 'mysql'
                ? ' FOR UPDATE'
                : '';

            $query = $this->database->prepare(
                'SELECT id, confirmation, status, details, total, created_at
                 FROM orders
                 WHERE confirmation = :confirmation
                   AND user_id = :user_id' . $lock
            );

            $query->execute([
                'confirmation' => $confirmation,
                'user_id' => $userId,
            ]);

            $order = $query->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                $this->database->rollBack();

                return $this->error(
                    $response,
                    404,
                    'Order not found.'
                );
            }

            if ($order['status'] !== 'Processing') {
                $this->database->rollBack();

                return $this->error(
                    $response,
                    409,
                    'Only Processing orders can be updated.'
                );
            }

            $existing = json_decode(
                $order['details'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            // These options affect the saved price and cannot change here.
            if (
                $data['method'] !== ($existing['method'] ?? '')
                || $data['promo'] !== ($existing['promo'] ?? '')
            ) {
                $this->database->rollBack();

                return $this->error(
                    $response,
                    422,
                    'Validation Failed',
                    [
                        'order' =>
                            'Keep the original method and promo when updating contact details.',
                    ]
                );
            }

            $updatedAt = date('Y-m-d H:i:s');

            $update = $this->database->prepare(
                'UPDATE orders
                 SET details = :details, updated_at = :updated_at
                 WHERE id = :id AND user_id = :user_id'
            );

            $update->execute([
                'details' => json_encode(
                    $data,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'updated_at' => $updatedAt,
                'id' => $order['id'],
                'user_id' => $userId,
            ]);

            // Keep unsent customer notifications aligned with the new email.
            $notifications = $this->database->prepare(
                "UPDATE order_notifications
                 SET email = :email
                 WHERE order_id = :order_id
                   AND kind = 'customer'
                   AND status = 'pending'"
            );

            $notifications->execute([
                'email' => $data['email'],
                'order_id' => $order['id'],
            ]);

            $this->database->commit();

            return $this->json($response, [
                'message' => 'Order updated successfully.',
                'data' => [
                    'id' => (int) $order['id'],
                    'confirmation' => $order['confirmation'],
                    'status' => $order['status'],
                    'total' => (int) $order['total'],
                    'created_at' => $order['created_at'],
                    'updated_at' => $updatedAt,
                    'details' => $data,
                ],
            ]);
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    private function error(
        Response $response,
        int $status,
        string $message,
        array $details = []
    ): Response {
        $body = [
            'status' => $status,
            'error' => $message,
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
        $response->getBody()->write(json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=UTF-8')
            ->withStatus($status);
    }
}