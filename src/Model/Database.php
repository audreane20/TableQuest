<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class Database
{
    public static function connect(array $config): PDO
    {
        $pdo = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec(
                self::sqliteSchema(
                    file_get_contents(__DIR__ . '/../../db/tablequest-phpmyadmin.sql'),
                ),
            );
        }
        if (in_array('data', GameSchema::columns($pdo), true)) {
            throw new \RuntimeException(
                'Run the backed-up game-column migration before using this version.',
            );
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS game_locations (game_id INTEGER NOT NULL,location_id INTEGER NOT NULL,PRIMARY KEY(game_id,location_id),FOREIGN KEY(game_id) REFERENCES games(id) ON DELETE CASCADE)',
        );
        self::ensurePhoneColumns($pdo);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $schema = file_get_contents(__DIR__ . '/../../db/tablequest-phpmyadmin.sql');
            if ($schema === false) {
                throw new \RuntimeException('Could not read db/tablequest-phpmyadmin.sql.');
            }
            $pdo->exec(self::mysqlCheckoutSchema($schema));
        }
        PayloadSchema::requireNormalized($pdo);
        $locationColumns = $pdo->query(
            $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'PRAGMA table_info(locations)'
                : 'SHOW COLUMNS FROM locations'
        )->fetchAll(PDO::FETCH_ASSOC);

        $locationColumnNames = array_column(
            $locationColumns,
            $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'name'
                : 'Field'
        );

        foreach (['latitude', 'longitude'] as $column) {
            if (!in_array($column, $locationColumnNames, true)) {
                $pdo->exec("ALTER TABLE locations ADD COLUMN `$column` DECIMAL(10,7) NULL");
            }
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS genres (code VARCHAR(64) PRIMARY KEY, name_en VARCHAR(80) NOT NULL, name_fr VARCHAR(80) NOT NULL)',
        );
        $insertGenre = $pdo->prepare(
            ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'INSERT IGNORE'
                : 'INSERT OR IGNORE') . ' INTO genres (code,name_en,name_fr) VALUES (?,?,?)',
        );
        foreach (
            [
                ['strategy', 'Strategy', 'Stratégie'],
                ['family', 'Family', 'Famille'],
                ['party', 'Party', 'Ambiance'],
            ]
            as $genre
        ) {
            $insertGenre->execute($genre);
        }
        $userColumns = $pdo
            ->query(
                $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'PRAGMA table_info(users)'
                    : 'SHOW COLUMNS FROM users',
            )
            ->fetchAll(PDO::FETCH_ASSOC);
        if (
            !in_array(
                'blocked',
                array_column(
                    $userColumns,
                    $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'name' : 'Field',
                ),
                true,
            )
        ) {
            $pdo->exec('ALTER TABLE users ADD COLUMN blocked INTEGER NOT NULL DEFAULT 0');
        }
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $columns = $pdo
            ->query($sqlite ? 'PRAGMA table_info(orders)' : 'SHOW COLUMNS FROM orders')
            ->fetchAll(PDO::FETCH_ASSOC);
        $names = array_column($columns, $sqlite ? 'name' : 'Field');
        foreach (
            [
                'tracking' => "VARCHAR(100) NOT NULL DEFAULT ''",
                'updated_at' => "VARCHAR(19) NOT NULL DEFAULT ''",
                'gst' => 'INTEGER NOT NULL DEFAULT 0',
                'qst' => 'INTEGER NOT NULL DEFAULT 0',
                ...array_combine(
                    array_map(static fn($field) => 'contact_' . $field, array_keys(PayloadSchema::ORDER)),
                    array_values(PayloadSchema::ORDER),
                ),
            ]
            as $name => $definition
        ) {
            if (!in_array($name, $names, true)) {
                $pdo->exec('ALTER TABLE orders ADD COLUMN ' . $name . ' ' . $definition);
            }
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS checkout_holds (user_id INTEGER NOT NULL, game_id INTEGER NOT NULL, quantity INTEGER NOT NULL, expires_at INTEGER NOT NULL, PRIMARY KEY (user_id,game_id))',
        );
        return $pdo;
    }

    private static function ensurePhoneColumns(PDO $pdo): void
    {
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        foreach (['users', 'reservations'] as $table) {
            if ($sqlite) {
                $columns = $pdo
                    ->query('PRAGMA table_info(' . $table . ')')
                    ->fetchAll(PDO::FETCH_ASSOC);
                $exists = in_array('phone', array_column($columns, 'name'), true);
            } else {
                $exists = (bool) $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'phone'")->fetch();
            }
            if (!$exists) {
                $pdo->exec(
                    'ALTER TABLE ' . $table . " ADD COLUMN phone VARCHAR(30) NOT NULL DEFAULT ''",
                );
            }
        }
    }

    // Start at locations so we skip the demo database name and keep the configured connection.
    public static function mysqlCheckoutSchema(string $sql): string
    {
        $start = '/^[ \t]*CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?locations`?\s*\(/im';
        if (!preg_match($start, $sql, $match, PREG_OFFSET_CAPTURE)) {
            throw new \RuntimeException('Missing locations table definition in db/tablequest-phpmyadmin.sql.');
        }
        return substr($sql, $match[0][1]);
    }

    // The local tests use the same table definitions with a few changes for SQLite.
    public static function sqliteSchema(string $sql): string
    {
        $sql = preg_replace('/^\s*(?:CREATE DATABASE\b[^;]*|USE\s+\w+)\s*;\s*$/mi', '', $sql);
        $sql = str_replace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
        $sql = preg_replace('/\)\s*ENGINE=InnoDB\s*;/i', ');', $sql);
        // MySQL declares indexes inside CREATE TABLE; SQLite requires separate statements.
        return preg_replace_callback(
            '/CREATE TABLE IF NOT EXISTS (\w+)\s*\((.*?)\);/si',
            static function (array $table): string {
                $indexes = [];
                $columns = preg_replace_callback(
                    '/,\s*INDEX\s+(\w+)\s*\(([^)]+)\)/i',
                    static function (array $index) use (&$indexes, $table): string {
                        $indexes[] =
                            'CREATE INDEX IF NOT EXISTS ' .
                            $index[1] .
                            ' ON ' .
                            $table[1] .
                            ' (' .
                            $index[2] .
                            ');';
                        return '';
                    },
                    $table[2],
                );
                return 'CREATE TABLE IF NOT EXISTS ' .
                    $table[1] .
                    ' (' .
                    $columns .
                    ");\n" .
                    implode("\n", $indexes);
            },
            $sql,
        );
    }
}
