<?php
// Router for: php -S 127.0.0.1:8085 -t public public/router.php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = realpath(__DIR__ . $path);
// Let PHP serve files like images and CSS directly. Slim handles the other URLs.
if (
    $path !== '/' &&
    $file &&
    str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) &&
    is_file($file)
) {
    return false;
}
require __DIR__ . '/index.php';
