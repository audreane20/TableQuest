<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\AdminModel;
use App\Model\UserModel;
use App\Model\Catalog;
use App\Model\LocationHours;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AdminController
{
    public function __construct(
        private PageController $pages,
        private UserModel $users,
        private AdminModel $admin,
        private string $base,
        private ?\App\Service\ReservationNotifier $reservationNotifier = null,
    ) {}

    private function authorize(Response $response): ?Response
    {
        if (!isset($_SESSION['user_id'])) {
            return $this->pages->requireLogin($response, '/admin');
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

    public function dashboard(Request $request, Response $response): Response
    {
        if ($denied = $this->authorize($response)) {
            return $denied;
        }
        $query = $request->getQueryParams();
        if (($query['tab'] ?? '') === 'locations') {
            return $this->pages->render($response, 'admin-locations', [
                'tab' => 'locations',
                'stats' => $this->admin->overview(),
                'records' => Catalog::locations(true),
            ]);
        }
        $tab = in_array($query['tab'] ?? '', ['customers', 'games'], true)
            ? $query['tab']
            : 'reservations';
        $page =
            filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 100000],
            ]) ?:
            1;
        $filters = [];
        foreach (['date', 'location', 'status'] as $key) {
            $filters[$key] = is_string($query[$key] ?? null) ? $query[$key] : '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $filters['date']);
        if ($filters['date'] !== '' && (!$date || $date->format('Y-m-d') !== $filters['date'])) {
            $filters['date'] = '';
        }
        if (!isset(Catalog::locations()[$filters['location']])) {
            $filters['location'] = '';
        }
        if (!in_array($filters['status'], ['Confirmed', 'Cancelled'], true)) {
            $filters['status'] = '';
        }
        $filters['q'] = is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 200) : '';
        $games = Catalog::games();
        // One extra row tells us whether to show Next.
        $rows = match ($tab) {
            'customers' => $this->admin->customers($page, $filters['q']),
            'games' => array_slice(array_values($games), ($page - 1) * 25, 26),
            default => $this->admin->reservations($filters, $page),
        };
        $link = fn(int $pageNumber): string => $this->base .
            '/admin?' .
            http_build_query($filters + ['tab' => $tab, 'page' => $pageNumber]);
        return $this->pages->render($response, 'admin', [
            'stock_warnings' => Catalog::lowStock($games),
            'stats' => $this->admin->overview(),
            'tab' => $tab,
            'rows' => array_slice($rows, 0, 25),
            'filters' => $filters,
            'page' => $page,
            'previous' => $page > 1 ? $link($page - 1) : null,
            'next' => count($rows) > 25 ? $link($page + 1) : null,
        ]);
    }

    public function location(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->authorize($response)) {
            return $denied;
        }
        $id = $args['id'] === 'new' ? null : (int) $args['id'];
        $record = $id === null ? ['status' => 'open', 'accessible' => true] : (Catalog::locations(true)[$id] ?? null);
        if (!$record) {
            return $this->pages->render($response->withStatus(404), 'error', ['message' => 'not_found']);
        }
        $hours = [];
        $schedule = $id === null ? [] : (Catalog::schedules()[$id] ?? []);
        foreach ($schedule + LocationHours::defaults() as $key => [$open, $close]) {
            $hours[] = ['day' => $key, 'open' => $open, 'close' => $close, 'closed' => $open === ''];
        }
        $manager = $this->admin->locationManager();
        $errorKey = null;
        if ($request->getMethod() === 'POST') {
            $data = (array) $request->getParsedBody();
            if (empty($_SESSION['csrf']) || !is_string($data['csrf'] ?? null) ||
                !hash_equals($_SESSION['csrf'], $data['csrf'])) {
                return $this->pages->render($response->withStatus(403), 'error', ['message' => 'security_error']);
            }
            $delete = ($data['action'] ?? '') === 'delete';
            $hours = $delete ? $hours : ($data['hours'] ?? []);
            unset($data['hours']);
            if (!is_array($hours) || array_filter($data, 'is_array')) {
                return $response->withStatus(400);
            }
            foreach ($hours as $row) {
                if (!is_array($row) || array_filter($row, 'is_array')) {
                    return $response->withStatus(400);
                }
            }
            try {
                if ($delete) {
                    if ($id === null || ($data['confirm'] ?? '') !== 'yes') {
                        throw new \InvalidArgumentException('admin_confirm');
                    }
                    $manager->delete($id);
                } else {
                    $record = $data;
                    $manager->saveForm($id, $record + ['hours' => $hours]);
                }
                $_SESSION['flash'] = ['key' => $delete ? 'location_deleted' : 'admin_saved'];
                return $response->withHeader('Location', $this->base . '/admin?tab=locations')->withStatus(303);
            } catch (\InvalidArgumentException $error) {
                $errorKey = $error->getMessage();
                $response = $response->withStatus($manager->conflicts ? 409 : 422);
            }
        }
        return $this->pages->render($response, 'admin-location-edit', [
            'record' => $record, 'record_id' => $args['id'], 'today' => date('Y-m-d'),
            'hours' => array_values($hours), 'conflicts' => $manager->conflicts, 'error' => $errorKey,
        ]);
    }

    public function bookingOptions(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->authorize($response)) {
            return $denied;
        }
        $data = $request->getQueryParams();
        foreach ($data as $value) {
            if (!is_string($value)) {
                return $response->withStatus(400);
            }
        }
        // Only return the fields used in the customer picker.
        if ($args['option'] === 'customers') {
            $search = mb_substr(trim($data['q'] ?? ''), 0, 200);
            $result =
                mb_strlen($search) < 2
                    ? []
                    : array_map(
                        static fn(array $customer): array => array_intersect_key(
                            $customer,
                            array_flip(['id', 'name', 'email', 'phone']),
                        ),
                        array_slice($this->admin->customers(1, $search), 0, 8),
                    );
        } else {
            $id =
                filter_var($data['id'] ?? '', FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]) ?:
                null;
            if ($id && !$this->admin->reservation($id)) {
                return $response->withStatus(404);
            }
            if (($data['time'] ?? '') !== '') {
                try {
                    $result = ['available' => $this->admin->reservationAvailability($data, $id)];
                } catch (\InvalidArgumentException) {
                    $result = ['error' => 'invalid_booking'];
                    $response = $response->withStatus(422);
                }
            } else {
                $result = $this->admin->reservationTimes($data, $id);
            }
        }
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }

    public function edit(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->authorize($response)) {
            return $denied;
        }
        if ($args['kind'] === 'customers' && $args['id'] === 'new') {
            return $this->pages->render($response->withStatus(404), 'error', [
                'message' => 'not_found',
            ]);
        }
        $record = [];
        if ($args['id'] !== 'new') {
            $record = match ($args['kind']) {
                'games' => Catalog::games()[(int) $args['id']] ?? null,
                'customers' => $this->users->find((int) $args['id']),
                default => $this->admin->reservation((int) $args['id']),
            };
            if (!$record) {
                return $this->pages->render($response->withStatus(404), 'error', [
                    'message' => 'not_found',
                ]);
            }
            if ($args['kind'] === 'reservations') {
                $record['date'] = $record['booking_date'];
                $record['time'] = $record['booking_time'];
                $record['user_id'] = $this->admin->ownerId($record['owner_token']);
                if (preg_match('/^Seating preference: (quiet|window|near games)(?:\n|$)/', $record['requests'], $match)) {
                    $record['seating_preference'] = str_replace(' ', '_', $match[1]);
                    $record['requests'] = substr($record['requests'], strlen($match[0]));
                }
            }
        }
        return $this->pages->render($response, 'admin-edit', [
            'kind' => $args['kind'],
            'record' => $record,
            'record_id' => $args['id'],
        ]);
    }

    public function save(Request $request, Response $response, array $args): Response
    {
        if ($denied = $this->authorize($response)) {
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
        $id = $args['id'] === 'new' ? null : (int) $args['id'];
        try {
            if ($args['kind'] === 'customers' && !$id) {
                return $this->pages->render($response->withStatus(404), 'error', [
                    'message' => 'not_found',
                ]);
            }
            if (
                $id &&
                !match ($args['kind']) {
                    'games' => Catalog::games()[$id] ?? null,
                    'customers' => $this->users->find($id),
                    default => $this->admin->reservation($id),
                }
            ) {
                return $this->pages->render($response->withStatus(404), 'error', [
                    'message' => 'not_found',
                ]);
            }
            if (
                $args['kind'] === 'customers' &&
                in_array($data['action'] ?? '', ['block', 'unblock'], true)
            ) {
                $this->users->setBlocked(
                    $id,
                    $data['action'] === 'block',
                    (int) $_SESSION['user_id'],
                );
            } elseif (($data['action'] ?? '') === 'delete') {
                if ($args['kind'] === 'customers') {
                    throw new \InvalidArgumentException('admin_invalid');
                }
                if (!$id || ($data['confirm'] ?? '') !== 'yes') {
                    throw new \InvalidArgumentException('admin_confirm');
                }
                $this->admin->delete($args['kind'], $id);
            } elseif ($args['kind'] === 'games') {
                $image = $request->getUploadedFiles()['game_image'] ?? null;
                if (
                    $image !== null &&
                    !($image instanceof \Psr\Http\Message\UploadedFileInterface)
                ) {
                    throw new \InvalidArgumentException('admin_image_invalid');
                }
                $this->admin->saveGame($id, $data, $image);
            } elseif ($args['kind'] === 'customers') {
                $updated = $this->users->saveProfile(
                    $id,
                    $data['name'] ?? '',
                    $data['email'] ?? '',
                    $data['phone'] ?? '',
                );
                if ($id === (int) $_SESSION['user_id']) {
                    $_SESSION['session_version'] = (int) $updated['session_version'];
                }
            } else {
                $before = $id ? $this->reservationNotifier?->snapshot($id) : null;
                $savedId = $this->admin->saveReservation($id, $data);
                $this->reservationNotifier?->changed($before, $savedId, $_SESSION['lang'] ?? 'en', true);
            }
            $_SESSION['flash'] = ['key' => 'admin_saved'];
            return $response
                ->withHeader('Location', $this->base . '/admin?tab=' . $args['kind'])
                ->withStatus(303);
        } catch (\InvalidArgumentException $e) {
            $data['locations'] = [];
            foreach (Catalog::locations() as $location) {
                if (($data['location_' . $location['id']] ?? '') === 'yes') {
                    $data['locations'][] = $location['id'];
                }
            }
            return $this->pages->render($response->withStatus(422), 'admin-edit', [
                'kind' => $args['kind'],
                'record' => $data,
                'record_id' => $args['id'],
                'admin_error' => $e->getMessage(),
            ]);
        }
    }

    public function cancel(Request $request, Response $response): Response
    {
        if ($denied = $this->authorize($response)) {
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
        if (
            !hash_equals($_SESSION['csrf'] ?? '', $data['csrf'] ?? '') ||
            empty($_SESSION['csrf'])
        ) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        $id = filter_var($data['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id || ($data['confirm'] ?? '') !== 'yes') {
            return $this->pages->render($response->withStatus(422), 'error', [
                'message' => 'admin_confirm',
            ]);
        }
        $before = $this->reservationNotifier?->snapshot($id);
        if (!$this->admin->cancel($id)) {
            return $this->pages->render($response->withStatus(404), 'error', [
                'message' => 'not_found',
            ]);
        }
        $_SESSION['flash'] = ['key' => 'admin_cancelled'];
        $this->reservationNotifier?->changed($before, $id, $_SESSION['lang'] ?? 'en', true);
        return $response->withHeader('Location', $this->base . '/admin')->withStatus(303);
    }
}
