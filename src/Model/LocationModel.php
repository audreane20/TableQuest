<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class LocationModel
{
    private static function readRow(array $row): array
    {
        $location = PayloadSchema::unpack($row, PayloadSchema::LOCATION);
        $location['id'] = (int) $row['id'];
        return $location;
    }

    public static function all(PDO $db): array
    {
        $locations = [];
        foreach ($db->query('SELECT * FROM locations WHERE deleted=0 ORDER BY id') as $row) {
            $locations[(int) $row['id']] = self::readRow($row);
        }
        return $locations;
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT * FROM locations WHERE id=? AND deleted=0');
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ? self::readRow($row) : null;
    }

    public static function save(PDO $db, ?int $id, array $location, bool $insertWithId = false): int
    {
        $values = PayloadSchema::values($location, PayloadSchema::LOCATION);
        $values = array_map(static fn($value) => is_bool($value) ? (int) $value : $value, $values);
        if ($id === null || $insertWithId) {
            $db->prepare('INSERT INTO locations(id,name,area,address,color,patio,`accessible`) VALUES(?,?,?,?,?,?,?)')
                ->execute([$id, ...$values]);
            return $id ?? (int) $db->lastInsertId();
        }
        $db->prepare('UPDATE locations SET name=?,area=?,address=?,color=?,patio=?,`accessible`=? WHERE id=? AND deleted=0')
            ->execute([...$values, $id]);
        return $id;
    }

    public static function remove(PDO $db, int $id): void
    {
        // Keep existing reservation references when a location leaves the catalogue.
        $db->prepare('UPDATE locations SET deleted=1 WHERE id=? AND deleted=0')->execute([$id]);
    }
}
