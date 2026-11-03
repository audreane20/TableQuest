<?php
use Slim\Psr7\Response;
// Run after existing tests so catalogue mutations remain isolated from their fixtures.
$db = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
\App\Model\Catalog::useDatabase($db);
\App\Model\Catalog::seed($db);
\App\Model\Catalog::seedLocations($db);
$users = new \App\Model\UserModel($db);
$member = $users->register(
    'Member',
    'member@example.com',
    'Test password twelve1',
    'Test password twelve1',
);
$manager = $users->register(
    'Manager',
    'manager@example.com',
    'Test password twelve1',
    'Test password twelve1',
);
$profile = new \App\Model\ProfileModel($db);
$model = new \App\Model\ReservationModel($db);
$controller = new \App\Controller\PageController($view, $model, '', $profile);
$store = new \App\Model\AdminModel($db);
$admin = new \App\Controller\AdminController($controller, $users, $store, '');
$_SESSION = ['csrf' => 'admin-csrf', 'owner' => 'guest'];
check($admin->dashboard($request, new Response())->getStatusCode() === 303, 'Guest admin access');
$_SESSION['user_id'] = $member['id'];
check($admin->dashboard($request, new Response())->getStatusCode() === 403, 'Member admin access');
check(
    $admin->bookingOptions($request, new Response(), ['option' => 'customers'])->getStatusCode() ===
        403,
    'Member accessed customer suggestions',
);
$db->prepare('INSERT INTO admin_users (user_id) VALUES (?)')->execute([$manager['id']]);
$_SESSION['user_id'] = $manager['id'];
$_SESSION['session_version'] = 0;
check($users->find((int) $manager['id'])['is_admin'], 'Admin flag missing');
$save = fn($kind, $id, $data) => $admin->save(
    $factory->createServerRequest('POST', '/admin/' . $kind . '/' . $id)->withParsedBody($data),
    new Response(),
    ['kind' => $kind, 'id' => (string) $id],
);
check(
    $save('customers', $member['id'], ['csrf' => 'bad'])->getStatusCode() === 403,
    'Customer edit CSRF bypass',
);
check(
    $save('customers', $member['id'], [
        'csrf' => 'admin-csrf',
        'name' => 'Member Updated',
        'email' => 'member@example.com',
        'phone' => '514-555-0188',
    ])->getStatusCode() === 303,
    'Admin customer edit failed',
);
check(
    $users->find((int) $member['id'])['name'] === 'Member Updated' &&
        $users->find((int) $member['id'])['phone'] === '514-555-0188',
    'Admin customer changes not saved',
);
foreach (['Member Updated', 'MEMBER@EXAMPLE.COM', '5145550188', '555-0188'] as $search) {
    check(
        array_column($store->customers(1, $search), 'id') === [$member['id']],
        'Customer search failed: ' . $search,
    );
}
check(
    $store->customers(1, 'missing-person') === [] && $store->customers(1, "%' OR 1=1 --") === [],
    'Customer search wildcard or SQL injection',
);
$oldVersion = (int) $users->find((int) $member['id'])['session_version'];
check(
    $save('customers', $member['id'], ['csrf' => 'bad', 'action' => 'block'])->getStatusCode() ===
        403,
    'Block CSRF bypass',
);
check(
    $save('customers', $manager['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'block',
    ])->getStatusCode() === 422,
    'Admin self-block accepted',
);
check(
    $save('customers', $member['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'block',
    ])->getStatusCode() === 303,
    'Customer block failed',
);
check(
    $users->find((int) $member['id'])['blocked'] &&
        (int) $users->find((int) $member['id'])['session_version'] > $oldVersion,
    'Block failed to invalidate sessions',
);
check(
    $users->authenticate('member@example.com', 'Test password twelve1') === null,
    'Blocked customer logged in',
);
check(
    $save('customers', $member['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'unblock',
    ])->getStatusCode() === 303 &&
        $users->authenticate('member@example.com', 'Test password twelve1') !== null,
    'Unblock failed',
);
$_SESSION['user_id'] = $member['id'];
check(
    $save('customers', $manager['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'block',
    ])->getStatusCode() === 403,
    'Customer can block accounts',
);
$_SESSION['user_id'] = $manager['id'];
check(
    $save('customers', $member['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'delete',
    ])->getStatusCode() === 422 && $users->find((int) $member['id']) !== null,
    'Customer delete unexpectedly allowed',
);
check($save('games', 'new', [])->getStatusCode() === 403, 'Missing admin CSRF accepted');
check($save('games', 'new', ['csrf' => []])->getStatusCode() === 400, 'Array admin input accepted');
$game = \App\Model\Catalog::games()[1];
$form = array_map(fn($v) => is_array($v) ? '' : (string) $v, $game);
$form['csrf'] = 'admin-csrf';
$form['name'] = '<script>Board</script>';
$form['location_1'] = 'yes';
check($save('games', 'new', $form)->getStatusCode() === 303, 'Create game failed');
$games = \App\Model\Catalog::games();
$gameId = max(array_keys($games));
check(count($games) === 7 && $games[$gameId]['name'] === $form['name'], 'Game not persisted');
$custom = array_replace($form, ['new_genre' => 'Cooperative', 'new_genre_fr' => 'Coopératif']);
$store->saveGame($gameId, $custom);
$genreCode = \App\Model\Catalog::games()[$gameId]['genre'];
check(\App\Model\Catalog::genres()[$genreCode]['name_fr'] === 'Coopératif', 'New genre not stored');
$genreCount = count(\App\Model\Catalog::genres());
$store->saveGame($gameId, $custom);
check(count(\App\Model\Catalog::genres()) === $genreCount, 'Duplicate genre created');
$picture = tempnam(sys_get_temp_dir(), 'tq-image-');
try {
    file_put_contents(
        $picture,
        base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
        ),
    );
    $upload = new \Slim\Psr7\UploadedFile($picture, 'photo.png', 'image/png', filesize($picture));
    $store->saveGame($gameId, array_replace($form, ['genre' => $genreCode]), $upload);
    $storedImage = \App\Model\Catalog::games()[$gameId]['image'];
    check(is_file(__DIR__ . '/../public' . $storedImage), 'Image not stored');
    $store->saveGame($gameId, $form);
    check(
        \App\Model\Catalog::games()[$gameId]['image'] === $storedImage,
        'Editing removed existing picture',
    );
    file_put_contents($picture, 'not an image');
    rejects(
        fn() => $store->saveGame(
            $gameId,
            $form,
            new \Slim\Psr7\UploadedFile($picture, 'photo.png', 'image/png', 12),
        ),
        'admin_image_invalid',
    );
} finally {
    unlink($picture);
    if (isset($storedImage)) {
        unlink(__DIR__ . '/../public' . $storedImage);
    }
}
$form['stock'] = '3';
check($save('games', $gameId, $form)->getStatusCode() === 303, 'Update game failed');
check(\App\Model\Catalog::games()[$gameId]['stock'] === 3, 'Stock not updated');
foreach ([0 => 'stock-out', 1 => 'stock-low', 4 => 'stock-low', 5 => ''] as $stock => $class) {
    $save('games', $gameId, array_replace($form, ['stock' => (string) $stock]));
    $html = (string) $admin
        ->dashboard($request->withQueryParams(['tab' => 'games']), new Response())
        ->getBody();
    $html = explode('<div class="admin-table"', $html)[0];
    $warningLink = 'href="/admin/games/' . $gameId . '"';
    check(
        $class === ''
            ? !str_contains($html, $warningLink)
            : preg_match(
                    '/stock-warning ' .
                        preg_quote($class, '/') .
                        '"\s+' .
                        preg_quote($warningLink, '/') .
                        '/',
                    $html,
                ) === 1,
        'Stock warning boundary ' . $stock,
    );
}
check(
    $save('games', $gameId, array_replace($form, ['price' => '1.5']))->getStatusCode() === 422,
    'Fractional cents accepted',
);
foreach (['en', 'fr'] as $language) {
    $dictionary = $language === 'fr' ? $fr : $en;
    $twig->addGlobal('lang', $language);
    foreach (['games', 'customers', 'reservations'] as $tab) {
        $result = $admin->dashboard($request->withQueryParams(['tab' => $tab]), new Response());
        check($result->getStatusCode() === 200, 'Admin dashboard rendering');
        check(!str_contains((string) $result->getBody(), '<script>Board</script>'), 'Admin XSS');
    }
    foreach (['games', 'reservations'] as $kind) {
        check(
            $admin
                ->edit($request, new Response(), ['kind' => $kind, 'id' => 'new'])
                ->getStatusCode() === 200,
            'Admin form rendering',
        );
    }
    check(
        $admin
            ->edit($request, new Response(), [
                'kind' => 'customers',
                'id' => (string) $member['id'],
            ])
            ->getStatusCode() === 200,
        'Customer edit form rendering',
    );
}
$booking = [
    'csrf' => 'admin-csrf',
    'user_id' => (string) $member['id'],
    'name' => 'Guest',
    'email' => 'guest@example.com',
    'phone' => '514-555-0199',
    'location_id' => '1',
    'seating' => 'indoor',
    'date' => date('Y-m-d', strtotime('+2 days')),
    'time' => '18:00',
    'guests' => '3',
    'requests' => '',
    'status' => 'Confirmed',
];
check($save('reservations', 'new', $booking)->getStatusCode() === 303, 'Admin reservation create');
$r = $model->history($member['owner_token'])[0];
check(in_array('18:00', $store->reservationTimes($booking, null), true), 'Available time missing');
$suggestions = $admin->bookingOptions(
    $request->withQueryParams(['q' => 'member@example.com']),
    new Response(),
    ['option' => 'customers'],
);
$suggested = json_decode((string) $suggestions->getBody(), true);
check(
    count($suggested) === 1 &&
        $suggested[0]['id'] == $member['id'] &&
        !isset($suggested[0]['owner_token']),
    'Customer suggestions incorrect or sensitive',
);
check(
    $store->reservationTimes(array_replace($booking, ['date' => '2020-01-01']), null) === [],
    'Past date offered',
);
check(
    $store->reservationTimes(
        array_replace($booking, ['location_id' => '3', 'seating' => 'outdoor']),
        null,
    ) === [],
    'Unavailable patio offered',
);
foreach (['Guest', 'GUEST@EXAMPLE.COM', '5145550199'] as $search) {
    check(
        count($store->reservations(['q' => $search], 1)) === 1,
        'Reservation customer search failed',
    );
}
check(
    count(
        $store->reservations(
            [
                'q' => 'Guest',
                'date' => $booking['date'],
                'status' => 'Confirmed',
                'location' => '1',
            ],
            1,
        ),
    ) === 1,
    'Combined reservation filters failed',
);
check(
    $store->reservations(['q' => 'Guest', 'status' => 'Cancelled'], 1) === [],
    'Reservation search ignores status',
);
check($store->reservations(['q' => "%' OR 1=1 --"], 1) === [], 'Reservation search injection');
check($r['phone'] === '514-555-0199', 'Admin reservation phone not saved');
check(
    $save(
        'reservations',
        $r['id'],
        array_replace($booking, ['time' => '20:00']),
    )->getStatusCode() === 303,
    'Admin reservation update',
);
check(
    $store->reservation((int) $r['id'])['confirmation'] === $r['confirmation'],
    'Confirmation changed',
);
check(
    count($model->available(1, 'indoor', $booking['date'], '18:00')) === 5,
    'Old capacity retained',
);
for ($i = 0; $i < 5; $i++) {
    $model->book(array_replace($booking, ['time' => '12:00']), 'other-' . $i);
}
check(!in_array('12:00', $store->reservationTimes($booking, null), true), 'Full time offered');
$slotId = (int) $db
    ->query("SELECT id FROM reservations WHERE booking_time='12:00' LIMIT 1")
    ->fetchColumn();
check(
    in_array('12:00', $store->reservationTimes($booking, $slotId), true),
    'Editing reservation hides its own table',
);
check(
    $save(
        'reservations',
        'new',
        array_replace($booking, ['user_id' => '', 'time' => '14:00']),
    )->getStatusCode() === 303,
    'Manual customer reservation failed',
);
$manualOwner = $db
    ->query("SELECT owner_token FROM reservations WHERE booking_time='14:00'")
    ->fetchColumn();
check($manualOwner !== $member['owner_token'], 'Manual email incorrectly linked account');
check(
    $save(
        'reservations',
        $r['id'],
        array_replace($booking, ['time' => '12:00']),
    )->getStatusCode() === 422,
    'Overbooking accepted',
);
check(
    $store->reservation((int) $r['id'])['booking_time'] === '20:00' &&
        count($model->available(1, 'indoor', $booking['date'], '20:00')) === 4,
    'Failed edit did not roll back',
);
check(
    $save('reservations', $r['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'delete',
    ])->getStatusCode() === 422,
    'Unconfirmed delete accepted',
);
check(
    $save('reservations', $r['id'], [
        'csrf' => 'admin-csrf',
        'action' => 'delete',
        'confirm' => 'yes',
    ])->getStatusCode() === 303,
    'Reservation delete failed',
);
check(
    !$store->reservation((int) $r['id']) &&
        count($model->available(1, 'indoor', $booking['date'], '20:00')) === 5,
    'Delete retained reservation or capacity',
);
$profile->changeCart((int) $member['id'], $gameId, 1);
$profile->toggleFavorite((int) $member['id'], $gameId);
check(
    $save('games', $gameId, [
        'csrf' => 'admin-csrf',
        'action' => 'delete',
        'confirm' => 'yes',
    ])->getStatusCode() === 303,
    'Game delete failed',
);
check(
    !isset(\App\Model\Catalog::games()[$gameId]) &&
        !$profile->cart((int) $member['id']) &&
        !$profile->favorites((int) $member['id']),
    'Game delete cleanup failed',
);
$db->prepare('DELETE FROM admin_users WHERE user_id=?')->execute([$manager['id']]);
check($save('games', 'new', $form)->getStatusCode() === 403, 'Revoked admin can mutate');
