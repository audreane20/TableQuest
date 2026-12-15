<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\UserModel;
use App\Model\ProfileModel;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AuthController
{
    public function __construct(
        private PageController $pages,
        private UserModel $users,
        private string $base,
        private ProfileModel $profile,
        private ?EmailController $email = null,
    ) {}

    private function redirect(Response $response, string $path): Response
    {
        return $response->withHeader('Location', $this->base . $path)->withStatus(303);
    }

    public function form(Request $request, Response $response, array $args): Response
    {
        if (isset($_SESSION['user_id'])) {
            return $this->redirect($response, '/account');
        }
        return $this->pages->render($response, 'auth', ['mode' => $args['mode'], 'old' => []]);
    }

    public function account(Request $request, Response $response): Response
    {
        if (!isset($_SESSION['user_id'])) {
            return $this->redirect($response, '/login');
        }
        return $this->pages->account($response);
    }

    public function updateProfile(Request $request, Response $response): Response
    {
        if (!isset($_SESSION['user_id'])) {
            return $this->redirect($response, '/login');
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
            $updated = $this->users->saveProfile(
                (int) $_SESSION['user_id'],
                $data['name'] ?? '',
                $data['email'] ?? '',
                $data['phone'] ?? '',
            );
            $_SESSION['session_version'] = (int) $updated['session_version'];
            $_SESSION['flash'] = ['key' => 'profile_updated'];
            return $this->redirect($response, '/account');
        } catch (\InvalidArgumentException $e) {
            return $this->pages->account($response->withStatus(422), [
                'profile_error' => $e->getMessage(),
                'profile_old' => [
                    'name' => mb_substr($data['name'] ?? '', 0, 100),
                    'email' => substr($data['email'] ?? '', 0, 254),
                    'phone' => substr($data['phone'] ?? '', 0, 30),
                ],
            ]);
        }
    }

    public function submit(Request $request, Response $response, array $args): Response
    {
        $data = (array) $request->getParsedBody();
        foreach ($data as $value) {
            if (!is_string($value)) {
                return $this->pages->render($response->withStatus(400), 'error', [
                    'message' => 'security_error',
                ]);
            }
        }
        if (!hash_equals($_SESSION['csrf'], $data['csrf'] ?? '')) {
            return $this->pages->render($response->withStatus(403), 'error', [
                'message' => 'security_error',
            ]);
        }
        $mode = $args['mode'];
        if ($mode === 'logout') {
            $language = $_SESSION['lang'] ?? 'en';
            $_SESSION = [
                'lang' => $language,
                'csrf' => bin2hex(random_bytes(32)),
                'owner' => bin2hex(random_bytes(32)),
                'flash' => ['key' => 'auth_logged_out'],
            ];
            session_regenerate_id(true);
            return $this->redirect($response, '/login');
        }
        if (isset($_SESSION['user_id'])) {
            return $this->redirect($response, '/account');
        }
        try {
            $this->users->attempt(
                $data['email'] ?? '',
                (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown'),
            );
            if ($mode === 'register') {
                $user = $this->users->register(
                    $data['name'] ?? '',
                    $data['email'] ?? '',
                    $data['password'] ?? '',
                    $data['password_confirmation'] ?? '',
                    $data['phone'] ?? '',
                );
            } else {
                $user = $this->users->authenticate($data['email'] ?? '', $data['password'] ?? '');
                if (!$user) {
                    throw new \InvalidArgumentException('auth_invalid_login');
                }
            }
            // Move the guest bookings and cart over before we replace the guest session.
            $this->users->claimReservations($_SESSION['owner'], $user['owner_token']);
            $this->profile->importLegacy(
                (int) $user['id'],
                $_SESSION['cart'] ?? [],
                $_SESSION['wishlist'] ?? [],
            );
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['session_version'] = (int) $user['session_version'];
            $_SESSION['owner'] = $user['owner_token'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            unset($_SESSION['old_booking'], $_SESSION['cart'], $_SESSION['wishlist']);
            $_SESSION['flash'] = [
                'key' => $mode === 'register' ? 'auth_registered' : 'auth_welcome',
            ];
            if ($mode === 'register' && $this->email) {
                $_SESSION['flash'] = [
                    'key' => $this->email->sendVerification($user)
                        ? 'email_registered'
                        : 'email_registered_pending',
                ];
            }
            $destination = $_SESSION['after_login'] ?? '/account';
            unset($_SESSION['after_login']);
            if (
                !in_array(
                    $destination,
                    ['/admin', '/account', '/cart', '/wishlist', '/book', '/reservations'],
                    true,
                ) &&
                !preg_match('~^/games/[0-9]+$~', $destination)
            ) {
                $destination = '/account';
            }
            return $this->redirect($response, $destination);
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'auth_throttled' ? 429 : 422;
            if ($status === 429) {
                $response = $response->withHeader('Retry-After', '900');
            }
            return $this->pages->render($response->withStatus($status), 'auth', [
                'mode' => $mode,
                'auth_error' => $e->getMessage(),
                'old' => [
                    'name' => mb_substr($data['name'] ?? '', 0, 100),
                    'email' => substr($data['email'] ?? '', 0, 254),
                    'phone' => substr($data['phone'] ?? '', 0, 30),
                ],
            ]);
        }
    }
}
