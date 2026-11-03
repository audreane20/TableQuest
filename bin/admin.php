<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require __DIR__ . '/../vendor/autoload.php';
if (count($argv) !== 3 || !in_array($argv[1], ['grant', 'revoke'], true)) {
    fwrite(STDERR, "Usage: php bin/admin.php grant|revoke existing-account@example.com\n");
    exit(1);
}
$config = require __DIR__ . '/../config.example.php';
if (is_file(__DIR__ . '/../config.local.php')) {
    $config = array_replace($config, require __DIR__ . '/../config.local.php');
}
$db = \App\Model\Database::connect($config);
$q = $db->prepare('SELECT id FROM users WHERE email=?');
$q->execute([\App\Model\UserModel::email($argv[2])]);
$id = $q->fetchColumn();
if (!$id) {
    fwrite(STDERR, "Account not found. Register an account first.\n");
    exit(1);
}
if ($argv[1] === 'revoke') {
    $db->prepare('DELETE FROM admin_users WHERE user_id=?')->execute([$id]);
} else {
    $q = $db->prepare('SELECT user_id FROM admin_users WHERE user_id=?');
    $q->execute([$id]);
    if (!$q->fetchColumn()) {
        $db->prepare('INSERT INTO admin_users (user_id) VALUES (?)')->execute([$id]);
    }
}
echo 'Admin access ' . ($argv[1] === 'grant' ? 'granted' : 'revoked') . ".\n";
