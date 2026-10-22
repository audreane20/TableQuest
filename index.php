<?php
declare(strict_types=1);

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

require __DIR__.'/../vendor/autoload.php';
$config = require __DIR__.'/../config.example.php';
if (is_file(__DIR__.'/../config.local.php')) $config = array_replace_recursive($config, require __DIR__.'/../config.local.php');
date_default_timezone_set($config['timezone']);
// Test servers can select only these isolated databases; Apache uses normal configuration.
$fixture = null;
if (PHP_SAPI === 'cli-server' && ($fixture = getenv('TABLEQUEST_BUILD1_FIXTURE'))) {
    if (!in_array($fixture, ['populated','empty'], true)) throw new \RuntimeException('Unknown fixture');
    $fixturePath = __DIR__.'/../var/build1/'.$fixture.'.sqlite';
    if (!is_file($fixturePath)) throw new \RuntimeException('Run bin/build1-fixtures.php first');
    $config['dsn'] = 'sqlite:'.$fixturePath;
    $config['db_user'] = $config['db_password'] = null;
    $config['mail']['transport'] = 'disabled';
}
// Use a project-local folder for PHP sessions.
$sessionDirectory = __DIR__ . '/../var/sessions';
if ($fixture) $sessionDirectory = __DIR__.'/../var/build1/sessions-'.$fixture;
if (
    !is_dir($sessionDirectory)
    && !mkdir($sessionDirectory, 0700, true)
    && !is_dir($sessionDirectory)
) {
    throw new \RuntimeException('Cannot create session directory');
}
session_save_path($sessionDirectory);
session_name($fixture ? 'tablequest-build1-'.$fixture : 'tablequest');
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','use_strict_mode'=>true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$_SESSION['owner'] ??= bin2hex(random_bytes(32));
if (isset($_GET['lang']) && in_array($_GET['lang'],['en','fr'],true)) $_SESSION['lang'] = $_GET['lang'];
$lang = $_SESSION['lang'] ?? 'en';
$translations = require __DIR__.'/../src/translations/'.$lang.'.php';
$base = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/.');
if (PHP_SAPI === 'cli-server') $base = '';
$app = AppFactory::create();
$app->setBasePath($base);
$view = Twig::create(__DIR__.'/../templates',['cache'=>false,'strict_variables'=>false]);
$twig = $view->getEnvironment();
$twig->addFunction(new TwigFunction('t',static fn(string $key): string => $translations[$key] ?? $key));
$twig->addFunction(new TwigFunction('url',static fn(string $path='/'): string => $base.$path));
$twig->addFunction(new TwigFunction('money',static fn(int $cents): string => $lang === 'fr' ? number_format($cents/100,2,',',' ').' $' : '$'.number_format($cents/100,2)));
$twig->addGlobal('lang',$lang);
$twig->addGlobal('csrf',$_SESSION['csrf']);
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/';
$relativePath = $base !== '' && str_starts_with($path,$base) ? substr($path,strlen($base)) : $path;
$twig->addGlobal('current_path',$relativePath ?: '/');
$languageQuery = $_GET;
$languageQuery['lang'] = $lang === 'en' ? 'fr' : 'en';
$twig->addGlobal('language_url',$base.($relativePath ?: '/').'?'.http_build_query($languageQuery));
$database = Database::connect($config);
\App\Model\Catalog::useDatabase($database);
$users = new UserModel($database);
$profile = new ProfileModel($database);
$currentUser = isset($_SESSION['user_id']) ? $users->find((int)$_SESSION['user_id']) : null;
if (isset($_SESSION['user_id']) && (!$currentUser || $currentUser['blocked'] || (int)($_SESSION['session_version'] ?? 0) !== (int)$currentUser['session_version'])) {
    $savedLanguage = $_SESSION['lang'] ?? 'en';
    $_SESSION = ['lang'=>$savedLanguage,'owner'=>bin2hex(random_bytes(32)),'csrf'=>bin2hex(random_bytes(32))];
    session_regenerate_id(true);
    $twig->addGlobal('csrf',$_SESSION['csrf']);
    $currentUser = null;
}
if ($currentUser) {
    $_SESSION['owner'] = $currentUser['owner_token'];
    if (isset($_SESSION['cart']) || isset($_SESSION['wishlist'])) {
        $profile->importLegacy((int)$currentUser['id'],$_SESSION['cart'] ?? [],$_SESSION['wishlist'] ?? []);
        unset($_SESSION['cart'],$_SESSION['wishlist']);
    }
}
$twig->addGlobal('current_user',$currentUser);
$controller = new PageController($view,new ReservationModel($database),$base,$profile);
$emailController = new EmailController($controller,$users,new AccountTokenModel($database),new AccountMailer($config),$base);
$auth = new AuthController($controller,$users,$base,$profile,$emailController);
$admin = new \App\Controller\AdminController($controller,$users,new \App\Model\AdminModel($database),$base);
$app->get('/admin',[$admin,'dashboard']);
$app->get('/admin/booking-options/{option:customers|times}',[$admin,'bookingOptions']);
$app->post('/admin/reservations/cancel',[$admin,'cancel']);
$app->get('/admin/{kind:games|reservations|customers}/{id:new|[0-9]+}',[$admin,'edit']);
$app->post('/admin/{kind:games|reservations|customers}/{id:new|[0-9]+}',[$admin,'save']);
$app->get('/{email_mode:forgot-password|reset-password|verify-email|resend-verification}',[$emailController,'form']);
$app->post('/{email_mode:forgot-password|reset-password|verify-email|resend-verification}',[$emailController,'submit']);
$app->get('/{mode:login|register}',[$auth,'form']);
$app->post('/{mode:login|register|logout}',[$auth,'submit']);
$app->get('/account',[$auth,'account']);
$app->post('/account/profile',[$auth,'updateProfile']);
$app->get('/',[$controller,'home']);
$app->get('/shop',[$controller,'shop']);
$app->get('/games/{id:[0-9]+}',[$controller,'game']);
$app->get('/wishlist',[$controller,'wishlist']);
$app->get('/cart',[$controller,'cart']);
$app->get('/api/cart-stock',[$controller,'cartStock']);
$checkout = new \App\Controller\CheckoutController($controller,new \App\Model\OrderModel($database),$base,new \App\Service\Places($config['google_places_key'] ?? ''),new \App\Service\OrderNotifier($database,new AccountMailer($config),$config),$users);
$app->get('/checkout',[$checkout,'form']);
$app->post('/checkout',[$checkout,'submit']);
$app->post('/checkout/address/{mode:search|select}',[$checkout,'address']);
$app->get('/admin/orders',[$checkout,'adminHistory']);
$app->get('/admin/orders/{code:TQ-[A-F0-9]{16}}',[$checkout,'adminDetail']);
$app->post('/admin/orders/{code:TQ-[A-F0-9]{16}}/retry',[$checkout,'retry']);
$app->post('/admin/orders/{code:TQ-[A-F0-9]{16}}/tracking',[$checkout,'tracking']);
$app->get('/orders',[$checkout,'history']);
$app->get('/orders/{code:TQ-[A-F0-9]{16}}',[$checkout,'detail']);
$contact = new \App\Controller\ContactController($controller,$database,new AccountMailer($config),$base);
$app->post('/contact',[$contact,'submit']);
$app->get('/book',[$controller,'booking']);
$app->get('/reservations',[$controller,'history']);
$app->get('/api/availability',[$controller,'availability']);
$weather = new \App\Controller\WeatherController(new \App\Service\Weather());
$app->get('/api/weather',[$weather,'forecast']);
$app->post('/actions/{action}',[$controller,'action']);
$gameApi = new \App\Controller\GameApiController($database);
$app->post('/api/v1/games', [$gameApi, 'create']);
$app->put(
    '/api/v1/games/{gameId:[0-9]+}',
    [$gameApi, 'update']
);
$app->get('/api/v1/games', [$gameApi, 'index']);
$app->get('/build1', function ($request, $response) use ($view) {
    return $view->render($response, 'build1.twig');
});
$app->get('/api/v1/games/{gameId:[0-9]+}', [$gameApi, 'show']);
$app->get('/{page}',[$controller,'page']);
$app->add(TwigMiddleware::create($app,$view));
$app->addRoutingMiddleware();
// The versioned API reads its raw JSON in each resource controller.
// Keep Slim's normal body parsing for the website routes.
$bodyParser = new \Slim\Middleware\BodyParsingMiddleware();

$app->add(function ($request, $handler) use ($bodyParser, $base) {
    $path = $request->getUri()->getPath();
    $prefix = $base . '/api/v1';

    $isApi = $path === $prefix
        || str_starts_with($path, $prefix . '/');

    if ($isApi) {
        return $handler->handle($request);
    }

    return $bodyParser->process($request, $handler);
});

// Shared JSON content negotiation for every versioned API resource.
$app->add(function ($request, $handler) use ($app, $base) {
    $path = $request->getUri()->getPath();
    $prefix = $base . '/api/v1';

    $isApi = $path === $prefix
        || str_starts_with($path, $prefix . '/');

    if (!$isApi) {
        return $handler->handle($request);
    }

    $status = null;
    $message = null;

    // Determine whether JSON is acceptable.
    $accept = $request->getHeaderLine('Accept');

    if (trim($accept) === '') {
        $accept = '*/*';
    }

    $bestSpecificity = -1;
    $jsonQuality = 0.0;

    foreach (explode(',', $accept) as $range) {
        $parts = array_map('trim', explode(';', $range));
        $mediaType = strtolower(array_shift($parts));

        $specificity = match ($mediaType) {
            'application/json' => 2,
            'application/*' => 1,
            '*/*' => 0,
            default => -1
        };

        if ($specificity < 0) {
            continue;
        }

        $quality = 1.0;

        foreach ($parts as $parameter) {
            if (preg_match('/^q\s*=\s*(.*)$/i', $parameter, $matches)) {
                $value = trim($matches[1]);

                $quality = preg_match(
                    '/^(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)$/',
                    $value
                ) ? (float) $value : 0.0;
            }
        }

        if ($specificity > $bestSpecificity) {
            $bestSpecificity = $specificity;
            $jsonQuality = $quality;
        } elseif ($specificity === $bestSpecificity) {
            $jsonQuality = max($jsonQuality, $quality);
        }
    }

    if ($jsonQuality <= 0) {
        $status = 406;
        $message = 'This API only provides application/json.';
    }

    // Requests containing resource data must send JSON.
    if (
        $status === null &&
        in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)
    ) {
        $contentType = $request->getHeaderLine('Content-Type');

        $mediaType = strtolower(
            trim(explode(';', $contentType)[0])
        );

        if ($mediaType !== 'application/json') {
            $status = 415;
            $message = 'Send the request body as application/json.';
        }
    }

    if ($status !== null) {
        $response = $app->getResponseFactory()->createResponse($status);

        $response->getBody()->write(json_encode([
            'status' => $status,
            'error' => $message
        ], JSON_THROW_ON_ERROR));

        return $response->withHeader(
            'Content-Type',
            'application/json'
        );
    }

    return $handler->handle($request);
});
$errors = $app->addErrorMiddleware((bool)$config['debug'],true,true);
$errors->setDefaultErrorHandler(
    function ($request, $exception) use ($app, $controller, $base) {
        $status = $exception instanceof \Slim\Exception\HttpException
            ? (int) $exception->getCode()
            : 500;

        if ($status >= 500) {
            error_log((string) $exception);
        }

        $path = $request->getUri()->getPath();
        $prefix = $base . '/api/v1';

        $isApi = $path === $prefix
            || str_starts_with($path, $prefix . '/');

        $response = $app->getResponseFactory()->createResponse($status);

        if ($exception instanceof \Slim\Exception\HttpMethodNotAllowedException) {
            $response = $response->withHeader(
                'Allow',
                implode(', ', $exception->getAllowedMethods())
            );
        }

        if ($isApi) {
            $message = match ($status) {
                400 => 'Bad Request',
                404 => 'Endpoint not found',
                405 => 'Method not allowed',
                406 => 'Not Acceptable',
                415 => 'Unsupported Media Type',
                422 => 'Validation Failed',
                default => $status >= 500
                    ? 'Internal Server Error'
                    : 'Request failed'
            };

            $response->getBody()->write(json_encode([
                'status' => $status,
                'error' => $message
            ], JSON_THROW_ON_ERROR));

            return $response->withHeader(
                'Content-Type',
                'application/json'
            );
        }

        return $controller->render(
            $response,
            'error',
            ['message' => $status === 404 ? 'not_found' : 'error']
        );
    }
);    $status = $exception instanceof \Slim\Exception\HttpException ? $exception->getCode() : 500;
    if ($status >= 500) error_log((string)$exception);
    return $controller->render($app->getResponseFactory()->createResponse($status),'error',['message'=>$status === 404 ? 'not_found' : 'error']);
$app->add(function ($request,$handler) {
    return $handler->handle($request)->withHeader('X-Content-Type-Options','nosniff')->withHeader('Referrer-Policy','strict-origin-when-cross-origin')->withHeader('X-Frame-Options','DENY')->withHeader('Cache-Control','no-store')->withHeader('Content-Security-Policy',"default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
});
$app->run();
