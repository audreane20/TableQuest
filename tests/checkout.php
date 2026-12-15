<?php
use Slim\Psr7\Response;
$dictionary = require __DIR__ . '/../src/translations/en.php';
$twig->addGlobal('lang', 'en');
// Use sample addresses and fake replies from Google and the mail service.
$db = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
\App\Model\Catalog::seed($db);
\App\Model\Catalog::seedLocations($db);
\App\Model\Catalog::useDatabase($db);
$users = new \App\Model\UserModel($db);
$buyer = $users->register(
    'Demo Buyer',
    'checkout-buyer@example.test',
    'ExamplePass123',
    'ExamplePass123',
);
$other = $users->register(
    'Other Buyer',
    'checkout-other@example.test',
    'ExamplePass123',
    'ExamplePass123',
);
$manager = $users->register(
    'Demo Admin',
    'checkout-admin@example.test',
    'ExamplePass123',
    'ExamplePass123',
);
$db->prepare('INSERT INTO admin_users (user_id) VALUES (?)')->execute([$manager['id']]);
$profile = new \App\Model\ProfileModel($db);
$orders = new \App\Model\OrderModel($db);
$data = [
    'name' => 'Demo Buyer',
    'email' => 'checkout-buyer@example.test',
    'phone' => '5145550100',
    'address' => '123 Test Street',
    'city' => 'Montréal',
    'province' => 'QC',
    'postal' => 'H2X 1Y4',
    'place_id' => 'test-place',
    'apartment' => '',
    'billing_same' => '1',
    'method' => 'delivery',
    'promo' => 'TABLE10',
    'comments' => 'Test only',
];
$valid = $orders->validate($data);
check($valid['billing_address'] === $data['address'], 'Billing same failed');
rejects(fn() => $orders->validate(array_replace($data, ['province' => 'ON'])), 'checkout_quebec');
rejects(fn() => $orders->validate(array_replace($data, ['postal' => 'bad'])), 'checkout_invalid');
rejects(
    fn() => $orders->validate(array_replace($data, ['promo' => 'INVALID'])),
    'checkout_promo_error',
);
rejects(fn() => $orders->quote((int) $buyer['id'], $valid), 'checkout_empty');
$profile->changeCart((int) $buyer['id'], 1, 2);
$quote = $orders->quote((int) $buyer['id'], $valid);
check(
    $quote['subtotal'] === 11998 && $quote['discount'] === 1200 && $quote['shipping'] === 995,
    'Subtotal/discount/shipping incorrect',
);
check(
    $quote['gst'] === 590 && $quote['qst'] === 1176 && $quote['total'] === 13559,
    'Québec tax rounding incorrect',
);
$pickup = $orders->quote(
    (int) $buyer['id'],
    array_replace($valid, ['method' => 'pickup', 'promo' => '']),
);
check($pickup['shipping'] === 0 && $pickup['discount'] === 0, 'Pickup pricing incorrect');
$token = bin2hex(random_bytes(32));
rejects(fn() => $orders->place((int) $buyer['id'], $data, $token, 'tampered'), 'checkout_changed');
check(
    count($orders->history((int) $buyer['id'])) === 0 &&
        $profile->cart((int) $buyer['id'])[1] === 2,
    'Failed checkout changed data',
);
$code = $orders->place((int) $buyer['id'], $data, $token, $quote['fingerprint']);
$order = $orders->find((int) $buyer['id'], $code);
$customerSearch = new \App\Model\AdminModel($db);
foreach (['123 Test Street', 'H2X', 'Test Street Montréal'] as $search) {
    check(
        array_column($customerSearch->customers(1, $search), 'id') === [$buyer['id']],
        'Order address customer search failed',
    );
}
check($order['total'] === 13559 && count($order['items']) === 1, 'Order not saved');
check(
    $profile->cart((int) $buyer['id']) === [] && \App\Model\Catalog::games()[1]['stock'] === 10,
    'Stock/cart commit failed',
);
check(
    $orders->place((int) $buyer['id'], $data, $token, $quote['fingerprint']) === $code &&
        count($orders->history((int) $buyer['id'])) === 1,
    'Duplicate submission created order',
);
check(\App\Model\Catalog::games()[1]['stock'] === 10, 'Duplicate submission deducted stock');
check($orders->find((int) $other['id'], $code) === null, 'Order ownership leak');
check(count($order['notifications']) === 2, 'Customer and admin email not queued');
$orders->track($code, 'Shipped', '');
check($orders->find((int) $buyer['id'], $code)['tracking'] === $code, 'Tracking missing');
$orders->track($code, 'Delivered', 'DEMO-123');
check(
    $orders->find((int) $buyer['id'], $code)['status'] === 'Delivered',
    'Tracking update missing',
);
rejects(fn() => $orders->track($code, 'Ready', ''), 'tracking_invalid');
$mailer = new class (['mail' => ['transport' => 'disabled']]) extends \App\Service\AccountMailer {
    public array $messages = [];
    public bool $fail = false;
    public function deliver(string $email, string $subject, string $body): bool
    {
        if ($this->fail) {
            return false;
        }
        $this->messages[] = compact('email', 'subject', 'body');
        return true;
    }
};
$config = ['app_url' => 'http://localhost/TableQuest/public', 'mail' => ['transport' => 'smtp']];
$notifier = new \App\Service\OrderNotifier($db, $mailer, $config);
$mailer->fail = true;
$notifier->dispatch($code);
check(
    $orders->find((int) $buyer['id'], $code)['notifications'][0]['status'] === 'failed',
    'Email failure not recorded',
);
check(count($orders->history((int) $buyer['id'])) === 1, 'Mail failure lost order');
$mailer->fail = false;
$notifier->dispatch($code, true);
$notifier->dispatch($code, true);
check(count($mailer->messages) === 2, 'Email retry duplicated sent messages');
check(
    array_column($mailer->messages, 'email') === [$buyer['email'], $manager['email']],
    'Wrong order recipients',
);
check(
    str_contains($mailer->messages[1]['body'], 'To fulfil') &&
        str_contains($mailer->messages[0]['body'], 'GST (5%)'),
    'Order email details missing',
);
$card = [
    'card_number' => '4242 4242 4242 4242',
    'card_expiry' => date('m/y', strtotime('+1 year')),
    'card_cvv' => '123',
];
\App\Service\DemoCard::validate($card);
foreach (
    [
        ['card_number' => '123'],
        ['card_expiry' => '13/99'],
        ['card_expiry' => '01/20'],
        ['card_cvv' => 'ab3'],
    ]
    as $bad
) {
    rejects(
        fn() => \App\Service\DemoCard::validate(array_replace($card, $bad)),
        'checkout_card_invalid',
    );
}
$places = new class ('test-key') extends \App\Service\Places {
    public function ready(): bool
    {
        return true;
    }
    public function search(string $input, string $token): array
    {
        return [['id' => 'test-place', 'label' => '123 Test Street, Montréal']];
    }
    public function address(string $id, string $token): array
    {
        return [
            'address' => '123 Test Street',
            'city' => 'Montréal',
            'province' => 'QC',
            'postal' => 'H2X 1Y4',
            'country' => 'CA',
            'place_id' => 'test-place',
        ];
    }
};
$pages = new \App\Controller\PageController(
    $view,
    new \App\Model\ReservationModel($db),
    '',
    $profile,
);
$checkout = new \App\Controller\CheckoutController($pages, $orders, '', $places, $notifier, $users);
$request = $factory->createServerRequest('POST', '/checkout');
$_SESSION = ['csrf' => 'checkout-csrf'];
check($checkout->form($request, new Response())->getStatusCode() === 303, 'Guest checkout allowed');
$_SESSION['user_id'] = (int) $buyer['id'];
$_SESSION['session_version'] = 0;
check(
    $checkout->submit($request->withParsedBody($data), new Response())->getStatusCode() === 403,
    'Checkout CSRF missing',
);
check(
    $checkout->adminHistory($request, new Response())->getStatusCode() === 403,
    'Customer can see admin orders',
);
$profile->changeCart((int) $buyer['id'], 2, 1);
check(
    $checkout->form($request, new Response())->getStatusCode() === 200,
    'Checkout hold not created',
);
$body = $data + $card + ['csrf' => 'checkout-csrf', 'step' => 'review'];
check(
    $checkout->submit($request->withParsedBody($body), new Response())->getStatusCode() === 422,
    'Unverified address accepted',
);
$search = ['csrf' => 'checkout-csrf', 'q' => '123 Test', 'slot' => 'shipping'];
check(
    $checkout
        ->address($request->withParsedBody($search), new Response(), ['mode' => 'search'])
        ->getStatusCode() === 200,
    'Address search failed',
);
check(
    $checkout
        ->address(
            $request->withParsedBody(['csrf' => 'checkout-csrf', 'id' => 'forged']),
            new Response(),
            ['mode' => 'select'],
        )
        ->getStatusCode() === 422,
    'Unrequested place accepted',
);
check(
    $checkout
        ->address(
            $request->withParsedBody(['csrf' => 'checkout-csrf', 'id' => 'test-place']),
            new Response(),
            ['mode' => 'select'],
        )
        ->getStatusCode() === 200,
    'Address selection failed',
);
$response = $checkout->submit($request->withParsedBody($body), new Response());
check(
    $response->getStatusCode() === 200 &&
        str_contains((string) $response->getBody(), 'Place order'),
    'Review page failed',
);
// A random checkout token can contain 4242. Check the actual fields and card number.
$sessionData = serialize($_SESSION);
foreach (array_keys($card) as $field) {
    check(!str_contains($sessionData, $field), "Checkout kept $field in the session");
}
check(
    !str_contains(str_replace([' ', '-'], '', $sessionData), str_replace(' ', '', $card['card_number'])) &&
    !str_contains($sessionData, serialize('4242')),
    'Checkout kept the demo card number in the session',
);
$confirm = [
    'csrf' => 'checkout-csrf',
    'step' => 'confirm',
    'token' => $_SESSION['checkout']['token'],
];
$response = $checkout->submit($request->withParsedBody($confirm), new Response());
check($response->getStatusCode() === 303, 'Order submit failed');
check(
    !preg_grep('/^card_/', array_keys($db->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch())),
    'Card saved in database',
);
$lastCode = basename($response->getHeaderLine('Location'));
check(
    $checkout->detail($request, new Response(), ['code' => $lastCode])->getStatusCode() === 200,
    'Order detail failed',
);
$_SESSION['user_id'] = (int) $other['id'];
check(
    $checkout->detail($request, new Response(), ['code' => $lastCode])->getStatusCode() === 404,
    'Customer can read another order',
);
$_SESSION['user_id'] = (int) $manager['id'];
check(
    $checkout->adminHistory($request, new Response())->getStatusCode() === 200,
    'Admin order list failed',
);
check(
    str_contains(
        (string) $checkout->adminHistory($request, new Response())->getBody(),
        $lastCode . '/tracking',
    ),
    'Admin list missing status form',
);
check(
    $checkout
        ->tracking(
            $request->withParsedBody(['csrf' => 'wrong', 'status' => 'Shipped']),
            new Response(),
            ['code' => $lastCode],
        )
        ->getStatusCode() === 403,
    'Status update missing CSRF protection',
);
$method = $orders->find(null, $lastCode)['details']['method'];
$newStatus = $method === 'delivery' ? 'Shipped' : 'Ready';
check(
    $checkout
        ->tracking(
            $request->withParsedBody([
                'csrf' => 'checkout-csrf',
                'status' => $newStatus,
                'tracking' => 'TQ-123',
            ]),
            new Response(),
            ['code' => $lastCode],
        )
        ->getStatusCode() === 303,
    'Admin status update failed',
);
check(
    $orders->find((int) $buyer['id'], $lastCode)['status'] === $newStatus,
    'Updated status not visible to order owner',
);
check(
    $checkout->adminDetail($request, new Response(), ['code' => $lastCode])->getStatusCode() ===
        200,
    'Admin order detail failed',
);
// An old receipt should keep the original name and price after a game changes.
// If stock changes before confirmation, the customer should still have their cart.
$profile->changeCart((int) $other['id'], 2, 1);
$staleQuote = $orders->quote((int) $other['id'], $valid);
$savedGame = \App\Model\GameModel::find($db, 2);
$changedGame = $savedGame;
$changedGame['stock'] = 0;
\App\Model\GameModel::save($db, 2, $changedGame);
rejects(
    fn() => $orders->place(
        (int) $other['id'],
        $data,
        bin2hex(random_bytes(32)),
        $staleQuote['fingerprint'],
    ),
    'checkout_stock',
);
check(
    $profile->cart((int) $other['id'])[2] === 1 && $orders->history((int) $other['id']) === [],
    'Stock failure changed cart/orders',
);
\App\Model\GameModel::save($db, 2, $savedGame);
// Fail near the end and check that stock, the order and email jobs all roll back together.
$db->exec(
    "CREATE TRIGGER fail_order_item BEFORE INSERT ON order_items BEGIN SELECT RAISE(ABORT, 'test failure'); END",
);
$beforeStock = \App\Model\Catalog::games()[2]['stock'];
$beforeJobs = (int) $db->query('SELECT COUNT(*) FROM order_notifications')->fetchColumn();
try {
    $orders->place(
        (int) $other['id'],
        $data,
        bin2hex(random_bytes(32)),
        $staleQuote['fingerprint'],
    );
    throw new RuntimeException('Expected storage failure');
} catch (PDOException) {
    check(
        $orders->history((int) $other['id']) === [] &&
            \App\Model\Catalog::games()[2]['stock'] === $beforeStock &&
            (int) $db->query('SELECT COUNT(*) FROM order_notifications')->fetchColumn() ===
                $beforeJobs,
        'Order transaction did not roll back',
    );
}
$db->exec('DROP TRIGGER fail_order_item');
foreach (['en', 'fr'] as $language) {
    $dictionary = require __DIR__ . '/../src/translations/' . $language . '.php';
    $twig->addGlobal('lang', $language);
    check(
        $checkout->form($request, new Response())->getStatusCode() === 303,
        'Empty cart should return to cart',
    );
    check(
        $checkout->adminDetail($request, new Response(), ['code' => $lastCode])->getStatusCode() ===
            200,
        'Order template language failed',
    );
}
$db->exec('UPDATE games SET deleted=1 WHERE id=1');
check(
    $orders->find((int) $buyer['id'], $code)['items'][0]['name'] === 'Catan',
    'Product changes broke receipt',
);

// Use a sample Google reply to test the address fields offline.
// Also try typing the shipping and billing addresses separately.
$dictionary = require __DIR__ . '/../src/translations/en.php';
$twig->addGlobal('lang', 'en');
$manual = array_replace($data, [
    'place_id' => '',
    'billing_same' => '0',
    'billing_address' => '456 Example Avenue',
    'billing_city' => 'Toronto',
    'billing_province' => 'ON',
    'billing_postal' => 'M5V 2T6',
    'billing_place_id' => '',
]);
$orders->validate($manual);
rejects(
    fn() => $orders->validate(array_replace($manual, ['billing_postal' => 'invalid'])),
    'checkout_invalid',
);
rejects(
    fn() => $orders->validate(array_replace($manual, ['billing_address' => ''])),
    'checkout_invalid',
);
$manualGame = $savedGame;
$manualGame['stock'] = 3;
\App\Model\GameModel::save($db, 2, $manualGame);
$_SESSION = [
    'user_id' => (int) $other['id'],
    'session_version' => 0,
    'csrf' => 'manual-csrf',
    'lang' => 'en',
];
$manualBody = $manual + $card + ['csrf' => 'manual-csrf', 'step' => 'review'];
$checkout->form($request, new Response());
$manualResponse = $checkout->submit($request->withParsedBody($manualBody), new Response());
check(
    $manualResponse->getStatusCode() === 200 &&
        str_contains((string) $manualResponse->getBody(), 'Place order'),
    'Manual address review failed',
);
check(
    !str_contains((string) $manualResponse->getBody(), 'demo'),
    'Review still shows demo wording',
);
$manualConfirm = [
    'csrf' => 'manual-csrf',
    'step' => 'confirm',
    'token' => $_SESSION['checkout']['token'],
];
check(
    $checkout->submit($request->withParsedBody($manualConfirm), new Response())->getStatusCode() ===
        303,
    'Manual address order failed',
);

// Both carts can show the last copy, but only one order should go through.
$lastGame = $savedGame;
$lastGame['stock'] = 1;
\App\Model\GameModel::save($db, 2, $lastGame);
$profile->changeCart((int) $buyer['id'], 2, 1);
$profile->changeCart((int) $other['id'], 2, 1);
$buyerQuote = $orders->quote((int) $buyer['id'], $valid);
$otherQuote = $orders->quote((int) $other['id'], $valid);
check(
    \App\Model\Catalog::games()[2]['stock'] === 1,
    'Cart/review reduced stock before confirmation',
);
$lastToken = bin2hex(random_bytes(32));
$lastOrder = $orders->place((int) $buyer['id'], $data, $lastToken, $buyerQuote['fingerprint']);
check(\App\Model\Catalog::games()[2]['stock'] === 0, 'Last copy was not deducted');
rejects(
    fn() => $orders->place(
        (int) $other['id'],
        $data,
        bin2hex(random_bytes(32)),
        $otherQuote['fingerprint'],
    ),
    'checkout_stock',
);
check(
    $orders->place((int) $buyer['id'], $data, $lastToken, $buyerQuote['fingerprint']) ===
        $lastOrder && \App\Model\Catalog::games()[2]['stock'] === 0,
    'Repeat confirmation deducted last copy twice',
);
check($profile->cart((int) $other['id'])[2] === 1, 'Losing customer cart was cleared');
check(
    str_contains(
        (string) $pages->game($request, new Response(), ['id' => 2])->getBody(),
        'disabled',
    ),
    'Sold-out game remains purchasable',
);

$brevoConfig = require __DIR__ . '/../config.example.php';
$brevoConfig['mail']['transport'] = 'brevo';
$brevoMailer = new class ($brevoConfig) extends \App\Service\AccountMailer {
    public array $payloads = [];
    public function ready(): bool
    {
        return true;
    }
    protected function brevoRequest(array $payload): bool
    {
        $this->payloads[] = $payload;
        return true;
    }
};
foreach (['en', 'fr'] as $locale) {
    foreach (['verify', 'reset'] as $purpose) {
        check(
            $brevoMailer->send('recipient@example.test', $purpose, 'synthetic-token', $locale),
            'Brevo account send failed',
        );
        $payload = end($brevoMailer->payloads);
        check(
            $payload['templateId'] === $brevoConfig['mail']['templates'][$purpose][$locale] &&
                str_contains($payload['params']['action_url'], 'synthetic-token&lang=' . $locale),
            'Wrong account template or link',
        );
    }
    $order['details']['language'] = $locale;
    foreach ([false, true] as $isAdmin) {
        $params = \App\Service\OrderNotifier::parameters($order, $isAdmin, $brevoConfig['app_url']);
        $kind = $isAdmin ? 'order_admin' : 'order_customer';
        check(
            $brevoMailer->template('recipient@example.test', $kind, $locale, $params),
            'Brevo order template failed',
        );
        $payload = end($brevoMailer->payloads);
        check(
            $payload['templateId'] === $brevoConfig['mail']['templates'][$kind][$locale],
            'Wrong order template',
        );
        check(
            array_intersect_key($params, $card) === [] &&
                ($isAdmin
                    ? !isset($params['total']) && !isset($params['items'][0]['unit_price'])
                    : isset($params['total'], $params['items'][0]['unit_price'])),
            'Check which payment and price fields each order email receives',
        );
    }
}
check(
    !$brevoMailer->template('recipient@example.test', 'unknown', 'en', []),
    'Unknown template allowed',
);

$google = new class ('unused') extends \App\Service\Places {
    public array $response = [];
    protected function request(string $path, ?array $body, string $fields): array
    {
        return $this->response;
    }
};
$google->response = [
    'suggestions' => [
        [
            'placePrediction' => [
                'placeId' => 'synthetic-id',
                'text' => ['text' => '123 Test Street'],
            ],
        ],
    ],
];
check(
    $google->search('123 Test', 'session') === [
        ['id' => 'synthetic-id', 'label' => '123 Test Street'],
    ],
    'Google prediction mapping failed',
);
$components = [];
foreach (
    [
        'street_number' => '123',
        'route' => 'Test Street',
        'locality' => 'Montréal',
        'administrative_area_level_1' => 'QC',
        'postal_code' => 'H2X 1Y4',
        'country' => 'CA',
    ]
    as $type => $value
) {
    $components[] = ['types' => [$type], 'longText' => $value, 'shortText' => $value];
}
$google->response = ['id' => 'synthetic-id', 'addressComponents' => $components];
$mapped = $google->address('synthetic-id', 'session');
check(
    $mapped['address'] === '123 Test Street' &&
        $mapped['province'] === 'QC' &&
        $mapped['country'] === 'CA',
    'Google address mapping failed',
);
array_shift($google->response['addressComponents']);
rejects(fn() => $google->address('synthetic-id', 'session'), 'checkout_address_invalid');

// Load all the routes together to catch duplicate paths and problems with the ID patterns.
$routeSource = file_get_contents(__DIR__ . '/../public/index.php');
preg_match_all(
    '/\$app->(get|post)\(\x27([^\x27]+)\x27/',
    $routeSource,
    $routeMatches,
    PREG_SET_ORDER,
);
$dispatcher = \FastRoute\simpleDispatcher(function ($collector) use ($routeMatches) {
    foreach ($routeMatches as $route) {
        $collector->addRoute(strtoupper($route[1]), $route[2], $route[2]);
    }
});
foreach (
    [
        ['GET', '/checkout'],
        ['POST', '/checkout'],
        ['GET', '/orders/' . $lastCode],
        ['GET', '/admin/orders/' . $lastCode],
        ['POST', '/admin/orders/' . $lastCode . '/tracking'],
        ['POST', '/checkout/address/select'],
    ]
    as [$method, $path]
) {
    check(
        $dispatcher->dispatch($method, $path)[0] === \FastRoute\Dispatcher::FOUND,
        'Checkout route not dispatchable: ' . $path,
    );
}
