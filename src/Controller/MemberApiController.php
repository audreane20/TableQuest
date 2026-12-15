<?php
declare(strict_types=1);
namespace App\Controller;

use App\Model\{MemberApiModel, OrderModel, ProfileModel, ReservationModel};
use App\Service\Representation;
use PDO;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

final class MemberApiController
{
    private MemberApiModel $records;
    public function __construct(private PDO $db, private ?array $user, private ?\App\Service\ReservationNotifier $reservationNotifier = null)
    {
        $this->records = new MemberApiModel($db);
    }

    public function handle(Request $request, Response $response, array $args = []): Response
    {
        if (!$this->user || !empty($this->user['blocked'])) {
            return $this->json($response, ['error' => 'Please log in first.'], 401);
        }
        // Check access for HEAD just like GET. We drop the body later.
        $method = $request->getMethod() === 'HEAD' ? 'GET' : $request->getMethod();
        if ($method !== 'GET') {
            $token = $request->getHeaderLine('X-CSRF-Token');
            if ($token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
                return $this->json($response, ['error' => 'Invalid session token.'], 403);
            }
        }
        $resource = $args['resource'] ?? 'session';
        if ($resource === 'session') {
            return $this->json($response, ['id' => (int) $this->user['id'], 'role' => empty($this->user['is_admin']) ? 'customer' : 'administrator', 'csrf' => $_SESSION['csrf']]);
        }
        if ($method === 'GET' && $request->getQueryParams() !== [] && (isset($args['id']) || $resource === 'cart')) {
            return $this->json($response, ['error' => 'Unknown query parameters.'], 400);
        }
        try {
            if ($resource === 'cart') {
                $profile = new ProfileModel($this->db);
                if ($method === 'PUT') {
                    $input = $this->body($request);
                    if (array_diff(array_keys($input), ['game_id', 'quantity']) || !is_int($input['game_id'] ?? null) || $input['game_id'] < 1 || !is_int($input['quantity'] ?? null) || $input['quantity'] < 0 || $input['quantity'] > 100000) {
                        return $this->json($response, ['error' => 'Use a positive integer game_id and integer quantity from 0 to 100000.'], 422);
                    }
                    $profile->changeCart((int) $this->user['id'], $input['game_id'], $input['quantity']);
                }
                $items = [];
                foreach ($profile->cart((int) $this->user['id']) as $id => $quantity) {
                    $items[] = ['game_id' => (int) $id, 'quantity' => (int) $quantity];
                }
                return $this->json($response, $items);
            }
            if ($method === 'GET' && !isset($args['id'])) {
                return $this->collection($request, $response, $resource);
            }
            if ($resource === 'orders') {
                return $this->orders($request, $response, $args);
            }
            $bookings = new ReservationModel($this->db);
            // PUT checks ownership inside the transaction because staff can reassign a booking.
            $row = isset($args['id']) && $method !== 'PUT'
                ? $this->records->reservation((int) $args['id'], $this->user['owner_token'])
                : null;
            if (isset($args['id']) && $method !== 'PUT' && !$row) {
                return $this->json($response, ['error' => 'Reservation not found.'], 404);
            }
            if ($method === 'GET') {
                return $this->json($response, $row);
            }
            if ($method === 'DELETE') {
                $before = $this->reservationNotifier?->snapshot((int) $args['id']);
                $bookings->cancel((int) $args['id'], $this->user['owner_token']);
                $this->reservationNotifier?->changed($before, (int) $args['id'], $_SESSION['lang'] ?? 'en', !empty($this->user['is_admin']));
                return $response->withStatus(204);
            }
            $input = $this->body($request);
            $required = ['location_id', 'seating', 'date', 'time', 'guests', 'name', 'email', 'phone'];
            if (array_diff(array_keys($input), [...$required, 'requests', 'seating_preference']) || array_diff($required, array_keys($input))) {
                return $this->json($response, ['error' => 'Missing or unknown reservation fields.'], 422);
            }
            foreach ($input as $key => $value) {
                if (in_array($key, ['location_id', 'guests'], true) ? !is_int($value) : !is_string($value)) {
                    return $this->json($response, ['error' => 'Invalid reservation field type.'], 422);
                }
            }
            if (!self::validDate($input['date'])) {
                return $this->json($response, ['error' => 'Invalid reservation date.'], 422);
            }
            if ($method === 'POST') {
                $code = $bookings->book($input, $this->user['owner_token']);
                $this->reservationNotifier?->changed(null, $code, $_SESSION['lang'] ?? 'en', !empty($this->user['is_admin']));
                $row = $this->records->createdReservation($code, $this->user['owner_token']);
                $location = rtrim($request->getUri()->getPath(), '/') . '/' . $row['id'];
                return $this->json($response->withHeader('Location', $location), $row, 201);
            }
            $before = $this->reservationNotifier?->snapshot((int) $args['id']);
            $this->records->replaceReservation((int) $args['id'], $this->user['owner_token'], $input);
            $this->reservationNotifier?->changed($before, (int) $args['id'], $_SESSION['lang'] ?? 'en', !empty($this->user['is_admin']));
            return $this->json($response, $this->records->reservation((int) $args['id'], $this->user['owner_token']));
        } catch (\LengthException) {
            return $this->json($response, ['error' => 'Request body exceeds 64 KiB.'], 413);
        } catch (\UnexpectedValueException $e) {
            return $this->json($response, ['error' => 'Unsupported media type.'], 415);
        } catch (\DomainException) {
            return $this->json($response, ['error' => 'Malformed request body.'], 400);
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'not_found') { return $this->json($response, ['error' => 'Reservation not found.'], 404); }
            $conflict = in_array($e->getMessage(), ['reservation_state', 'fully_booked', 'checkout_stock', 'checkout_empty', 'checkout_changed', 'checkout_expired', 'invalid_cart'], true);
            return $this->json($response, ['error' => $conflict ? 'Resource state conflicts with this request.' : 'Invalid resource fields.'], $conflict ? 409 : 422);
        }
    }

    private function collection(Request $request, Response $response, string $resource): Response
    {
        $query = $request->getQueryParams();
        $allowed = $resource === 'reservations' ? ['page', 'limit', 'status', 'date'] : ['page', 'limit', 'status'];
        foreach ($query as $key => $value) {
            if (!in_array($key, $allowed, true) || !is_string($value)) {
                return $this->json($response, ['error' => 'Invalid collection parameters.'], 400);
            }
        }
        $page = filter_var($query['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        $limit = filter_var($query['limit'] ?? '20', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        $statuses = $resource === 'reservations' ? ['Confirmed', 'Cancelled'] : ['Processing', 'Shipped', 'Delivered', 'Ready', 'Completed', 'Demo'];
        if ($page === false || $limit === false || (isset($query['status']) && !in_array($query['status'], $statuses, true)) || (isset($query['date']) && !self::validDate($query['date']))) {
            return $this->json($response, ['error' => 'Invalid collection parameters.'], 400);
        }
        $result = $this->records->collection($resource, $this->user, $query, $page, $limit);
        $pages = (int) ceil($result['total'] / $limit);
        $link = fn(int $p): string => $request->getUri()->getPath() . '?' . http_build_query(array_replace($query, ['page' => $p, 'limit' => $limit]));
        return $this->json($response, ['metadata' => ['total_items' => $result['total'], 'total_pages' => $pages, 'current_page' => $page, 'per_page' => $limit], 'data' => $result['data'], 'links' => ['self' => $link($page), 'first' => $link(1), 'previous' => $page > 1 ? $link($page - 1) : null, 'next' => $page < $pages ? $link($page + 1) : null]]);
    }

    private function orders(Request $request, Response $response, array $args): Response
    {
        $orders = new OrderModel($this->db);
        $user = (int) $this->user['id'];
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $row = $orders->find($user, $args['id']);
            if (!$row) {
                return $this->json($response, ['error' => 'Order not found.'], 404);
            }
            unset($row['checkout_token'], $row['user_id']);
            return $this->json($response, $row);
        }
        $input = $this->body($request);
        if (($args['mode'] ?? '') === 'quote') {
            $fields = ['name','email','phone','address','apartment','city','province','postal','comments','method','promo','place_id','billing_same','billing_address','billing_apartment','billing_city','billing_province','billing_postal','billing_place_id','language'];
            if (array_diff(array_keys($input), $fields)) {
                return $this->json($response, ['error' => 'Unknown checkout fields.'], 422);
            }
            foreach ($input as $value) {
                if (!is_string($value)) {
                    return $this->json($response, ['error' => 'Checkout fields must be strings.'], 422);
                }
            }
            $data = $orders->validate($input);
            $expires = $orders->beginCheckout($user);
            $quote = $orders->quote($user, $data);
            $token = bin2hex(random_bytes(32));
            $_SESSION['api_checkout'] = ['user' => $user, 'data' => $data, 'fingerprint' => $quote['fingerprint'], 'token' => $token, 'expires' => $expires];
            return $this->json($response, ['token' => $token, 'expires_at' => $expires, 'quote' => $quote]);
        }
        if (array_keys($input) !== ['token'] || !is_string($input['token']) || !preg_match('/^[a-f0-9]{64}$/D', $input['token'])) {
            return $this->json($response, ['error' => 'Send only the quote token.'], 422);
        }
        $pending = $_SESSION['api_checkout'] ?? null;
        if (!$pending || $pending['user'] !== $user || !hash_equals($pending['token'], $input['token'])) {
            return $this->json($response, ['error' => 'A quote from this session is required.'], 409);
        }
        // The model checks the hold, prices and stock again before it saves the order.
        $code = $orders->place($user, $pending['data'], $pending['token'], $pending['fingerprint'], true);
        $path = rtrim($request->getUri()->getPath(), '/') . '/' . $code;
        return $this->json($response->withHeader('Location', $path), ['confirmation' => $code], 201);
    }

    private static function validDate(string $value): bool
    {
        // Check the whole string since PHP can accept more than just the date.
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function body(Request $request): array
    {
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        if (!in_array($type, Representation::TYPES, true)) {
            throw new \UnexpectedValueException();
        }
        $stream = $request->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $raw = '';
        while (!$stream->eof() && strlen($raw) < 65537) {
            $chunk = $stream->read(65537 - strlen($raw));
            if ($chunk === '') { break; }
            $raw .= $chunk;
        }
        if (strlen($raw) > 65536) { throw new \LengthException(); }
        try {
            return (array) Representation::decode($raw, $type);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Malformed body.', 0, $e);
        }
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store')->withStatus($status);
    }
}
