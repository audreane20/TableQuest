<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
use App\Model\Database;
use App\Model\ReservationModel;
use App\Controller\PageController;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;
use Twig\TwigFunction;
date_default_timezone_set('America/Toronto');
// Use the system temp folder so the tests can start sessions outside Wampoon.
if (PHP_SAPI === 'cli' && session_status() === PHP_SESSION_NONE) {
    session_save_path(sys_get_temp_dir());
}
$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
}
function rejects(callable $action, string $key): void
{
    try {
        $action();
    } catch (InvalidArgumentException $e) {
        check($e->getMessage() === $key, 'Unexpected error');
        return;
    }
    throw new RuntimeException('Expected ' . $key);
}
$db = Database::connect(['dsn' => 'sqlite::memory:', 'db_user' => null, 'db_password' => null]);
$model = new ReservationModel($db);
$data = [
    'location_id' => 1,
    'seating' => 'outdoor',
    'seating_preference' => 'quiet',
    'date' => date('Y-m-d', strtotime('+1 day')),
    'time' => '18:00',
    'guests' => '4',
    'name' => 'Test Guest',
    'email' => 'guest@example.com',
    'phone' => '+1 (514) 555-0134',
    'requests' => 'Test request',
];
check(str_starts_with($model->book($data, 'owner-a'), 'TQ-'), 'Confirmation missing');
$model->book($data, 'owner-b');
rejects(fn() => $model->book($data, 'owner-c'), 'fully_booked');
check(count($model->history('owner-a')) === 1, 'Owner isolation failed');
check(
    !str_contains($model->history('owner-a')[0]['requests'], 'Seating preference:'),
    'Outdoor seating preference must not be saved',
);
check(
    $model->history('owner-a')[0]['phone'] === '+1 (514) 555-0134',
    'Reservation phone not saved',
);
$id = (int) $model->history('owner-a')[0]['id'];
$model->cancel($id, 'owner-b');
check(
    count($model->available(1, 'outdoor', $data['date'], '18:00')) === 0,
    'Other owner cancelled',
);
$model->cancel($id, 'owner-a');
check(
    count($model->available(1, 'outdoor', $data['date'], '18:00')) === 1,
    'Capacity not released',
);
check($model->history('owner-a')[0]['status'] === 'Cancelled', 'History lost');
$model->book($data, 'owner-c');
check((int) $db->query('SELECT COUNT(*) FROM reservations')->fetchColumn() === 3, 'Orphan row');
foreach (
    [
        ['guests' => '7'],
        ['guests' => '2.5'],
        ['date' => '2026-02-30'],
        ['date' => date('Y-m-d', strtotime('-1 day'))],
        ['date' => date('Y-m-d', strtotime('+91 days'))],
        ['time' => '18:30'],
        ['email' => 'invalid'],
        ['phone' => 'abc'],
        ['location_id' => 3],
        ['name' => ' '],
        ['seating' => 'roof'],
        ['seating_preference' => 'roof'],
    ]
    as $invalid
) {
    rejects(fn() => $model->book(array_replace($data, $invalid), 'test'), 'invalid_booking');
}
$model->book(array_replace($data, ['time' => '20:00']), 'owner-a');
check(
    count($model->available(1, 'outdoor', $data['date'], '20:00')) === 1,
    'Separate slots collide',
);
$model->book(array_replace($data, ['seating' => 'indoor']), 'owner-a');
check(
    (int) $db
        ->query(
            "SELECT COUNT(*) FROM reservations WHERE seating='indoor' AND requests LIKE 'Seating preference: quiet%'",
        )
        ->fetchColumn() === 1,
    'Indoor seating preference not saved',
);
check(
    count($model->available(1, 'indoor', $data['date'], '18:00')) === 4,
    'Indoor capacity failed',
);
// Let another customer take the table between checking availability and saving.
$db->exec(
    "CREATE TRIGGER test_race
     BEFORE INSERT ON reservation_slots
     WHEN NEW.table_number=1 AND NEW.booking_time='12:00'
     BEGIN
         INSERT INTO reservation_slots (
             location_id, table_number, seating,
             booking_date, booking_time, reservation_id
         ) VALUES (
             NEW.location_id, NEW.table_number, NEW.seating,
             NEW.booking_date, NEW.booking_time, NEW.reservation_id
         );
     END",
);
$model->book(array_replace($data, ['time' => '12:00']), 'race-owner');
check((int) $model->history('race-owner')[0]['table_number'] === 2, 'Conflict retry failed');
check(count($model->history('race-owner')) === 1, 'Conflict left orphan');
$db->exec('DROP TRIGGER test_race');
$beforeReservations = $db->query(
    'SELECT * FROM reservations ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

$beforeSlots = $db->query(
    'SELECT * FROM reservation_slots ORDER BY reservation_id'
)->fetchAll(PDO::FETCH_ASSOC);

$db->exec(
    "CREATE TRIGGER test_booking_failure
     BEFORE INSERT ON reservation_slots
     BEGIN
         SELECT RAISE(ABORT, 'synthetic database failure');
     END"
);

try {
    $model->book(
        array_replace($data, ['time' => '14:00']),
        'failure-owner'
    );

    throw new RuntimeException('Expected database failure');
} catch (\PDOException $e) {
    check(
        str_contains($e->getMessage(), 'synthetic database failure'),
        'Original database error was not preserved'
    );
} finally {
    $db->exec('DROP TRIGGER test_booking_failure');
}

check(
    !$db->inTransaction(),
    'Failed booking left a transaction open'
);

check(
    $db->query('SELECT * FROM reservations ORDER BY id')
        ->fetchAll(PDO::FETCH_ASSOC) === $beforeReservations,
    'Failed booking changed reservations'
);

check(
    $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')
        ->fetchAll(PDO::FETCH_ASSOC) === $beforeSlots,
    'Failed booking changed table slots'
);
$_SESSION = ['csrf' => 'test-csrf', 'owner' => 'web-test', 'cart' => [], 'wishlist' => []];
$view = Twig::create(__DIR__ . '/../templates', ['cache' => false]);
$twig = $view->getEnvironment();
$en = require __DIR__ . '/../src/translations/en.php';
$fr = require __DIR__ . '/../src/translations/fr.php';
check(array_keys($en) === array_keys($fr), 'Translation keys differ');
$dictionary = $en;
$twig->addFunction(
    new TwigFunction('t', function ($key) use (&$dictionary) {
        return $dictionary[$key] ?? $key;
    }),
);
$twig->addFunction(new TwigFunction('url', fn($path = '/') => $path));
$twig->addFunction(new TwigFunction('money', fn($cents) => '$' . number_format($cents / 100, 2)));
$twig->addGlobal('lang', 'en');
$twig->addGlobal('csrf', 'test-csrf');
$twig->addGlobal('current_user', null);
$profile = new \App\Model\ProfileModel($db);
$testUser = (new \App\Model\UserModel($db))->register(
    'Store Test',
    'store@example.com',
    'Long store password1',
    'Long store password1',
);
$_SESSION['user_id'] = $testUser['id'];
$_SESSION['owner'] = $testUser['owner_token'];
$controller = new PageController($view, $model, '', $profile);
$factory = new ServerRequestFactory();
$act = function (string $action, array $data) use ($controller, $factory) {
    return $controller->action(
        $factory->createServerRequest('POST', '/actions/' . $action)->withParsedBody($data),
        new Response(),
        ['action' => $action],
    );
};
check($act('cart', ['id' => 1])->getStatusCode() === 403, 'Missing CSRF accepted');
check($act('cart', ['csrf' => ['bad']])->getStatusCode() === 400, 'Array accepted');
$act('cart', ['csrf' => 'test-csrf', 'id' => 1, 'quantity' => 2]);
check($profile->cart((int) $_SESSION['user_id'])[1] === 2, 'Cart failed');
$act('cart', ['csrf' => 'test-csrf', 'id' => 1, 'quantity' => 999]);
check($profile->cart((int) $_SESSION['user_id'])[1] === 2, 'Stock bypass');
$act('cart', ['csrf' => 'test-csrf', 'id' => 1, 'quantity' => -1]);
check($profile->cart((int) $_SESSION['user_id'])[1] === 2, 'Negative quantity');
$act('cart', ['csrf' => 'test-csrf', 'id' => 5, 'quantity' => 1]);
check(!isset($profile->cart((int) $_SESSION['user_id'])[5]), 'Out of stock');
$act('cart', ['csrf' => 'test-csrf', 'id' => 1, 'quantity' => 0]);
check(!isset($profile->cart((int) $_SESSION['user_id'])[1]), 'Removal failed');
$act('wishlist', ['csrf' => 'test-csrf', 'id' => 2]);
check(isset($profile->favorites((int) $_SESSION['user_id'])[2]), 'Wishlist failed');
$act('wishlist', ['csrf' => 'test-csrf', 'id' => 2]);
check(!isset($profile->favorites((int) $_SESSION['user_id'])[2]), 'Wishlist removal');
$request = $factory->createServerRequest('GET', '/');
foreach (['en', 'fr'] as $language) {
    $twig->addGlobal('lang', $language);
    $dictionary = $language === 'fr' ? $fr : $en;
    foreach (['home', 'shop', 'wishlist', 'cart', 'booking', 'history'] as $method) {
        check(
            $controller->$method($request, new Response())->getStatusCode() === 200,
            'Page: ' . $method,
        );
    }
    foreach (['locations', 'menus', 'about', 'faq', 'policies', 'contact'] as $page) {
        check(
            $controller->page($request, new Response(), ['page' => $page])->getStatusCode() === 200,
            'Page: ' . $page,
        );
    }
    $menuHtml = (string) $controller
        ->page($request, new Response(), ['page' => 'menus'])
        ->getBody();
    check(
        substr_count($menuHtml, 'class="signature-badge"') === 6,
        'Expected one signature item per menu category',
    );
    check(
        str_contains($menuHtml, 'brownie-sundae.webp') &&
            str_contains($menuHtml, 'apple-crisp.webp') &&
            str_contains($menuHtml, 'lemon-cheesecake.webp') &&
            str_contains($menuHtml, 'strawberry-shortcake.webp'),
        'Four dessert photos missing from menu',
    );
    check(
        $controller->game($request, new Response(), ['id' => 1])->getStatusCode() === 200,
        'Game detail',
    );
}
check(
    $controller->game($request, new Response(), ['id' => 999])->getStatusCode() === 404,
    'Missing game status',
);
$filtered = (string) $controller
    ->shop($request->withQueryParams(['q' => 'Azul', 'location' => '1']), new Response())
    ->getBody();
check(
    str_contains($filtered, '<h3>Azul</h3>') && !str_contains($filtered, '<h3>Catan</h3>'),
    'Filters failed',
);
$escaped = (string) $controller
    ->shop($request->withQueryParams(['q' => '<script>alert(1)</script>']), new Response())
    ->getBody();
check(!str_contains($escaped, '<script>alert(1)</script>'), 'Script not escaped');
check(
    $controller
        ->availability(
            $request->withQueryParams([
                'location' => '3',
                'seating' => 'outdoor',
                'date' => $data['date'],
                'time' => '18:00',
            ]),
            new Response(),
        )
        ->getStatusCode() === 422,
    'Invalid availability',
);
require __DIR__ . '/auth.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/migration.php';
require __DIR__ . '/checkout.php';
require __DIR__ . '/database-transfer.php';
require __DIR__ . '/contact.php';
require __DIR__ . '/checkout-holds.php';
require __DIR__ . '/weather.php';
echo "Passed $checks checks: bookings, accounts, passwords, throttling, session rotation, ownership, cancellation, CSRF, stock, cart, wishlist, templates, filters, escaping and translations.\n";
