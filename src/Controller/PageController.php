<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Catalog;
use App\Model\OrderModel;
use App\Model\ReservationModel;
use App\Model\ProfileModel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

final class PageController
{
    public function __construct(
        private Twig $view,
        private ReservationModel $reservations,
        private string $base,
        private ProfileModel $profile,
        private ?\App\Service\ReservationNotifier $reservationNotifier = null,
        private ?OrderModel $orders = null,
    ) {}

    public function requireLogin(Response $response, string $destination): ?Response
    {
        if (isset($_SESSION['user_id'])) {
            return null;
        }
        $_SESSION['after_login'] = $destination;
        $_SESSION['flash'] = ['key' => 'login_required'];
        return $response->withHeader('Location', $this->base . '/login')->withStatus(303);
    }

    public function render(Response $response, string $template, array $data = []): Response
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        if (in_array($template, ['booking', 'locations', 'admin-locations'], true)) {
            $data['schedules'] = Catalog::schedules();
            $data['week'] = \App\Model\LocationHours::defaults();
            $data['today'] = date('Y-m-d');
            $data['weekday'] = (int) date('N');
        }
        if (in_array($template, ['history', 'account', 'admin'], true)) {
            $data['history_locations'] = Catalog::locations(true);
        }
        return $this->view->render(
            $response,
            $template . '.html.twig',
            $data + [
                'games' => Catalog::games(true),
                'genres' => Catalog::genres(),
                'locations' => Catalog::locations(),
                'flash' => $flash,
                'cart_count' => isset($_SESSION['user_id'])
                    ? array_sum($this->profile->cart((int) $_SESSION['user_id']))
                    : 0,
                'wishlist' => isset($_SESSION['user_id'])
                    ? $this->profile->favorites((int) $_SESSION['user_id'])
                    : [],
            ],
        );
    }

    public function home(Request $request, Response $response): Response
    {
        return $this->render($response, 'home');
    }

    public function account(Response $response, array $extra = []): Response
    {
        if ($redirect = $this->requireLogin($response, '/account')) {
            return $redirect;
        }
        $cart = $this->profile->cart((int) $_SESSION['user_id']);
        $favorites = $this->profile->favorites((int) $_SESSION['user_id']);
        $upcoming = array_filter(
            $this->reservations->history($_SESSION['owner']),
            static fn($r) => $r['status'] === 'Confirmed' &&
                $r['booking_date'] . ' ' . $r['booking_time'] >= date('Y-m-d H:i'),
        );
        usort(
            $upcoming,
            static fn($a, $b) => strcmp(
                $a['booking_date'] . $a['booking_time'],
                $b['booking_date'] . $b['booking_time'],
            ),
        );
        $activeOrders = array_filter(
            $this->orders?->history((int) $_SESSION['user_id']) ?? [],
            static fn($order) => in_array($order['status'], ['Processing', 'Demo', 'Shipped', 'Ready'], true),
        );
        return $this->render(
            $response,
            'account',
            [
                'saved_cart' => $cart,
                'saved_favorites' => $favorites,
                'upcoming' => $upcoming,
                'active_orders' => array_slice($activeOrders, 0, 3),
            ] + $extra,
        );
    }

    public function shop(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $filters = array_intersect_key(
            $query,
            array_flip(['q', 'genre', 'location', 'sort', 'stock']),
        );
        $filters = array_filter($filters, 'is_scalar');
        $games = array_filter(
            Catalog::games(true),
            static fn(array $game): bool => (empty($filters['q']) ||
                mb_stripos($game['name'], (string) $filters['q']) !== false) &&
                (empty($filters['genre']) || $game['genre'] === $filters['genre']) &&
                (empty($filters['location']) ||
                    in_array((int) $filters['location'], $game['locations'], true)) &&
                (empty($filters['stock']) || $game['stock'] > 0),
        );
        uasort(
            $games,
            static fn($a, $b) => match ($filters['sort'] ?? '') {
                'price_low' => $a['price'] <=> $b['price'],
                'price_high' => $b['price'] <=> $a['price'],
                default => strcmp($a['name'], $b['name']),
            },
        );
        return $this->render($response, 'shop', ['games' => $games, 'filters' => $filters]);
    }

    public function game(Request $request, Response $response, array $args): Response
    {
        $game = Catalog::games(true)[(int) $args['id']] ?? null;
        return $game
            ? $this->render($response, 'game', ['game' => $game])
            : $this->render($response->withStatus(404), 'error', ['message' => 'not_found']);
    }

    public function page(Request $request, Response $response, array $args): Response
    {
        $page = $args['page'];
        if (!in_array($page, ['locations', 'menus', 'about', 'faq', 'policies', 'contact'], true)) {
            return $this->render($response->withStatus(404), 'error', ['message' => 'not_found']);
        }
        if ($page === 'menus') {
            return $this->render($response, 'menus', [
                'page' => $page,
                'menu' => require __DIR__ . '/../menu.php',
            ]);
        }
        return $this->render(
            $response,
            $page === 'locations' ? 'locations' : 'info',
            ['page' => $page],
        );
    }

    public function wishlist(Request $request, Response $response): Response
    {
        if ($redirect = $this->requireLogin($response, '/wishlist')) {
            return $redirect;
        }
        return $this->render($response, 'shop', [
            'is_wishlist' => true,
            'games' => array_intersect_key(
                Catalog::games(true),
                $this->profile->favorites((int) $_SESSION['user_id']),
            ),
            'filters' => [],
        ]);
    }

    public function cart(Request $request, Response $response): Response
    {
        if ($redirect = $this->requireLogin($response, '/cart')) {
            return $redirect;
        }
        $items = [];
        $total = 0;
        foreach ($this->profile->cart((int) $_SESSION['user_id']) as $id => $quantity) {
            if (!isset(Catalog::games(true)[$id])) {
                continue;
            }
            $game = Catalog::games(true)[$id];
            $items[] = [
                'game' => $game,
                'quantity' => $quantity,
                'total' => $quantity * $game['price'],
            ];
            $total += $quantity * $game['price'];
        }
        return $this->render($response, 'cart', ['items' => $items, 'total' => $total]);
    }

    public function cartStock(Request $request, Response $response): Response
    {
        if (empty($_SESSION['user_id'])) {
            return $response->withStatus(401);
        }
        $games = Catalog::games(true);
        $items = [];
        foreach ($this->profile->cart((int) $_SESSION['user_id']) as $id => $quantity) {
            $items[] = ['id' => $id, 'stock' => $games[$id]['stock'] ?? 0, 'quantity' => $quantity];
        }
        $response->getBody()->write(json_encode($items, JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }

    public function booking(Request $request, Response $response): Response
    {
        if ($redirect = $this->requireLogin($response, '/book')) {
            return $redirect;
        }
        $old = $_SESSION['old_booking'] ?? [];
        unset($_SESSION['old_booking']);
        return $this->render($response, 'booking', [
            'times' => ReservationModel::TIMES,
            'today' => date('Y-m-d'),
            'max_date' => date('Y-m-d', strtotime('+90 days')),
            'old' => $old,
        ]);
    }

    public function history(Request $request, Response $response): Response
    {
        if ($redirect = $this->requireLogin($response, '/reservations')) {
            return $redirect;
        }
        return $this->render($response, 'history', [
            'reservations' => $this->reservations->history($_SESSION['owner']),
        ]);
    }

    public function availability(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        // Fill in the required contact fields so we can reuse the booking checks without saving anything.
        $data = [
            'location_id' => $query['location'] ?? '',
            'seating' => $query['seating'] ?? '',
            'date' => $query['date'] ?? '',
            'time' => $query['time'] ?? '',
            'guests' => 1,
            'name' => 'Availability',
            'email' => 'example@example.com',
        ];
        try {
            foreach ($data as $value) {
                if (!is_scalar($value)) {
                    throw new \InvalidArgumentException();
                }
            }
            $this->reservations->validate($data);
            $count = count(
                $this->reservations->available(
                    (int) $data['location_id'],
                    $data['seating'],
                    $data['date'],
                    $data['time'],
                ),
            );
            $response->getBody()->write(json_encode(['available' => $count]));
        } catch (\InvalidArgumentException) {
            $response = $response->withStatus(422);
            $response->getBody()->write(json_encode(['error' => 'invalid_booking']));
        }
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function action(Request $request, Response $response, array $args): Response
    {
        $data = (array) $request->getParsedBody();
        foreach ($data as $value) {
            if (!is_scalar($value)) {
                return $this->render($response->withStatus(400), 'error', [
                    'message' => 'security_error',
                ]);
            }
        }
        if (!hash_equals($_SESSION['csrf'], (string) ($data['csrf'] ?? ''))) {
            return $this->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        $action = $args['action'];
        $destination = match ($action) {
            'cart' => '/cart',
            'wishlist' => '/wishlist',
            'book' => '/book',
            'cancel' => '/reservations',
            default => null,
        };
        if (
            in_array($action, ['cart', 'wishlist'], true) &&
            isset(Catalog::games(true)[(int) ($data['id'] ?? 0)])
        ) {
            $destination = '/games/' . (int) $data['id'];
        }
        if ($destination && ($login = $this->requireLogin($response, $destination))) {
            return $login;
        }
        $redirect = '/shop';
        if ($action === 'wishlist') {
            $id = (int) ($data['id'] ?? 0);
            if (isset(Catalog::games(true)[$id])) {
                $this->profile->toggleFavorite((int) $_SESSION['user_id'], $id);
                $_SESSION['flash'] = ['key' => 'saved'];
            }
            $redirect = '/wishlist';
        } elseif ($action === 'cart') {
            $id = (int) ($data['id'] ?? 0);
            $game = Catalog::games(true)[$id] ?? null;
            $quantity = filter_var($data['quantity'] ?? '1', FILTER_VALIDATE_INT);
            try {
                if ($quantity === false) {
                    throw new \InvalidArgumentException('invalid_cart');
                }
                $this->profile->changeCart(
                    (int) $_SESSION['user_id'],
                    $id,
                    $quantity,
                    ($data['mode'] ?? '') === 'add',
                );
                $_SESSION['flash'] = ['key' => 'cart_updated'];
            } catch (\InvalidArgumentException $e) {
                $_SESSION['flash'] = ['key' => $e->getMessage()];
            }
            $redirect = '/cart';
        } elseif ($action === 'book') {
            try {
                $code = $this->reservations->book($data, $_SESSION['owner']);
                $this->reservationNotifier?->changed(null, $code, $_SESSION['lang'] ?? 'en');
                $_SESSION['flash'] = ['key' => 'booking_success', 'detail' => $code];
                $redirect = '/reservations';
            } catch (\InvalidArgumentException $e) {
                $_SESSION['flash'] = ['key' => $e->getMessage()];
                $_SESSION['old_booking'] = $data;
                $redirect = '/book';
            }
        } elseif ($action === 'cancel') {
            $before = $this->reservationNotifier?->snapshot((int) ($data['id'] ?? 0));
            $this->reservations->cancel((int) ($data['id'] ?? 0), $_SESSION['owner']);
            $this->reservationNotifier?->changed($before, (int) ($data['id'] ?? 0), $_SESSION['lang'] ?? 'en');
            $_SESSION['flash'] = ['key' => 'cancelled'];
            $redirect = '/reservations';
        } else {
            return $this->render($response->withStatus(404), 'error', ['message' => 'not_found']);
        }
        return $response->withHeader('Location', $this->base . $redirect)->withStatus(303);
    }
}
