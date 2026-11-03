<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

// Run this migration explicitly after backing up the database and pausing writes.
final class GameSchema
{
    public const COLUMNS = [
        'name' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'price' => 'INTEGER NOT NULL DEFAULT 0',
        'stock' => 'INTEGER NOT NULL DEFAULT 0',
        'genre' => "VARCHAR(64) NOT NULL DEFAULT 'family'",
        'players' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'age' => 'INTEGER NOT NULL DEFAULT 0',
        'duration' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'publisher' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'languages' => "VARCHAR(150) NOT NULL DEFAULT ''",
        'image' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'description_en' => "TEXT NOT NULL DEFAULT ''",
        'description_fr' => "TEXT NOT NULL DEFAULT ''",
        'contents_en' => "TEXT NOT NULL DEFAULT ''",
        'contents_fr' => "TEXT NOT NULL DEFAULT ''",
    ];
    public static function columns(PDO $db): array
    {
        $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        return array_column(
            $db
                ->query($sqlite ? 'PRAGMA table_info(games)' : 'SHOW COLUMNS FROM games')
                ->fetchAll(PDO::FETCH_ASSOC),
            $sqlite ? 'name' : 'Field',
        );
    }
    public static function migrate(PDO $db): int
    {
        $columns = self::columns($db);
        $legacy = in_array('data', $columns, true);
        $rows = $legacy
            ? $db
                ->query('SELECT id,data,deleted FROM games ORDER BY id')
                ->fetchAll(PDO::FETCH_ASSOC)
            : [];
        $decoded = [];
        // Decode and validate the complete legacy snapshot before changing any schema.
        foreach ($rows as $row) {
            $game = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($game) || !isset($game['name']) || !is_string($game['name'])) {
                throw new RuntimeException('Invalid legacy game; migration stopped.');
            }
            if (
                array_diff(array_keys($game), [
                    ...array_keys(GameRepository::DEFAULTS),
                    'id',
                    'locations',
                    'deleted',
                    'color',
                    'symbol',
                ])
            ) {
                throw new RuntimeException(
                    'Unknown legacy game fields; preserve and map these before migration.',
                );
            }
            foreach ($game as $key => $value) {
                if (in_array($key, ['id', 'deleted'], true)) {
                    continue;
                }
                if ($key === 'locations') {
                    if (!is_array($value) || !array_is_list($value)) {
                        throw new RuntimeException('Invalid legacy locations.');
                    }
                    foreach ($value as $v) {
                        if (!is_int($v) || $v < 1) {
                            throw new RuntimeException('Invalid legacy location ID.');
                        }
                    }
                } elseif (in_array($key, ['price', 'stock', 'age'], true)) {
                    if (!is_int($value) || $value < 0) {
                        throw new RuntimeException('Invalid legacy number.');
                    }
                } elseif (!is_string($value)) {
                    throw new RuntimeException('Invalid legacy text.');
                }
            }
            $decoded[(int) $row['id']] = $game;
        }
        foreach (self::COLUMNS as $name => $definition) {
            if (!in_array($name, $columns, true)) {
                $db->exec("ALTER TABLE games ADD COLUMN `$name` $definition");
            }
        }
        $db->exec(
            'CREATE TABLE IF NOT EXISTS game_locations (game_id INTEGER NOT NULL,location_id INTEGER NOT NULL,PRIMARY KEY(game_id,location_id),FOREIGN KEY(game_id) REFERENCES games(id) ON DELETE CASCADE)',
        );
        if (!$legacy) {
            return 0;
        }
        $db->beginTransaction();
        try {
            foreach ($decoded as $id => $game) {
                GameRepository::save($db, $id, $game);
            }
            foreach ($decoded as $id => $game) {
                $query = $db->prepare('SELECT * FROM games WHERE id=?');
                $query->execute([$id]);
                $actual = GameRepository::hydrate($db, $query->fetch(PDO::FETCH_ASSOC));
                foreach (array_replace(GameRepository::DEFAULTS, $game) as $key => $value) {
                    if (in_array($key, ['id', 'deleted', 'color', 'symbol'], true)) {
                        continue;
                    }
                    if ($key === 'locations') {
                        $expected = array_values(array_unique($value));
                        sort($expected);
                        if ($actual[$key] !== $expected) {
                            throw new RuntimeException('Location verification failed.');
                        }
                    } elseif ((string) ($actual[$key] ?? '') !== (string) $value) {
                        throw new RuntimeException('Game verification failed for ' . $key);
                    }
                }
            }
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        // IDs and the table itself remain intact, preserving cart and order references.
        $db->exec('ALTER TABLE games DROP COLUMN data');
        return count($decoded);
    }
}
