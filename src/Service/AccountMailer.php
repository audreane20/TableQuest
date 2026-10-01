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
        return $mail['transport'] === 'file' || ($mail['transport'] === 'smtp' && $mail['host'] !== '' && filter_var($mail['from_email'],FILTER_VALIDATE_EMAIL));
    }

    public function send(string $email, string $purpose, string $token, string $language): bool
    {
        if (!$this->ready()) return false;
        $translations = require __DIR__.'/../translations/'.($language === 'fr' ? 'fr' : 'en').'.php';
        $url = rtrim($this->config['app_url'],'/').($purpose === 'verify' ? '/verify-email' : '/reset-password').'?token='.rawurlencode($token).'&lang='.($language === 'fr' ? 'fr' : 'en');
        $subject = $translations[$purpose === 'verify' ? 'mail_verify_subject' : 'mail_reset_subject'];
        $body = $translations[$purpose === 'verify' ? 'mail_verify_body' : 'mail_reset_body']."\n\n".$url."\n\n".$translations['mail_ignore']."\n\nTableQuest";
        $settings = $this->config['mail'];
        try {
            if ($settings['transport'] === 'file') {
                $folder = $settings['outbox'];
                if (!is_dir($folder) && !mkdir($folder,0700,true) && !is_dir($folder)) return false;
                $payload = json_encode(['to'=>$email,'subject'=>$subject,'body'=>$body],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                return file_put_contents($folder.'/'.bin2hex(random_bytes(16)).'.json',$payload,LOCK_EX) !== false;
            }
            $mailer = new PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $settings['host'];
            $mailer->Port = (int)$settings['port'];
            $mailer->SMTPSecure = $settings['encryption'];
            $mailer->SMTPAuth = $settings['username'] !== '';
            $mailer->Username = $settings['username'];
            $mailer->Password = $settings['password'];
            $mailer->Timeout = 10;
            $mailer->CharSet = 'UTF-8';
            $mailer->setFrom($settings['from_email'],$settings['from_name']);
            $mailer->addAddress($email);
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            return $mailer->send();
        } catch (\Throwable) {
            // Never put credentials, recipient addresses or bearer links into the error log.
            error_log('TableQuest account email delivery failed. Check the private SMTP configuration.');
            return false;
        }
    }
}
