<?php
declare(strict_types=1);

// Use the same PHP settings for the test server and workers, including Wampoon's extension folder.
function testPhpCommand(string ...$arguments): array
{
    $command = [PHP_BINARY];
    $ini = php_ini_loaded_file();
    if ($ini !== false) {
        array_push($command, '-c', $ini);
    }

    return [
        ...$command,
        '-d', 'extension_dir=' . ini_get('extension_dir'),
        '-d', 'browscap=',
        ...$arguments,
    ];
}
