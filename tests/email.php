<?php
use App\Model\AccountTokenModel;
use App\Service\AccountMailer;
use App\Controller\EmailController;
use Slim\Psr7\Response;

$tokens = new AccountTokenModel($db);
$emailUser = $users->register(
    'Email Tester',
    'email-flow@example.com',
    'Email test password1',
    'Email test password1',
);
$userId = (int) $emailUser['id'];
$verification = $tokens->issue($userId, 'verify');
check(strlen($verification) === 64, 'Token entropy/encoding');
$storedToken = $db->query('SELECT token_hash FROM account_tokens')->fetchColumn();
check(
    $storedToken === hash('sha256', $verification) && $storedToken !== $verification,
    'Raw token stored in database',
);
check($tokens->lookup($verification, 'reset') === null, 'Verification token accepted as reset');
$newVerification = $tokens->issue($userId, 'verify');
check(!$tokens->lookup($verification, 'verify'), 'Resend did not invalidate old token');
$tokens->consume($newVerification, 'verify');
check((bool) $users->find($userId)['verified_at'], 'Email verification not saved');
rejects(fn() => $tokens->consume($newVerification, 'verify'), 'email_invalid_link');
$reset = $tokens->issue($userId, 'reset');
rejects(fn() => $tokens->consume($reset, 'reset', 'short', 'short'), 'auth_password_rule');
rejects(
    fn() => $tokens->consume($reset, 'reset', 'Long new password1', 'mismatch'),
    'auth_password_mismatch',
);
check((bool) $tokens->lookup($reset, 'reset'), 'Validation consumed reset token');
$db->exec('UPDATE account_tokens SET expires_at=0');
rejects(
    fn() => $tokens->consume($reset, 'reset', 'Long new password1', 'Long new password1'),
    'email_invalid_link',
);
$reset = $tokens->issue($userId, 'reset');
$version = (int) $users->find($userId)['session_version'];
$tokens->consume($reset, 'reset', 'Long new password1', 'Long new password1');
check(
    !$users->authenticate('email-flow@example.com', 'Email test password1'),
    'Old password still accepted',
);
check(
    (bool) $users->authenticate('email-flow@example.com', 'Long new password1'),
    'New password rejected',
);
check(
    (int) $users->find($userId)['session_version'] === $version + 1,
    'Existing sessions not invalidated',
);
check(
    $users->find($userId)['owner_token'] === $emailUser['owner_token'],
    'Reset detached account reservations',
);
rejects(
    fn() => $tokens->consume($reset, 'reset', 'Another password1', 'Another password1'),
    'email_invalid_link',
);

$fakeMailer = new class ([]) extends AccountMailer {
    public array $messages = [];
    public bool $enabled = true;
    public bool $succeeds = true;
    public function ready(): bool
    {
        return $this->enabled;
    }
    public function send(string $email, string $purpose, string $token, string $language): bool
    {
        $this->messages[] = compact('email', 'purpose', 'token', 'language');
        return $this->succeeds;
    }
};
$emails = new EmailController($controller, $users, $tokens, $fakeMailer, '/TableQuest/public');
$_SESSION = ['csrf' => 'email-csrf', 'owner' => 'email-guest', 'lang' => 'fr'];
$emailPost = fn($mode, $payload) => $emails->submit(
    $factory
        ->createServerRequest('POST', '/' . $mode, ['REMOTE_ADDR' => '192.0.2.50'])
        ->withParsedBody($payload),
    new Response(),
    ['email_mode' => $mode],
);
check(
    $emailPost('forgot-password', ['email' => 'email-flow@example.com'])->getStatusCode() === 403,
    'Reset request CSRF bypass',
);
$known = $emailPost('forgot-password', [
    'csrf' => 'email-csrf',
    'email' => 'email-flow@example.com',
]);
$unknown = $emailPost('forgot-password', [
    'csrf' => 'email-csrf',
    'email' => 'unknown-flow@example.com',
]);
check(
    (string) $known->getBody() === (string) $unknown->getBody(),
    'Reset response reveals account existence',
);
check(
    count($fakeMailer->messages) === 1 && $fakeMailer->messages[0]['language'] === 'fr',
    'Incorrect mail recipient/language',
);
$raw = $fakeMailer->messages[0]['token'];
$land = $emails->form($request->withQueryParams(['token' => $raw]), new Response(), [
    'email_mode' => 'reset-password',
]);
check(
    $land->getStatusCode() === 303 &&
        $land->getHeaderLine('Location') === '/TableQuest/public/reset-password',
    'Token not removed from URL',
);
check((bool) $tokens->lookup($raw, 'reset'), 'Email GET consumed token');
$form = $emails->form($request, new Response(), ['email_mode' => 'reset-password']);
check(
    $form->getStatusCode() === 200 && !str_contains((string) $form->getBody(), $raw),
    'Reset token rendered in HTML',
);
$finished = $emailPost('reset-password', [
    'csrf' => 'email-csrf',
    'password' => 'New controller password1',
    'password_confirmation' => 'New controller password1',
]);
check(
    $finished->getHeaderLine('Location') === '/TableQuest/public/login' &&
        !isset($_SESSION['user_id']),
    'Reset unexpectedly logged user in',
);
check(!$tokens->lookup($raw, 'reset'), 'Reset link reusable');

$_SESSION['user_id'] = $userId;
$fakeMailer->succeeds = false;
$failedUser = $users->register(
    'Unverified',
    'unverified@example.com',
    'Long unverified pass1',
    'Long unverified pass1',
);
check(!$emails->sendVerification($failedUser), 'Delivery failure reported as sent');
$last = $fakeMailer->messages[array_key_last($fakeMailer->messages)];
check(!$tokens->lookup($last['token'], 'verify'), 'Failed delivery left active token');
$fakeMailer->succeeds = true;
check($emails->sendVerification($failedUser), 'Verification mail not requested');
$last = $fakeMailer->messages[array_key_last($fakeMailer->messages)];
$emails->form($request->withQueryParams(['token' => $last['token']]), new Response(), [
    'email_mode' => 'verify-email',
]);
check(!$users->find((int) $failedUser['id'])['verified_at'], 'Scanner GET verified email');
$emailPost('verify-email', ['csrf' => $_SESSION['csrf']]);
check((bool) $users->find((int) $failedUser['id'])['verified_at'], 'Verification POST failed');
check($_SESSION['user_id'] === $userId, 'Verification switched accounts');
$fakeMailer->enabled = false;
check(
    $emailPost('forgot-password', [
        'csrf' => $_SESSION['csrf'],
        'email' => 'email-flow@example.com',
    ])->getStatusCode() === 422,
    'Unconfigured mail claimed success',
);
foreach (['en', 'fr'] as $language) {
    $dictionary = $language === 'fr' ? $fr : $en;
    $twig->addGlobal('lang', $language);
    foreach (['forgot-password', 'reset-password', 'verify-email'] as $mode) {
        check(
            $controller->render(new Response(), 'email', ['mode' => $mode])->getStatusCode() ===
                200,
            'Email template render',
        );
    }
}

// Exercise the real mail composer without connecting to an external SMTP server.
$outbox = sys_get_temp_dir() . '/tablequest-mail-test-' . bin2hex(random_bytes(8));
$mailConfig = require __DIR__ . '/../config.example.php';
$mailConfig['mail']['transport'] = 'file';
$mailConfig['mail']['outbox'] = $outbox;
$realMailer = new AccountMailer($mailConfig);
try {
    check(
        $realMailer->send('mail-test@example.invalid', 'verify', str_repeat('a', 64), 'fr'),
        'Local mail composition failed',
    );
    $files = glob($outbox . '/*.json');
    check(count($files) === 1, 'Outbox message missing');
    $message = json_decode(file_get_contents($files[0]), true, 512, JSON_THROW_ON_ERROR);
    check($message['subject'] === $fr['mail_verify_subject'], 'Wrong email subject language');
    check(
        str_contains(
            $message['body'],
            'http://localhost/TableQuest/public/verify-email?token=' .
                str_repeat('a', 64) .
                '&lang=fr',
        ),
        'Incorrect email origin or token URL',
    );
    check(str_contains($message['body'], '24 heures'), 'Verification expiry not explained');
} finally {
    foreach (glob($outbox . '/*.json') ?: [] as $testMessage) {
        unlink($testMessage);
    }
    if (is_dir($outbox)) {
        rmdir($outbox);
    }
}
