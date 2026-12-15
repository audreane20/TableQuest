<?php
$db = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
\App\Model\Catalog::useDatabase($db);
\App\Model\Catalog::seed($db);
\App\Model\Catalog::seedLocations($db);
$users = new \App\Model\UserModel($db);
$a = $users->register('Hold A', 'hold-a@example.test', 'Password123', 'Password123');
$b = $users->register('Hold B', 'hold-b@example.test', 'Password123', 'Password123');
$orders = new \App\Model\OrderModel($db);
$profile = new \App\Model\ProfileModel($db);
// Put the stock in the first customer's cart so we can check what the second customer sees.
$profile->changeCart((int) $a['id'], 1, 12);
$profile->changeCart((int) $b['id'], 1, 1);
$expiry = $orders->beginCheckout((int) $a['id']);
check($expiry >= time() + 899 && $expiry <= time() + 900, 'Hold not 15 minutes');
check($orders->beginCheckout((int) $a['id']) === $expiry, 'Refresh extended hold');
$_SESSION['user_id'] = $b['id'];
check(\App\Model\Catalog::games(true)[1]['stock'] === 0, 'Other shopper sees held stock');
check(\App\Model\Catalog::games()[1]['stock'] === 12, 'Hold deducted physical stock');
rejects(fn() => $orders->beginCheckout((int) $b['id']), 'checkout_stock');
$_SESSION['user_id'] = $a['id'];
check(\App\Model\Catalog::games(true)[1]['stock'] === 12, 'Owner cannot see held stock');
$db->prepare('UPDATE checkout_holds SET expires_at=? WHERE user_id=?')->execute([
    time() - 1,
    $a['id'],
]);
$_SESSION['user_id'] = $b['id'];
check(
    \App\Model\Catalog::games(true)[1]['stock'] === 12,
    'Expired hold still reduces available stock',
);
rejects(fn() => $orders->beginCheckout((int) $a['id']), 'checkout_expired');
check($profile->cart((int) $a['id'])[1] === 12, 'Expiry removed cart items');
$orders->beginCheckout((int) $b['id']);
$data = [
    'name' => 'Hold B',
    'email' => 'hold-b@example.test',
    'phone' => '5145550100',
    'address' => '123 Test Street',
    'city' => 'Montréal',
    'province' => 'QC',
    'postal' => 'H2X 1Y4',
    'billing_same' => '1',
    'method' => 'delivery',
    'promo' => '',
];
$quote = $orders->quote((int) $b['id'], $data);
$orders->place((int) $b['id'], $data, bin2hex(random_bytes(32)), $quote['fingerprint'], true);
check(
    \App\Model\Catalog::games()[1]['stock'] === 11 && $orders->holdExpiry((int) $b['id']) === 0,
    'Order double deducted hold or kept it',
);
$profile->changeCart((int) $a['id'], 1, 1);
$orders->beginCheckout((int) $a['id']);
$quote = $orders->quote((int) $a['id'], $data);
$db->prepare('UPDATE checkout_holds SET expires_at=? WHERE user_id=?')->execute([
    time() - 1,
    $a['id'],
]);
rejects(
    fn() => $orders->place(
        (int) $a['id'],
        $data,
        bin2hex(random_bytes(32)),
        $quote['fingerprint'],
        true,
    ),
    'checkout_expired',
);
check(\App\Model\Catalog::games()[1]['stock'] === 11, 'Expired checkout changed inventory');
$pages = new \App\Controller\PageController(
    $view,
    new \App\Model\ReservationModel($db),
    '',
    $profile,
);
$config = require __DIR__ . '/../config.example.php';
$controller = new \App\Controller\CheckoutController(
    $pages,
    $orders,
    '',
    new \App\Service\Places(''),
    new \App\Service\OrderNotifier($db, new \App\Service\AccountMailer($config), $config),
    $users,
);
$_SESSION = [
    'user_id' => (int) $a['id'],
    'csrf' => 'expiry-test',
    'checkout_expires' => time() - 1,
];
$response = $controller->form($request, new \Slim\Psr7\Response());
check(
    $response->getStatusCode() === 303 && $response->getHeaderLine('Location') === '/cart',
    'Expired form not sent to cart',
);
check(
    $orders->holdExpiry((int) $a['id']) === 0 && !isset($_SESSION['checkout_expires']),
    'Expired state not cleared',
);
check(
    $controller->form($request, new \Slim\Psr7\Response())->getStatusCode() === 200,
    'Cannot restart checkout after expiry',
);
$db->prepare('UPDATE checkout_holds SET expires_at=? WHERE user_id=?')->execute([
    time() - 1,
    $a['id'],
]);
$response = $controller->submit(
    $request->withParsedBody(['csrf' => 'expiry-test', 'step' => 'confirm']),
    new \Slim\Psr7\Response(),
);
check(
    $response->getStatusCode() === 303 && $response->getHeaderLine('Location') === '/cart',
    'Expired POST not sent to cart',
);
