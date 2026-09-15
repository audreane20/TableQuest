<?php
declare(strict_types=1);
namespace App\Model;
use PDO;

final class Database
{
    public static function connect(array $config): PDO
    {
        $pdo = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec(file_get_contents(__DIR__.'/../../db/schema.sql'));
            $pdo->exec(file_get_contents(__DIR__.'/../../db/auth.sql'));
            $pdo->exec(file_get_contents(__DIR__.'/../../db/profile.sql'));
        }
        return $pdo;
    }
}
