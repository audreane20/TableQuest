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

final class OrderWriteApiController
{
    public function __construct(private PDO $database)
    {
    }

    public function store(Request $request, Response $response): Response
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            return $this->error(
                $response,
                401,
                'You must log in to create an order.'
            );
        }

        // Decode directly so malformed JSON produces a clear 400 response.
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

        // Copy only supported fields; ownership and totals are server-controlled.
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

        $orders = new OrderModel($this->database);

        try {
            // Keep the existing checkout rules and price calculations.
            $data = $orders->validate($data);
            $quote = $orders->quote($userId, $data);

            $confirmation = $orders->place(
                $userId,
                $data,
                bin2hex(random_bytes(32)),
                $quote['fingerprint']
            );
        } catch (InvalidArgumentException $exception) {
            $reason = $exception->getMessage();

            if (in_array($reason, ['checkout_stock', 'checkout_changed'], true)) {
                return $this->error(
                    $response,
                    409,
                    'The cart or stock changed. Review your cart and try again.'
                );
            }

            if ($reason === 'login_required') {
                return $this->error(
                    $response,
                    401,
                    'You must log in to create an order.'
                );
            }

            $details = match ($reason) {
                'checkout_empty' => [
                    'cart' => 'Add at least one game to your cart.',
                ],
                'checkout_limit' => [
                    'cart' => 'The cart exceeds the allowed order total.',
                ],
                'checkout_promo_error' => [
                    'promo' => 'The promo code is invalid.',
                ],
                'checkout_quebec' => [
                    'province' => 'province must be QC.',
                ],
                default => [
                    'order' => 'The order does not satisfy the checkout rules.',
                ],
            };

            return $this->error(
                $response,
                422,
                'Validation Failed',
                $details
            );
        }

        return $this->json($response, [
            'message' => 'Order created successfully.',
            'confirmation' => $confirmation,
        ], 201);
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