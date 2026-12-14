<?php
declare(strict_types=1);

if (is_file(__DIR__ . '/../var/maintenance.flag')) {
    http_response_code(503);
    header('Retry-After: 60');
    echo 'TableQuest is updating. Please try again shortly.';
    exit();
}

use App\Controller\PageController;
use App\Controller\AuthController;
use App\Model\UserModel;
use App\Model\ProfileModel;
use App\Model\AccountTokenModel;
use App\Service\AccountMailer;
use App\Controller\EmailController;
use App\Model\Database;
use App\Model\ReservationModel;
use Slim\Factory\AppFactory;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;
use Twig\TwigFunction;

require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config.example.php';
if (is_file(__DIR__ . '/../config.local.php')) {
    $local = require __DIR__ . '/../config.local.php';
    if (!is_array($local)) {
        throw new \RuntimeException('config.local.php must return an array');
    }
    $config = array_replace_recursive($config, $local);
}
date_default_timezone_set($config['timezone']);
// Test servers can select only these isolated databases; Apache uses normal configuration.
$fixture = null;
if (PHP_SAPI === 'cli-server' && ($fixture = getenv('TABLEQUEST_BUILD1_FIXTURE'))) {
    if (!in_array($fixture, ['populated', 'empty'], true)) {
        throw new \RuntimeException('Unknown fixture');
    }
    $fixturePath = __DIR__ . '/../var/build1/' . $fixture . '.sqlite';
    if (!is_file($fixturePath)) {
        throw new \RuntimeException('Run bin/build1-fixtures.php first');
    }
    $config['dsn'] = 'sqlite:' . $fixturePath;
    $config['db_user'] = $config['db_password'] = null;
    $config['mail']['transport'] = 'disabled';
}
// Use a project-local folder for PHP sessions.
$sessionDirectory = __DIR__ . '/../var/sessions';
if ($fixture) {
    $sessionDirectory = __DIR__ . '/../var/build1/sessions-' . $fixture;
}
if (
    !is_dir($sessionDirectory) &&
    !mkdir($sessionDirectory, 0700, true) &&
    !is_dir($sessionDirectory)
) {
    throw new \RuntimeException('Cannot create session directory');
}
session_save_path($sessionDirectory);
session_name($fixture ? 'tablequest-build1-' . $fixture : 'tablequest');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'use_strict_mode' => true,
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$_SESSION['owner'] ??= bin2hex(random_bytes(32));
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'fr'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}
$lang = $_SESSION['lang'] ?? 'en';
$translations = require __DIR__ . '/../src/translations/' . $lang . '.php';
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/.');
if (PHP_SAPI === 'cli-server') {
    $base = '';
}
$app = AppFactory::create();
$app->setBasePath($base);
$view = Twig::create(__DIR__ . '/../templates', ['cache' => false, 'strict_variables' => false]);
$twig = $view->getEnvironment();
$twig->addFunction(
    new TwigFunction('t', static fn(string $key): string => $translations[$key] ?? $key),
);
$twig->addFunction(new TwigFunction('url', static fn(string $path = '/'): string => $base . $path));
$twig->addFunction(
    new TwigFunction(
        'money',
        static fn(int $cents): string => $lang === 'fr'
            ? number_format($cents / 100, 2, ',', ' ') . ' $'
            : '$' . number_format($cents / 100, 2),
    ),
);
$twig->addGlobal('lang', $lang);
$twig->addGlobal('csrf', $_SESSION['csrf']);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$relativePath =
    $base !== '' && str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
$twig->addGlobal('current_path', $relativePath ?: '/');
$languageQuery = $_GET;
$languageQuery['lang'] = $lang === 'en' ? 'fr' : 'en';
$twig->addGlobal(
    'language_url',
    $base . ($relativePath ?: '/') . '?' . http_build_query($languageQuery),
);
$database = Database::connect($config);
\App\Model\Catalog::useDatabase($database);
$users = new UserModel($database);
$profile = new ProfileModel($database);
$currentUser = isset($_SESSION['user_id']) ? $users->find((int) $_SESSION['user_id']) : null;
if (
    isset($_SESSION['user_id']) &&
    (!$currentUser ||
        $currentUser['blocked'] ||
        (int) ($_SESSION['session_version'] ?? 0) !== (int) $currentUser['session_version'])
) {
    $savedLanguage = $_SESSION['lang'] ?? 'en';
    $_SESSION = [
        'lang' => $savedLanguage,
        'owner' => bin2hex(random_bytes(32)),
        'csrf' => bin2hex(random_bytes(32)),
    ];
    session_regenerate_id(true);
    $twig->addGlobal('csrf', $_SESSION['csrf']);
    $currentUser = null;
}
if ($currentUser) {
    $_SESSION['owner'] = $currentUser['owner_token'];
    if (isset($_SESSION['cart']) || isset($_SESSION['wishlist'])) {
        $profile->importLegacy(
            (int) $currentUser['id'],
            $_SESSION['cart'] ?? [],
            $_SESSION['wishlist'] ?? [],
        );
        unset($_SESSION['cart'], $_SESSION['wishlist']);
    }
}
$twig->addGlobal('current_user', $currentUser);
$reservationNotifier = new \App\Service\ReservationNotifier($database, new AccountMailer($config), $config);
$orders = new \App\Model\OrderModel($database);
$controller = new PageController($view, new ReservationModel($database), $base, $profile, $reservationNotifier, $orders);
$emailController = new EmailController(
    $controller,
    $users,
    new AccountTokenModel($database),
    new AccountMailer($config),
    $base,
);
$auth = new AuthController($controller, $users, $base, $profile, $emailController);
$admin = new \App\Controller\AdminController(
    $controller,
    $users,
    new \App\Model\AdminModel($database),
    $base,
    $reservationNotifier,
);
$app->get('/admin', [$admin, 'dashboard']);
$app->get('/admin/booking-options/{option:customers|times}', [$admin, 'bookingOptions']);
$app->post('/admin/reservations/cancel', [$admin, 'cancel']);
$app->get('/admin/{kind:games|reservations|customers}/{id:new|[0-9]+}', [$admin, 'edit']);
$app->post('/admin/{kind:games|reservations|customers}/{id:new|[0-9]+}', [$admin, 'save']);
$app->get('/{email_mode:forgot-password|reset-password|verify-email|resend-verification}', [
    $emailController,
    'form',
]);
$app->post('/{email_mode:forgot-password|reset-password|verify-email|resend-verification}', [
    $emailController,
    'submit',
]);
$app->get('/{mode:login|register}', [$auth, 'form']);
$app->post('/{mode:login|register|logout}', [$auth, 'submit']);
$app->get('/account', [$auth, 'account']);
$app->post('/account/profile', [$auth, 'updateProfile']);
$app->get('/', [$controller, 'home']);
$app->get('/shop', [$controller, 'shop']);
$app->get('/games/{id:[0-9]+}', [$controller, 'game']);
$app->get('/wishlist', [$controller, 'wishlist']);
$app->get('/cart', [$controller, 'cart']);
$app->get('/api/cart-stock', [$controller, 'cartStock']);
$checkout = new \App\Controller\CheckoutController(
    $controller,
    $orders,
    $base,
    new \App\Service\Places($config['google_places_key'] ?? ''),
    new \App\Service\OrderNotifier($database, new AccountMailer($config), $config),
    $users,
);
$app->get('/checkout', [$checkout, 'form']);
$app->post('/checkout', [$checkout, 'submit']);
$app->post('/checkout/address/{mode:search|select}', [$checkout, 'address']);
$app->get('/admin/orders', [$checkout, 'adminHistory']);
$app->get('/admin/orders/{code:TQ-[A-F0-9]{16}}', [$checkout, 'adminDetail']);
$app->post('/admin/orders/{code:TQ-[A-F0-9]{16}}/retry', [$checkout, 'retry']);
$app->post('/admin/orders/{code:TQ-[A-F0-9]{16}}/tracking', [$checkout, 'tracking']);
$app->get('/orders', [$checkout, 'history']);
$app->get('/orders/{code:TQ-[A-F0-9]{16}}', [$checkout, 'detail']);
$contact = new \App\Controller\ContactController(
    $controller,
    $database,
    new AccountMailer($config),
    $base,
);
$app->post('/contact', [$contact, 'submit']);
$app->get('/book', [$controller, 'booking']);
$app->get('/reservations', [$controller, 'history']);
$app->get('/api/availability', [$controller, 'availability']);
$weather = new \App\Controller\WeatherController(new \App\Service\Weather());
$app->get('/api/weather', [$weather, 'forecast']);
$app->post('/actions/{action}', [$controller, 'action']);
$gameApi = new \App\Controller\GameApiController($database);
// Lab 7 collection and editing endpoints.
$catalogApi = new \App\Controller\CatalogApiController($database, $currentUser);

$app->get('/api/v1/locations/{id:[0-9]+}/games', [$catalogApi, 'locationGames']);
$members = new \App\Controller\MemberApiController($database, $currentUser, $reservationNotifier);
$app->get('/api/v1/session', [$members, 'handle']);
$app->map(['GET', 'PUT'], '/api/v1/{resource:cart}', [$members, 'handle']);
$app->map(['GET', 'POST'], '/api/v1/{resource:reservations|orders}', [$members, 'handle']);
$app->map(['GET', 'PUT', 'DELETE'], '/api/v1/{resource:reservations}/{id:[0-9]+}', [$members, 'handle']);
$app->post('/api/v1/{resource:orders}/{mode:quote}', [$members, 'handle']);
$app->get('/api/v1/{resource:orders}/{id:TQ-[A-F0-9]+}', [$members, 'handle']);
$app->get('/api/v1/client-session', [$catalogApi, 'session']);

$app->get('/api/v1/{resource:games|locations}', [$catalogApi, 'index']);

$app->map(['PUT', 'PATCH'], '/api/v1/{resource:games|locations}/{id:[0-9]+}', [
    $catalogApi,
    'update',
]);
$app->post('/api/v1/{resource:games|locations}', [$catalogApi, 'update']);
$app->get('/api/v1/games/{id:[0-9]+}/editor', [$catalogApi, 'editor']);
$app->post('/api/v1/games/{id:[0-9]+}/image', [$catalogApi, 'image']);
$app->delete('/api/v1/{resource:games|locations}/{id:[0-9]+}', [$catalogApi, 'delete']);
$app->get('/api/v1/{resource:locations}/{id:[0-9]+}', [$catalogApi, 'show']);
$outing = new \App\Controller\OutingController(new \App\Service\Weather());
$app->get('/api/v1/outing', [$outing, 'show']);
$app->get('/build1', function ($request, $response) use ($view) {
    return $view->render($response, 'build1.twig');
});
$app->get('/api/v1/games/{gameId:[0-9]+}', [$gameApi, 'show']);
// Serve the Lab 7 client from its dedicated project directory.
$app->get('/client', function ($request, $response) {
    $response->getBody()->write(file_get_contents(__DIR__ . '/../client/index.html'));

    return $response->withHeader('Content-Type', 'text/html; charset=UTF-8');
});

$app->get('/client/{file:app\.js|styles\.css}', function ($request, $response, array $args) {
    $file = $args['file'];

    $response->getBody()->write(file_get_contents(__DIR__ . '/../client/' . $file));

    $type =
        $file === 'app.js' ? 'application/javascript; charset=UTF-8' : 'text/css; charset=UTF-8';

    return $response->withHeader('Content-Type', $type);
});
$app->get('/{page}', [$controller, 'page']);
$app->add(TwigMiddleware::create($app, $view));
// Versioned controllers read a bounded body and decode its declared format themselves.
// Keep Slim parsing for the existing website forms only.
$app->add(function ($request, $handler) {
    if (str_contains($request->getUri()->getPath(), '/api/v1/')) {
        return $handler->handle($request);
    }
    return (new \Slim\Middleware\BodyParsingMiddleware())->process($request, $handler);
});
$app->addRoutingMiddleware();
$errors = $app->addErrorMiddleware((bool) $config['debug'], true, true);
$errors->setDefaultErrorHandler(function ($request, $exception) use ($app, $controller) {
    $status = $exception instanceof \Slim\Exception\HttpException ? $exception->getCode() : 500;
    $response = $app->getResponseFactory()->createResponse($status);
    if ($exception instanceof \Slim\Exception\HttpMethodNotAllowedException) {
        $response = $response->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
    }
    if (str_contains($request->getUri()->getPath(), '/api/v1/')) {
        $response->getBody()->write(
            json_encode([
                'error' => $status >= 500 ? 'Internal server error.' : 'Request failed.',
                'status' => $status,
            ]),
        );
        return $response->withHeader('Content-Type', 'application/json');
    }
    if ($status >= 500) {
        error_log((string) $exception);
    }
    return $controller->render($response, 'error', [
        'message' => $status === 404 ? 'not_found' : 'error',
    ]);
});
$app->add(function ($request, $handler) {
    return $handler
        ->handle($request)
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->withHeader('X-Frame-Options', 'DENY')
        ->withHeader('Cache-Control', 'no-store')
        ->withHeader(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
        );
});
// Allow the separate lab client to call the API.
$app->add(function ($request, $handler) use ($app) {
    $path = $request->getUri()->getPath();

    // Apply CORS only to the versioned API.
    if (strpos($path, '/api/v1/') === false) {
        return $handler->handle($request);
    }

    // Answer browser preflight requests before running the route.
    if ($request->getMethod() === 'OPTIONS') {
        $response = $app->getResponseFactory()->createResponse(200);
    } else {
        $response = $handler->handle($request);
    }

    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
        ->withHeader(
            'Access-Control-Allow-Headers',
            'Content-Type, Accept, Authorization, X-CSRF-Token',
        );
});

$app->add(new \App\Middleware\ApiPolicy());
$app->run();
