<?php
// Loaded by run.php before any output. This database is isolated from the website.
use App\Model\UserModel;
use App\Controller\AuthController;
use Slim\Psr7\Response;

$users = new UserModel($db);
$password = 'A long test passphrase1!';
$alice = $users->register('Alice Example', ' ALICE@example.com ', $password, $password);
check($alice['email'] === 'alice@example.com', 'Email normalization failed');
$hash = $db
    ->query("SELECT password_hash FROM users WHERE email='alice@example.com'")
    ->fetchColumn();
check($hash !== $password && password_verify($password, $hash), 'Password stored unsafely');
check(!isset($alice['password_hash']), 'Password hash exposed');
check($users->authenticate('Alice@Example.com', $password)['id'] === $alice['id'], 'Login failed');
check(
    $users->authenticate('alice@example.com', 'incorrect password') === null,
    'Wrong password accepted',
);
check($users->authenticate('nobody@example.com', $password) === null, 'Unknown user accepted');
rejects(
    fn() => $users->register('Duplicate', 'alice@example.com', $password, $password),
    'auth_register_failed',
);
rejects(
    fn() => $users->register('Name', 'bad', 'long test password', 'long test password'),
    'auth_invalid_fields',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', 'short', 'short'),
    'auth_password_rule',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', 'longpassword1', 'longpassword1'),
    'auth_password_rule',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', 'Longpassword', 'Longpassword'),
    'auth_password_rule',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', 'LONGPASSWORD1', 'LONGPASSWORD1'),
    'auth_password_rule',
);
$eight = $users->register(
    'Eight Char',
    'eight@example.com',
    'Abcdefg1',
    'Abcdefg1',
    '+1 (514) 555-0111',
);
check(
    $eight['email'] === 'eight@example.com' && $eight['phone'] === '+1 (514) 555-0111',
    'Account phone or eight-character password rejected',
);
rejects(
    fn() => $users->saveProfile(
        (int) $eight['id'],
        'Eight Char',
        'eight@example.com',
        'invalid-phone',
    ),
    'profile_invalid_phone',
);
rejects(
    fn() => $users->saveProfile((int) $eight['id'], 'Eight Char', 'alice@example.com', ''),
    'profile_email_taken',
);
$profileTokens = new \App\Model\AccountTokenModel($db);
$verify = $profileTokens->issue((int) $eight['id'], 'verify');
$profileTokens->consume($verify, 'verify');
$resetLink = $profileTokens->issue((int) $eight['id'], 'reset');
$oldVersion = (int) $users->find((int) $eight['id'])['session_version'];
$changed = $users->saveProfile(
    (int) $eight['id'],
    'Eight Updated',
    'eight-new@example.com',
    '514-555-0111',
);
check(
    $changed['name'] === 'Eight Updated' &&
        $changed['phone'] === '514-555-0111' &&
        !$changed['verified_at'],
    'Profile change or verification reset failed',
);
check(
    (int) $changed['session_version'] === $oldVersion + 1 &&
        !$profileTokens->lookup($resetLink, 'reset'),
    'Email change kept old sessions or reset token',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', str_repeat('a', 73), str_repeat('a', 73)),
    'auth_password_rule',
);
rejects(
    fn() => $users->register('Name', 'test@example.com', $password, 'different'),
    'auth_password_mismatch',
);
for ($i = 0; $i < 10; $i++) {
    $users->attempt('limited@example.com', '192.0.2.10');
}
rejects(fn() => $users->attempt('limited@example.com', '192.0.2.11'), 'auth_throttled');
for ($i = 0; $i < 30; $i++) {
    $users->attempt('ip-' . $i . '@example.com', '192.0.2.20');
}
rejects(fn() => $users->attempt('another@example.com', '192.0.2.20'), 'auth_throttled');
$db->exec('UPDATE auth_attempts SET attempted_at=0');
$users->attempt('limited@example.com', '192.0.2.10');
check(
    (int) $db->query('SELECT COUNT(*) FROM auth_attempts')->fetchColumn() === 1,
    'Expired limits not cleared',
);

session_start();
$_SESSION = ['csrf' => 'auth-csrf', 'owner' => 'guest-session', 'lang' => 'fr', 'cart' => [1 => 2]];
$twig->addGlobal('csrf', $_SESSION['csrf']);
$auth = new AuthController($controller, $users, '/TableQuest/public', $profile);
$submit = fn($mode, $payload) => $auth->submit(
    $factory
        ->createServerRequest('POST', '/' . $mode, ['REMOTE_ADDR' => '192.0.2.30'])
        ->withParsedBody($payload),
    new Response(),
    ['mode' => $mode],
);
check(
    $auth->account($request, new Response())->getHeaderLine('Location') ===
        '/TableQuest/public/login',
    'Guest accessed account',
);
check(
    $submit('login', ['email' => 'alice@example.com', 'password' => $password])->getStatusCode() ===
        403,
    'Login CSRF bypass',
);
check(
    $submit('login', ['csrf' => ['bad']])->getStatusCode() === 400,
    'Auth array payload accepted',
);
$failed = $submit('login', [
    'csrf' => 'auth-csrf',
    'email' => 'alice@example.com',
    'password' => 'wrong password',
]);
check(
    $failed->getStatusCode() === 422 && !isset($_SESSION['user_id']),
    'Failed login created session',
);
check(!str_contains((string) $failed->getBody(), 'wrong password'), 'Password echoed into form');
$model->book(array_replace($data, ['time' => '14:00']), 'guest-session');
$oldId = session_id();
$success = $submit('login', [
    'csrf' => 'auth-csrf',
    'email' => 'alice@example.com',
    'password' => $password,
]);
check(
    $success->getStatusCode() === 303 &&
        $success->getHeaderLine('Location') === '/TableQuest/public/account',
    'Login redirect',
);
check(session_id() !== $oldId && $_SESSION['csrf'] !== 'auth-csrf', 'Session/CSRF rotation failed');
check(
    $_SESSION['user_id'] === $alice['id'] && $_SESSION['owner'] === $alice['owner_token'],
    'Identity not established',
);
check(
    $profile->cart((int) $alice['id'])[1] === 2 && !isset($_SESSION['cart']),
    'Legacy cart not persisted during login',
);
check(
    count($model->history($alice['owner_token'])) === 1 && !$model->history('guest-session'),
    'Guest booking not attached',
);
$logoutToken = $_SESSION['csrf'];
$oldId = session_id();
check($submit('logout', ['csrf' => 'bad'])->getStatusCode() === 403, 'Logout CSRF bypass');
$logout = $submit('logout', ['csrf' => $logoutToken]);
check(
    $logout->getStatusCode() === 303 && !isset($_SESSION['user_id']) && !isset($_SESSION['cart']),
    'Logout leaked account state',
);
check(
    $_SESSION['lang'] === 'fr' &&
        $_SESSION['owner'] !== $alice['owner_token'] &&
        session_id() !== $oldId,
    'Logout session not isolated',
);
check(
    $auth->account($request, new Response())->getStatusCode() === 303,
    'Account accessible after logout',
);
$submit('login', [
    'csrf' => $_SESSION['csrf'],
    'email' => 'alice@example.com',
    'password' => $password,
]);
check(count($model->history($_SESSION['owner'])) === 1, 'History lost after new login');
check($profile->cart((int) $_SESSION['user_id'])[1] === 2, 'Cart lost after new login');
$submit('logout', ['csrf' => $_SESSION['csrf']]);
$submit('register', [
    'csrf' => $_SESSION['csrf'],
    'name' => 'Bob Example',
    'email' => 'bob@example.com',
    'password' => $password,
    'password_confirmation' => $password,
]);
check(
    isset($_SESSION['user_id']) && $_SESSION['user_id'] !== $alice['id'],
    'Registration not signed in',
);
check(!$model->history($_SESSION['owner']), 'Other user saw reservations');
$model->cancel((int) $model->history($alice['owner_token'])[0]['id'], $_SESSION['owner']);
check(
    $model->history($alice['owner_token'])[0]['status'] === 'Confirmed',
    'Other user cancelled booking',
);
foreach (['en', 'fr'] as $language) {
    $dictionary = $language === 'fr' ? $fr : $en;
    $twig->addGlobal('lang', $language);
    foreach (['login', 'register'] as $mode) {
        check(
            $controller->render(new Response(), 'auth', ['mode' => $mode])->getStatusCode() === 200,
            'Auth template failed',
        );
    }
    $twig->addGlobal('current_user', $users->find((int) $_SESSION['user_id']));
    check(
        $auth->account($request, new Response())->getStatusCode() === 200,
        'Account template failed',
    );
}
$profilePost = fn(array $payload) => $auth->updateProfile(
    $factory->createServerRequest('POST', '/account/profile')->withParsedBody($payload),
    new Response(),
);
check(
    $profilePost([
        'name' => 'Bob Example',
        'email' => 'bob@example.com',
        'phone' => '514-555-0123',
    ])->getStatusCode() === 403,
    'Profile CSRF bypass',
);
check(
    $profilePost([
        'csrf' => $_SESSION['csrf'],
        'name' => 'Bob Example',
        'email' => 'bob@example.com',
        'phone' => 'bad',
    ])->getStatusCode() === 422,
    'Invalid profile phone accepted',
);
check(
    $profilePost([
        'csrf' => $_SESSION['csrf'],
        'name' => 'Bob Example',
        'email' => 'bob@example.com',
        'phone' => '514-555-0123',
    ])->getStatusCode() === 303,
    'Profile update failed',
);
check(
    $users->find((int) $_SESSION['user_id'])['phone'] === '514-555-0123',
    'Profile phone not saved',
);
require __DIR__ . '/profile.php';
require __DIR__ . '/email.php';
session_destroy();
