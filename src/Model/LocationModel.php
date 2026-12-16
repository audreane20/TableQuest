<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class LocationModel
{
    private static function readRow(array $row): array
    {
        // Read the separate columns when the location has already been migrated.
        $location = array_key_exists('data', $row)
            ? json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR)
            : $row;
        unset($location['deleted']);
        foreach (['patio', 'accessible'] as $field) {
            if (array_key_exists($field, $location)) {
                $location[$field] = (bool) $location[$field];
            }
        }
        foreach (['latitude', 'longitude'] as $field) {
            if (isset($location[$field])) {
                $location[$field] = (float) $location[$field];
            }
        }
        $location['id'] = (int) $row['id'];
        return $location;
    }

    private static function activeWhere(PDO $db): string
    {
        $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $columns = $db->query($sqlite ? 'PRAGMA table_info(locations)' : 'SHOW COLUMNS FROM locations')
            ->fetchAll(PDO::FETCH_ASSOC);
        return in_array('deleted', array_column($columns, $sqlite ? 'name' : 'Field'), true)
            ? 'deleted=0'
            : '1=1';
    }

    public static function all(PDO $db, bool $includeClosed = false): array
    {
        $locations = [];
        $where = $includeClosed ? '1=1' : self::activeWhere($db);
        $statement = $db->query('SELECT * FROM locations WHERE ' . $where . ' ORDER BY id');
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $locations[(int) $row['id']] = self::readRow($row);
            if ($includeClosed) {
                $locations[(int) $row['id']]['status'] = match ((int) ($row['deleted'] ?? 0)) {
                    1 => 'permanent',
                    2 => 'temporary',
                    default => 'open',
                };
            }
        }
        return $locations;
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT * FROM locations WHERE id=? AND ' . self::activeWhere($db));
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ? self::readRow($row) : null;
    }

    public static function save(PDO $db, ?int $id, array $location, bool $insertWithId = false): int
    {
        $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $columns = $db->query(
            $sqlite ? 'PRAGMA table_info(locations)' : 'SHOW COLUMNS FROM locations'
        )->fetchAll(PDO::FETCH_ASSOC);

        $names = array_column($columns, $sqlite ? 'name' : 'Field');

        // Older databases still keep the location details together as JSON.
        if (in_array('data', $names, true)) {
            $values = [
                'data' => json_encode(
                    $location,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
            ];
        } else {
            $values = [
                'name' => $location['name'],
                'area' => $location['area'],
                'address' => $location['address'],
                'color' => $location['color'] ?? 'sage',
                'patio' => (int) $location['patio'],
                'accessible' => (int) ($location['accessible'] ?? true),
                'latitude' => $location['latitude'] ?? null,
                'longitude' => $location['longitude'] ?? null,
            ];
        }

        $fields = array_keys($values);
        $parameters = array_values($values);

        if ($id === null || $insertWithId) {
            if ($insertWithId) {
                $fields[] = 'id';
                $parameters[] = $id;
            }
            $quoted = array_map(fn($field) => "`$field`", $fields);
            $placeholders = implode(',', array_fill(0, count($fields), '?'));

            $db->prepare(
                'INSERT INTO locations (' . implode(',', $quoted) .
                ",deleted) VALUES ($placeholders,0)"
            )->execute($parameters);

            return $id ?? (int) $db->lastInsertId();
        }

        $assignments = array_map(fn($field) => "`$field`=?", $fields);
        $parameters[] = $id;

        $db->prepare(
            'UPDATE locations SET ' . implode(',', $assignments) .
            ' WHERE id=? AND deleted=0'
        )->execute($parameters);

        return $id;
    }

    public static function remove(PDO $db, int $id): void
    {
        // Keep existing reservation references when a location leaves the catalogue.
        $db->prepare('UPDATE locations SET deleted=1 WHERE id=? AND deleted=0')->execute([$id]);
    }
}
