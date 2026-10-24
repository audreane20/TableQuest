<?php
declare(strict_types=1);

(static function (): void {
    $base = rtrim(
        str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')),
        '/.'
    );

    if (PHP_SAPI === 'cli-server') {
        $base = '';
    }

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $apiPath = $base . '/api';

    if ($path !== $apiPath && !str_starts_with($path, $apiPath . '/')) {
        return;
    }

    // Keep PHP's diagnostic output out of API responses.
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    $originalBufferLevel = ob_get_level();
    ob_start();

    $sent = false;

    $sendError = static function () use (
        &$sent,
        $originalBufferLevel
    ): void {
        if ($sent) {
            return;
        }

        $sent = true;

        // Discard partial output produced after this handler started.
        while (ob_get_level() > $originalBufferLevel) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store');
        }

        echo '{"status":500,"error":"Internal Server Error"}';
    };

    set_exception_handler(
        static function (\Throwable $exception) use ($sendError): void {
            error_log((string) $exception);
            $sendError();
        }
    );

    register_shutdown_function(
        static function () use ($sendError): void {
            $error = error_get_last();

            if (
                $error !== null
                && in_array(
                    $error['type'],
                    [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR],
                    true
                )
            ) {
                error_log(
                    $error['message']
                    . ' in ' . $error['file']
                    . ':' . $error['line']
                );

                $sendError();
            }
        }
    );
})();