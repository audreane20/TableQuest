<?php
// Account persistence and access control, in the same isolated in-memory database.
$bobId = (int) $_SESSION['user_id'];
$profile->changeCart($bobId, 2, 2);
$profile->toggleFavorite($bobId, 3);
$freshProfile = new \App\Model\ProfileModel($db);
check($freshProfile->cart($bobId) === [2 => 2], 'Fresh model lost saved cart');
check($freshProfile->favorites($bobId) === [3 => true], 'Fresh model lost favorites');
check(!isset($freshProfile->cart((int) $alice['id'])[2]), 'Cart leaked between users');
check(!$freshProfile->favorites((int) $alice['id']), 'Favorites leaked between users');
$profile->changeCart($bobId, 2, 1, true);
check($profile->cart($bobId)[2] === 3, 'Add did not increment saved quantity');
rejects(fn() => $profile->changeCart($bobId, 2, 999), 'invalid_cart');
check($profile->cart($bobId)[2] === 3, 'Invalid quantity overwrote cart');
rejects(fn() => $profile->changeCart($bobId, 5, 1), 'invalid_cart');
$profile->importLegacy($bobId, [2 => 2], [3 => true]);
check(
    $profile->cart($bobId)[2] === 3 && $profile->favorites($bobId) === [3 => true],
    'Legacy import duplicated/lost saved items',
);
$accountHtml = (string) $controller->account(new \Slim\Psr7\Response())->getBody();
check(
    str_contains($accountHtml, 'Azul') && str_contains($accountHtml, 'Wingspan'),
    'Profile did not show saved games',
);
$before = $_SESSION;
$reservationsBefore = (int) $db->query('SELECT COUNT(*) FROM reservations')->fetchColumn();
$_SESSION = ['csrf' => 'guest-token', 'owner' => 'new-guest'];
foreach (['cart', 'wishlist', 'booking', 'history'] as $method) {
    $result = $controller->$method($request, new \Slim\Psr7\Response());
    check(
        $result->getStatusCode() === 303 && $result->getHeaderLine('Location') === '/login',
        'Guest access to ' . $method,
    );
}
foreach (['cart', 'wishlist', 'book', 'cancel'] as $action) {
    $result = $act($action, ['csrf' => 'guest-token', 'id' => 2, 'quantity' => 1] + $data);
    check(
        $result->getStatusCode() === 303 && $result->getHeaderLine('Location') === '/login',
        'Guest mutation: ' . $action,
    );
}
check(
    (int) $db->query('SELECT COUNT(*) FROM reservations')->fetchColumn() === $reservationsBefore,
    'Guest created reservation',
);
check(
    $profile->cart($bobId)[2] === 3 && $profile->favorites($bobId) === [3 => true],
    'Guest changed account data',
);
$_SESSION['after_login'] = '/book';
$return = $submit('login', [
    'csrf' => 'guest-token',
    'email' => 'alice@example.com',
    'password' => $password,
]);
check(
    $return->getHeaderLine('Location') === '/TableQuest/public/book',
    'Login did not return to booking',
);
$submit('logout', ['csrf' => $_SESSION['csrf']]);
$_SESSION['after_login'] = 'https://example.com/';
$return = $submit('login', [
    'csrf' => $_SESSION['csrf'],
    'email' => 'bob@example.com',
    'password' => $password,
]);
check($return->getHeaderLine('Location') === '/TableQuest/public/account', 'Unsafe login redirect');
check(
    $profile->cart((int) $_SESSION['user_id'])[2] === 3 &&
        $profile->favorites((int) $_SESSION['user_id']) === [3 => true],
    'Logout/login lost account items',
);
$profile->changeCart($bobId, 2, 0);
$profile->toggleFavorite($bobId, 3);
check(!$profile->cart($bobId) && !$profile->favorites($bobId), 'Saved item removal failed');
check($profile->cart((int) $alice['id'])[1] === 2, 'Removing Bob items changed Alice cart');
