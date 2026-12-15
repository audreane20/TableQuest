<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\OrderModel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class CheckoutController
{
    public function __construct(
        private PageController $pages,
        private OrderModel $orders,
        private string $base,
        private \App\Service\Places $places,
        private \App\Service\OrderNotifier $notifier,
        private \App\Model\UserModel $users,
    ) {}

    public function form(Request $request, Response $response): Response
    {
        if ($redirect = $this->pages->requireLogin($response, '/checkout')) {
            return $redirect;
        }
        try {
            if (isset($_SESSION['checkout_expires']) && $_SESSION['checkout_expires'] <= time()) {
                throw new \InvalidArgumentException('checkout_expired');
            }
            $_SESSION['checkout_expires'] = $this->orders->beginCheckout(
                (int) $_SESSION['user_id'],
            );
        } catch (\InvalidArgumentException $e) {
            $this->orders->clearExpiredHolds((int) $_SESSION['user_id']);
            unset($_SESSION['checkout'], $_SESSION['checkout_expires']);
            $_SESSION['flash'] = ['key' => $e->getMessage()];
            return $response->withStatus(303)->withHeader('Location', $this->base . '/cart');
        }
        return $this->pages->render($response, 'checkout', [
            'checkout_expires' => $_SESSION['checkout_expires'],
            'old' => $_SESSION['checkout']['data'] ?? [],
            'review' => null,
            'places_ready' => $this->places->ready(),
        ]);
    }

    public function submit(Request $request, Response $response): Response
    {
        if ($redirect = $this->pages->requireLogin($response, '/checkout')) {
            return $redirect;
        }
        $input = (array) $request->getParsedBody();
        foreach ($input as $value) {
            if (!is_string($value)) {
                return $this->pages->render($response->withStatus(400), 'error', [
                    'message' => 'security_error',
                ]);
            }
        }
        if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $input['csrf'] ?? '')) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        $user = (int) $_SESSION['user_id'];
        $old = array_diff_key(
            $input,
            array_flip(['card_number', 'card_expiry', 'card_cvv', 'demo_card_ack']),
        );
        try {
            if ($this->orders->holdExpiry($user) <= time()) {
                throw new \InvalidArgumentException('checkout_expired');
            }
            // Use the details from the review step so the order matches what the customer saw.
            if (($input['step'] ?? '') === 'confirm') {
                $pending = $_SESSION['checkout'] ?? null;
                if (
                    !$pending ||
                    $pending['user'] !== $user ||
                    !hash_equals($pending['token'], $input['token'] ?? '')
                ) {
                    throw new \InvalidArgumentException('security_error');
                }
                $old = $pending['data'];
                $code = $this->orders->place(
                    $user,
                    $pending['data'],
                    $pending['token'],
                    $pending['fingerprint'],
                    true,
                );
                unset($_SESSION['checkout_expires']);
                // The order is already saved. Staff can retry a failed email without placing it again.
                try {
                    $this->notifier->dispatch($code);
                } catch (\Throwable) {
                    error_log('Order saved; notification dispatch needs retry.');
                }
                return $response
                    ->withStatus(303)
                    ->withHeader('Location', $this->base . '/orders/' . $code);
            }
            \App\Service\DemoCard::validate($input);
            unset(
                $input['card_number'],
                $input['card_expiry'],
                $input['card_cvv'],
                $input['demo_card_ack'],
            );
            $input['language'] = $_SESSION['lang'] ?? 'en';
            $data = $this->orders->validate($input);
            foreach (['', 'billing_'] as $prefix) {
                if ($data[$prefix . 'place_id'] === '') {
                    continue;
                } // Manually entered address, validated by OrderModel.
                $address = [];
                foreach (['address', 'city', 'province', 'postal', 'place_id'] as $key) {
                    $address[$key] = $data[$prefix . $key];
                }
                $verified = $_SESSION['verified_addresses'][self::addressHash($address)] ?? 0;
                if (time() - $verified > 1800) {
                    throw new \InvalidArgumentException('checkout_address_select');
                }
            }
            $quote = $this->orders->quote($user, $data);
            $token = bin2hex(random_bytes(32));
            $_SESSION['checkout'] = [
                'user' => $user,
                'data' => $data,
                'token' => $token,
                'fingerprint' => $quote['fingerprint'],
                'at' => time(),
            ];
            return $this->pages->render($response, 'checkout', [
                'checkout_expires' => $this->orders->holdExpiry($user),
                'old' => $data,
                'review' => $quote,
                'token' => $token,
            ]);
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'checkout_expired') {
                $this->orders->clearExpiredHolds($user);
                unset($_SESSION['checkout'], $_SESSION['checkout_expires']);
                $_SESSION['flash'] = ['key' => 'checkout_expired'];
                return $response->withStatus(303)->withHeader('Location', $this->base . '/cart');
            }
            return $this->pages->render($response->withStatus(422), 'checkout', [
                'checkout_expires' => $this->orders->holdExpiry($user),
                'old' => $old,
                'review' => null,
                'checkout_error' => $e->getMessage(),
                'places_ready' => $this->places->ready(),
            ]);
        }
    }

    public function history(Request $request, Response $response): Response
    {
        if ($redirect = $this->pages->requireLogin($response, '/orders')) {
            return $redirect;
        }
        return $this->pages->render($response, 'orders', [
            'orders' => $this->orders->history((int) $_SESSION['user_id']),
        ]);
    }

    public function detail(Request $request, Response $response, array $args): Response
    {
        if ($redirect = $this->pages->requireLogin($response, '/orders/' . $args['code'])) {
            return $redirect;
        }
        $order = $this->orders->find((int) $_SESSION['user_id'], $args['code']);
        return $order
            ? $this->pages->render($response, 'order', ['order' => $order])
            : $this->pages->render($response->withStatus(404), 'error', ['message' => 'not_found']);
    }

    public static function addressHash(array $data): string
    {
        $parts = [];
        foreach (['address', 'city', 'province', 'postal', 'place_id'] as $key) {
            $parts[] = mb_strtoupper(trim($data[$key] ?? ''));
        }
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    public function address(Request $request, Response $response, array $args): Response
    {
        $status = 200;
        try {
            if (empty($_SESSION['user_id'])) {
                $status = 401;
                throw new \InvalidArgumentException('login_required');
            }
            $data = (array) $request->getParsedBody();
            foreach ($data as $value) {
                if (!is_string($value)) {
                    $status = 400;
                    throw new \InvalidArgumentException('security_error');
                }
            }
            if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $data['csrf'] ?? '')) {
                $status = 403;
                throw new \InvalidArgumentException('security_error');
            }
            $recent = array_filter(
                $_SESSION['places_requests'] ?? [],
                static fn($at) => $at > time() - 60,
            );
            if (count($recent) >= 30) {
                $status = 429;
                throw new \InvalidArgumentException('places_rate');
            }
            $recent[] = time();
            $_SESSION['places_requests'] = $recent;
            $slot = ($data['slot'] ?? '') === 'billing' ? 'billing' : 'shipping';
            $session = $_SESSION['places_sessions'][$slot] ?? [
                'token' => bin2hex(random_bytes(16)),
                'ids' => [],
            ];
            if ($args['mode'] === 'search') {
                $q = trim($data['q'] ?? '');
                if (mb_strlen($q) < 3 || mb_strlen($q) > 200) {
                    throw new \InvalidArgumentException('checkout_address_select');
                }
                $result = $this->places->search($q, $session['token']);
                $session['ids'] = array_column($result, 'id');
                $_SESSION['places_sessions'][$slot] = $session;
            } else {
                if (!in_array($data['id'] ?? '', $session['ids'], true)) {
                    throw new \InvalidArgumentException('checkout_address_select');
                }
                $result = $this->places->address($data['id'], $session['token']);
                unset($_SESSION['places_sessions'][$slot]);
                $verified = array_filter(
                    $_SESSION['verified_addresses'] ?? [],
                    static fn($at) => $at > time() - 1800,
                );
                $verified[self::addressHash($result)] = time();
                $_SESSION['verified_addresses'] = array_slice($verified, -10, null, true);
            }
        } catch (\InvalidArgumentException $e) {
            $status =
                $status === 200 ? ($e->getMessage() === 'places_unavailable' ? 503 : 422) : $status;
            $translations = require __DIR__ .
                '/../translations/' .
                (($_SESSION['lang'] ?? '') === 'fr' ? 'fr' : 'en') .
                '.php';
            $result = ['error' => $translations[$e->getMessage()] ?? $e->getMessage()];
        }
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));
        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    private function admin(Response $response): ?Response
    {
        if ($redirect = $this->pages->requireLogin($response, '/admin/orders')) {
            return $redirect;
        }
        $user = $this->users->find((int) $_SESSION['user_id']);
        if (
            !$user ||
            !$user['is_admin'] ||
            (int) ($_SESSION['session_version'] ?? 0) !== (int) $user['session_version']
        ) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'admin_forbidden',
            ]);
        }
        return null;
    }
    public function adminHistory(Request $request, Response $response): Response
    {
        if ($denied = $this->admin($response)) {
            return $denied;
        }
        $stockWarnings = array_filter(
            \App\Model\Catalog::games(),
            fn(array $game): bool => $game['stock'] < 5,
        );
        return $this->pages->render($response, 'admin-orders', [
            'stock_warnings' => $stockWarnings,
            'orders' => $this->orders->adminHistory(),
            'stats' => $this->orders->adminOverview(),
            'admin_orders' => true,
            'tab' => 'orders',
        ]);
    }
    public function adminDetail(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->admin($response)) {
            return $denied;
        }
        $order = $this->orders->find(null, $args['code']);
        return $order
            ? $this->pages->render($response, 'order', ['order' => $order, 'admin_orders' => true])
            : $this->pages->render($response->withStatus(404), 'error', ['message' => 'not_found']);
    }
    public function retry(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->admin($response)) {
            return $denied;
        }
        $data = (array) $request->getParsedBody();
        if (!is_string($data['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $data['csrf'])) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        $this->notifier->dispatch($args['code'], true);
        return $response
            ->withStatus(303)
            ->withHeader('Location', $this->base . '/admin/orders/' . $args['code']);
    }
    public function tracking(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->admin($response)) {
            return $denied;
        }
        $data = (array) $request->getParsedBody();
        foreach ($data as $value) {
            if (!is_string($value)) {
                return $this->pages->render($response->withStatus(400), 'error', [
                    'message' => 'security_error',
                ]);
            }
        }
        if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $data['csrf'] ?? '')) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        try {
            $this->orders->track(
                $args['code'],
                $data['status'] ?? '',
                trim($data['tracking'] ?? ''),
            );
        } catch (\InvalidArgumentException $e) {
            $_SESSION['flash'] = ['key' => $e->getMessage()];
        }
        return $response
            ->withStatus(303)
            ->withHeader('Location', $this->base . '/admin/orders/' . $args['code']);
    }
}
