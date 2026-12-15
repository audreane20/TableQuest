<?php
declare(strict_types=1);

// Child processes need the same PHP configuration even on portable Wampoon installs.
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
