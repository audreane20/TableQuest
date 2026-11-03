<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

// Reads and saves games, including their available locations.
final class GameRepository
{
    public const DEFAULTS = [
        'name' => '',
        'price' => 0,
        'stock' => 0,
        'genre' => 'family',
        'players' => '2–4',
        'age' => 8,
        'duration' => '30',
        'publisher' => '',
        'languages' => 'EN / FR',
        'image' => '',
        'description_en' => '',
        'description_fr' => '',
        'contents_en' => '',
        'contents_fr' => '',
    ];
    // Use the ID so a game keeps the same decoration when the page refreshes.
    public static function decorate(array $game): array
    {
        $hash = hash('sha256', 'TableQuest game decoration:' . ($game['id'] ?? 0));
        $colors = ['sage', 'plum', 'ochre', 'rust'];
        $symbols = ['✦', '⬡', '☾', '↗'];
        $game['color'] = $colors[hexdec($hash[0]) % count($colors)];
        $game['symbol'] = $symbols[hexdec($hash[1]) % count($symbols)];
        return $game;
    }
    public static function hydrate(PDO $db, array $row): array
    {
        foreach (['id', 'price', 'stock', 'age', 'deleted'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        $query = $db->prepare(
            'SELECT location_id FROM game_locations WHERE game_id=? ORDER BY location_id',
        );
        $query->execute([$row['id']]);
        $row['locations'] = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
        if (($row['image'] ?? '') === '') {
            unset($row['image']);
        }
        return self::decorate($row);
    }
    // Load location links once instead of running another query for every game.
    public static function all(PDO $db, bool $includeDeleted = false): array
    {
        $games = [];
        $memberships = [];
        foreach (
            $db->query('SELECT game_id,location_id FROM game_locations ORDER BY location_id')
            as $link
        ) {
            $memberships[(int) $link['game_id']][] = (int) $link['location_id'];
        }
        foreach (
            $db->query(
                'SELECT * FROM games' .
                    ($includeDeleted ? '' : ' WHERE deleted=0') .
                    ' ORDER BY id',
            )
            as $row
        ) {
            foreach (['id', 'price', 'stock', 'age', 'deleted'] as $key) {
                $row[$key] = (int) $row[$key];
            }
            $row['locations'] = $memberships[$row['id']] ?? [];
            if ($row['image'] === '') {
                unset($row['image']);
            }
            $games[$row['id']] = self::decorate($row);
        }
        return $games;
    }
    public static function find(PDO $db, int $id, bool $lock = false): ?array
    {
        $query = $db->prepare(
            'SELECT * FROM games WHERE id=? AND deleted=0' .
                ($lock && $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? ' FOR UPDATE'
                    : ''),
        );
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydrate($db, $row) : null;
    }
    // Save the game and its locations together, or roll back both on failure.
    public static function save(PDO $db, ?int $id, array $game, bool $insertWithId = false): int
    {
        $startedTransaction = !$db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $values = array_replace(self::DEFAULTS, array_intersect_key($game, self::DEFAULTS));
            $fields = array_keys($values);
            if ($id !== null && !$insertWithId) {
                $sql =
                    'UPDATE games SET ' .
                    implode(',', array_map(fn($key) => "`$key`=?", $fields)) .
                    ' WHERE id=?';
                $db->prepare($sql)->execute([...array_values($values), $id]);
            } else {
                if ($id !== null) {
                    $values = ['id' => $id] + $values;
                    $fields = array_keys($values);
                }
                $sql =
                    'INSERT INTO games (`' .
                    implode('`,`', $fields) .
                    '`) VALUES (' .
                    implode(',', array_fill(0, count($fields), '?')) .
                    ')';
                $db->prepare($sql)->execute(array_values($values));
                $id = $id ?? (int) $db->lastInsertId();
            }
            $db->prepare('DELETE FROM game_locations WHERE game_id=?')->execute([$id]);
            $insert = $db->prepare('INSERT INTO game_locations (game_id,location_id) VALUES (?,?)');
            $locations = array_values(array_unique(array_map('intval', $game['locations'] ?? [])));
            sort($locations);
            foreach ($locations as $location) {
                $insert->execute([$id, $location]);
            }
            if ($startedTransaction) {
                $db->commit();
            }
            return $id;
        } catch (\Throwable $error) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
