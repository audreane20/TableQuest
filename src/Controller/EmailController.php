<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\AccountTokenModel;
use App\Model\UserModel;
use App\Service\AccountMailer;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class EmailController
{
    public function __construct(
        private PageController $pages,
        private UserModel $users,
        private AccountTokenModel $tokens,
        private AccountMailer $mailer,
        private string $base,
    ) {}

    public function sendVerification(array $user): bool
    {
        return $this->deliver($user, 'verify');
    }

    private function deliver(array $user, string $purpose): bool
    {
        if (!$this->mailer->ready()) {
            return false;
        }
        $token = $this->tokens->issue((int) $user['id'], $purpose);
        if ($this->mailer->send($user['email'], $purpose, $token, $_SESSION['lang'] ?? 'en')) {
            return true;
        }
        $this->tokens->revoke($token);
        return false;
    }

    private function redirect(Response $response, string $path): Response
    {
        return $response->withHeader('Location', $this->base . $path)->withStatus(303);
    }

    public function form(Request $request, Response $response, array $args): Response
    {
        $mode = $args['email_mode'];
        if ($mode === 'resend-verification') {
            return $this->redirect($response, isset($_SESSION['user_id']) ? '/account' : '/login');
        }
        if ($mode !== 'forgot-password') {
            $purpose = $mode === 'verify-email' ? 'verify' : 'reset';
            $query = $request->getQueryParams();
            if (array_key_exists('token', $query)) {
                unset($_SESSION['email_token_' . $purpose]);
                if (
                    is_string($query['token']) &&
                    $this->tokens->lookup($query['token'], $purpose)
                ) {
                    $_SESSION['email_token_' . $purpose] = $query['token'];
                }
                // Remove bearer token from the address bar before displaying forms/assets.
                return $this->redirect($response, '/' . $mode);
            }
            if (!$this->tokens->lookup($_SESSION['email_token_' . $purpose] ?? '', $purpose)) {
                return $this->pages->render($response->withStatus(400), 'email', [
                    'mode' => $mode,
                    'email_error' => 'email_invalid_link',
                    'invalid_link' => true,
                ]);
            }
        }
        return $this->pages->render($response, 'email', ['mode' => $mode]);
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
        $mode = $args['email_mode'];
        try {
            if ($mode === 'forgot-password') {
                $email = $data['email'] ?? '';
                if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new \InvalidArgumentException('auth_invalid_fields');
                }
                $this->users->attempt(
                    $email,
                    (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown'),
                );
                if (!$this->mailer->ready()) {
                    throw new \InvalidArgumentException('email_unavailable');
                }
                $user = $this->tokens->userByEmail($email);
                if ($user) {
                    $this->deliver($user, 'reset');
                }
                // Same result for unknown recipients and SMTP failures: no account enumeration.
                return $this->pages->render($response, 'email', [
                    'mode' => $mode,
                    'email_notice' => 'email_request_result',
                ]);
            }
            if ($mode === 'resend-verification') {
                if (!isset($_SESSION['user_id'])) {
                    return $this->redirect($response, '/login');
                }
                $user = $this->users->find((int) $_SESSION['user_id']);
                if (!$user) {
                    return $this->redirect($response, '/login');
                }
                $this->users->attempt(
                    $user['email'],
                    (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown'),
                );
                if ($user['verified_at']) {
                    $_SESSION['flash'] = ['key' => 'email_verified'];
                } else {
                    $_SESSION['flash'] = [
                        'key' => $this->sendVerification($user)
                            ? 'email_verification_sent'
                            : 'email_delivery_failed',
                    ];
                }
                return $this->redirect($response, '/account');
            }
            $purpose = $mode === 'verify-email' ? 'verify' : 'reset';
            $this->tokens->consume(
                $_SESSION['email_token_' . $purpose] ?? '',
                $purpose,
                $data['password'] ?? '',
                $data['password_confirmation'] ?? '',
            );
            unset($_SESSION['email_token_' . $purpose]);
            if ($purpose === 'reset') {
                $language = $_SESSION['lang'] ?? 'en';
                $_SESSION = [
                    'lang' => $language,
                    'owner' => bin2hex(random_bytes(32)),
                    'csrf' => bin2hex(random_bytes(32)),
                    'flash' => ['key' => 'email_password_changed'],
                ];
                session_regenerate_id(true);
                return $this->redirect($response, '/login');
            }
            $_SESSION['flash'] = ['key' => 'email_verified'];
            return $this->redirect($response, isset($_SESSION['user_id']) ? '/account' : '/login');
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'auth_throttled' ? 429 : 422;
            if ($status === 429) {
                $response = $response->withHeader('Retry-After', '900');
            }
            return $this->pages->render($response->withStatus($status), 'email', [
                'mode' => $mode,
                'email_error' => $e->getMessage(),
                'invalid_link' => $e->getMessage() === 'email_invalid_link',
            ]);
        }
    }
}
