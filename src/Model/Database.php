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
            $pdo->exec(self::sqliteSchema(file_get_contents(__DIR__.'/../../db/tablequest-phpmyadmin.sql')));
        }
        self::ensurePhoneColumns($pdo);
        return $pdo;
    }

    private static function ensurePhoneColumns(PDO $pdo): void
    {
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        foreach (['users','reservations'] as $table) {
            if ($sqlite) {
                $columns = $pdo->query('PRAGMA table_info('.$table.')')->fetchAll(PDO::FETCH_ASSOC);
                $exists = in_array('phone', array_column($columns, 'name'), true);
            } else {
                $exists = (bool)$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'phone'")->fetch();
            }
            if (!$exists) $pdo->exec('ALTER TABLE '.$table." ADD COLUMN phone VARCHAR(30) NOT NULL DEFAULT ''");
        }
    }

    /** Adapt our canonical MySQL schema for local SQLite; not a general SQL converter. */
    public static function sqliteSchema(string $sql): string
    {
        $sql = preg_replace('/^\s*(?:CREATE DATABASE\b[^;]*|USE\s+\w+)\s*;\s*$/mi', '', $sql);
        $sql = str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
        $sql = preg_replace('/\)\s*ENGINE=InnoDB\s*;/i', ');', $sql);
        // MySQL declares indexes inside CREATE TABLE; SQLite requires separate statements.
        return preg_replace_callback('/CREATE TABLE IF NOT EXISTS (\w+)\s*\((.*?)\);/si', static function (array $table): string {
            $indexes = [];
            $columns = preg_replace_callback('/,\s*INDEX\s+(\w+)\s*\(([^)]+)\)/i', static function (array $index) use (&$indexes, $table): string {
                $indexes[] = 'CREATE INDEX IF NOT EXISTS '.$index[1].' ON '.$table[1].' ('.$index[2].');';
                return '';
            }, $table[2]);
            return 'CREATE TABLE IF NOT EXISTS '.$table[1].' ('.$columns.");\n".implode("\n", $indexes);
        }, $sql);
    }
}
