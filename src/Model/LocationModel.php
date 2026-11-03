<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class LocationModel
{
    private static function readRow(array $row): array
    {
        $location = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);
        $location['id'] = (int) $row['id'];
        return $location;
    }

    public static function all(PDO $db): array
    {
        $locations = [];
        foreach ($db->query('SELECT id,data FROM locations WHERE deleted=0 ORDER BY id') as $row) {
            $locations[(int) $row['id']] = self::readRow($row);
        }
        return $locations;
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT id,data FROM locations WHERE id=? AND deleted=0');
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
