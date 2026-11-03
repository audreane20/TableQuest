<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\AccountMailer;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ContactController
{
    public function __construct(
        private PageController $pages,
        private PDO $db,
        private AccountMailer $mailer,
        private string $base,
    ) {}

    public function submit(Request $request, Response $response): Response
    {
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
        $values = [];
        foreach (['name', 'email', 'subject', 'message'] as $key) {
            $values[$key] = trim($data[$key] ?? '');
        }
        $error = fn(string $key, int $status) => $this->pages->render(
            $response->withStatus($status),
            'info',
            ['page' => 'contact', 'contact_values' => $values, 'contact_error' => $key],
        );
        foreach (
            ['name' => 100, 'email' => 254, 'subject' => 150, 'message' => 5000]
            as $key => $max
        ) {
            if ($values[$key] === '' || mb_strlen($values[$key]) > $max) {
                return $error('contact_invalid', 422);
            }
        }
        if (
            !filter_var($values['email'], FILTER_VALIDATE_EMAIL) ||
            preg_match('/[\r\n]/', $values['name'] . $values['email'] . $values['subject'])
        ) {
            return $error('contact_invalid', 422);
        }
        $ip = hash(
            'sha256',
            'contact:' . ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown'),
        );
        $now = time();
        $this->db
            ->prepare('INSERT INTO auth_attempts (identity_key,ip_key,attempted_at) VALUES (?,?,?)')
            ->execute(['contact', $ip, $now]);
        $count = $this->db->prepare(
            'SELECT COUNT(*) FROM auth_attempts WHERE ip_key=? AND attempted_at>=?',
        );
        $count->execute([$ip, $now - 900]);
        if ((int) $count->fetchColumn() > 5) {
            return $error('contact_throttled', 429);
        }
        $recipients = $this->db
            ->query('SELECT u.email FROM users u JOIN admin_users a ON a.user_id=u.id')
            ->fetchAll(PDO::FETCH_COLUMN);
        if (!$recipients || !$this->mailer->ready()) {
            return $error('contact_failed', 503);
        }
        $body =
            "TableQuest — Contact\n\nName / Nom: " .
            $values['name'] .
            "\nEmail / Courriel: " .
            $values['email'] .
            "\nSubject / Objet: " .
            $values['subject'] .
            "\n\n" .
            $values['message'];
        $sent = true;
        foreach ($recipients as $email) {
            if (
                !$this->mailer->message(
                    $email,
                    'TableQuest — Contact: ' . $values['subject'],
                    $body,
                    $values['email'],
                )
            ) {
                $sent = false;
            }
        }
        if (!$sent) {
            return $error('contact_failed', 503);
        }
        $_SESSION['flash'] = ['key' => 'contact_sent'];
        return $response->withStatus(303)->withHeader('Location', $this->base . '/contact');
    }
}
