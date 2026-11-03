<?php
declare(strict_types=1);

namespace App\Service;

use PHPMailer\PHPMailer\PHPMailer;

class AccountMailer
{
    public function __construct(private array $config) {}

    public function ready(): bool
    {
        $mail = $this->config['mail'];
        if ($mail['transport'] === 'brevo') {
            return !empty($mail['brevo_api_key']) && function_exists('curl_init');
        }
        return $mail['transport'] === 'file' ||
            ($mail['transport'] === 'smtp' &&
                $mail['host'] !== '' &&
                filter_var($mail['from_email'], FILTER_VALIDATE_EMAIL));
    }

    public function send(string $email, string $purpose, string $token, string $language): bool
    {
        if (!$this->ready()) {
            return false;
        }
        $translations = require __DIR__ .
            '/../translations/' .
            ($language === 'fr' ? 'fr' : 'en') .
            '.php';
        $url =
            rtrim($this->config['app_url'], '/') .
            ($purpose === 'verify' ? '/verify-email' : '/reset-password') .
            '?token=' .
            rawurlencode($token) .
            '&lang=' .
            ($language === 'fr' ? 'fr' : 'en');
        if ($this->config['mail']['transport'] === 'brevo') {
            return $this->template($email, $purpose === 'verify' ? 'verify' : 'reset', $language, [
                'action_url' => $url,
            ]);
        }
        $subject =
            $translations[$purpose === 'verify' ? 'mail_verify_subject' : 'mail_reset_subject'];
        $body =
            $translations[$purpose === 'verify' ? 'mail_verify_body' : 'mail_reset_body'] .
            "\n\n" .
            $url .
            "\n\n" .
            $translations['mail_ignore'] .
            "\n\nTableQuest";
        return $this->message($email, $subject, $body);
    }

    public function message(
        string $email,
        string $subject,
        string $body,
        string $replyTo = '',
    ): bool {
        if (
            !$this->ready() ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL))
        ) {
            return false;
        }

        $settings = $this->config['mail'];
        try {
            if ($settings['transport'] === 'brevo') {
                if (!filter_var($settings['from_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    return false;
                }
                $payload = [
                    'sender' => [
                        'email' => $settings['from_email'],
                        'name' => $settings['from_name'] ?? 'TableQuest',
                    ],
                    'to' => [['email' => $email]],
                    'subject' => $subject,
                    'textContent' => $body,
                ];
                if ($replyTo !== '') {
                    $payload['replyTo'] = ['email' => $replyTo];
                }
                return $this->brevoRequest($payload);
            }
            if ($settings['transport'] === 'file') {
                $folder = $settings['outbox'];
                if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
                    return false;
                }
                $payload = json_encode(
                    [
                        'to' => $email,
                        'subject' => $subject,
                        'body' => $body,
                        'reply_to' => $replyTo,
                    ],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );
                return file_put_contents(
                    $folder . '/' . bin2hex(random_bytes(16)) . '.json',
                    $payload,
                    LOCK_EX,
                ) !== false;
            }
            $mailer = new PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $settings['host'];
            $mailer->Port = (int) $settings['port'];
            $mailer->SMTPSecure = $settings['encryption'];
            $mailer->SMTPAuth = $settings['username'] !== '';
            $mailer->Username = $settings['username'];
            $mailer->Password = $settings['password'];
            $mailer->Timeout = 10;
            $mailer->CharSet = 'UTF-8';
            $mailer->setFrom($settings['from_email'], $settings['from_name']);
            $mailer->addAddress($email);
            if ($replyTo !== '') {
                $mailer->addReplyTo($replyTo);
            }
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            return $mailer->send();
        } catch (\Throwable) {
            // Never put credentials, recipient addresses or bearer links into the error log.
            error_log(
                'TableQuest account email delivery failed. Check the private SMTP configuration.',
            );
            return false;
        }
    }

    public function deliver(string $email, string $subject, string $body): bool
    {
        return $this->message($email, $subject, $body);
    }

    public function template(string $email, string $kind, string $language, array $params): bool
    {
        $id = $this->config['mail']['templates'][$kind][$language === 'fr' ? 'fr' : 'en'] ?? 0;
        if (
            !$this->ready() ||
            $this->config['mail']['transport'] !== 'brevo' ||
            !is_int($id) ||
            $id < 1 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            return false;
        }
        try {
            // Use the sender and subject saved in Brevo. Never log credentials, tokens or payloads.
            return $this->brevoRequest([
                'to' => [['email' => $email]],
                'templateId' => $id,
                'params' => $params,
            ]);
        } catch (\Throwable) {
            error_log('TableQuest template delivery failed. Check private Brevo settings.');
            return false;
        }
    }

    protected function brevoRequest(array $payload): bool
    {
        $handle = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'api-key: ' . $this->config['mail']['brevo_api_key'],
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
        $raw = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        $result = is_string($raw) ? json_decode($raw, true) : null;
        return $status === 201 && is_array($result) && !empty($result['messageId']);
    }
}
