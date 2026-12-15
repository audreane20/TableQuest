<?php
// Capture what the contact form sends so we can check it without emailing anyone.
$mail = new class ([]) extends \App\Service\AccountMailer {
    public array $sent = [];
    public bool $success = true;
    public function ready(): bool
    {
        return true;
    }
    public function message(
        string $email,
        string $subject,
        string $body,
        string $replyTo = '',
    ): bool {
        $this->sent[] = compact('email', 'subject', 'body', 'replyTo');
        return $this->success;
    }
};
$db = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
$users = new \App\Model\UserModel($db);
$manager = $users->register(
    'Contact admin',
    'contact-admin@example.test',
    'Password123',
    'Password123',
);
$db->prepare('INSERT INTO admin_users (user_id) VALUES (?)')->execute([$manager['id']]);
$contact = new \App\Controller\ContactController($controller, $db, $mail, '');
$_SESSION = ['csrf' => 'contact-csrf'];
$form = [
    'csrf' => 'contact-csrf',
    'name' => 'Visitor',
    'email' => 'visitor@example.test',
    'subject' => 'Question',
    'message' => 'Is the patio open?',
];
$send = fn($data) => $contact->submit($request->withParsedBody($data), new \Slim\Psr7\Response());
check(
    $send(array_replace($form, ['csrf' => 'bad']))->getStatusCode() === 403,
    'Contact CSRF bypass',
);
check(
    $send(array_replace($form, ['email' => 'bad']))->getStatusCode() === 422,
    'Contact invalid email accepted',
);
check(
    $send(
        array_replace($form, ['subject' => "Question\r\nBcc: other@example.test"]),
    )->getStatusCode() === 422,
    'Contact header injection accepted',
);
check($send($form)->getStatusCode() === 303 && count($mail->sent) === 1, 'Contact send failed');
check(
    $mail->sent[0]['email'] === 'contact-admin@example.test' &&
        $mail->sent[0]['replyTo'] === $form['email'] &&
        str_contains($mail->sent[0]['body'], $form['message']),
    'Contact delivery payload wrong',
);
$mail->success = false;
check($send($form)->getStatusCode() === 503, 'Contact failure reported as success');
for ($i = 0; $i < 3; $i++) {
    $send($form);
}
check($send($form)->getStatusCode() === 429, 'Contact rate limit failed');
