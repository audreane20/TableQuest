<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class LocationModel
{
    private static function readRow(array $row): array
    {
        // Older installations store location fields in individual columns.
        // Read those directly instead of requiring a JSON data column.
        $location = array_key_exists('data', $row)
            ? json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR)
            : $row;
        unset($location['deleted']);
        foreach (['patio', 'accessible'] as $field) {
            if (array_key_exists($field, $location)) {
                $location[$field] = (bool) $location[$field];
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

    public static function all(PDO $db): array
    {
        $locations = [];
        $statement = $db->query('SELECT * FROM locations WHERE ' . self::activeWhere($db) . ' ORDER BY id');
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $locations[(int) $row['id']] = self::readRow($row);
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

    public static function save(PDO $db, ?int $id, array $location): int
    {
        $data = json_encode($location, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if ($id === null) {
            $db->prepare('INSERT INTO locations(data,deleted) VALUES(?,0)')->execute([$data]);
            return (int) $db->lastInsertId();
        }
        $db->prepare('UPDATE locations SET data=? WHERE id=? AND deleted=0')->execute([$data, $id]);
        return $id;
    }

    public static function remove(PDO $db, int $id): void
    {
        // Keep existing reservation references when a location leaves the catalogue.
        $db->prepare('UPDATE locations SET deleted=1 WHERE id=? AND deleted=0')->execute([$id]);
    }
}
