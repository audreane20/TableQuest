<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

/** Known legacy payload fields and their scalar storage. Null represents an absent legacy field. */
final class PayloadSchema
{
    public const LOCATION = [
        'name' => 'TEXT',
        'area' => 'TEXT',
        'address' => 'TEXT',
        'color' => 'TEXT',
        'patio' => 'INTEGER',
        'accessible' => 'INTEGER',
        'latitude' => 'DECIMAL(10,7)',
        'longitude' => 'DECIMAL(10,7)',
    ];

    public const ORDER = [
        'name' => 'TEXT',
        'email' => 'TEXT',
        'phone' => 'TEXT',
        'address' => 'TEXT',
        'apartment' => 'TEXT',
        'city' => 'TEXT',
        'province' => 'TEXT',
        'postal' => 'TEXT',
        'comments' => 'TEXT',
        'method' => 'TEXT',
        'promo' => 'TEXT',
        'country' => 'TEXT',
        'place_id' => 'LONGTEXT',
        'billing_same' => 'TEXT',
        'billing_address' => 'TEXT',
        'billing_city' => 'TEXT',
        'billing_province' => 'TEXT',
        'billing_postal' => 'TEXT',
        'billing_place_id' => 'TEXT',
        'billing_apartment' => 'TEXT',
        'language' => 'TEXT',
    ];

    public static function requireNormalized(PDO $db): void
    {
        foreach (['locations' => 'data', 'orders' => 'details'] as $table => $legacy) {
            if (in_array($legacy, self::columns($db, $table), true)) {
                throw new RuntimeException('Run bin/migrate-payload-columns.php with a verified backup first.');
            }
        }
    }

    public static function values(array $data, array $fields): array
    {
        return array_map(static fn($key) => $data[$key] ?? null, array_keys($fields));
    }

    public static function unpack(array $row, array $fields, string $prefix = ''): array
    {
        $data = [];
        foreach ($fields as $key => $type) {
            $value = $row[$prefix . $key];
            if ($value !== null) {
                $data[$key] = match ($type) {
                    'INTEGER' => (bool) $value,
                    'DECIMAL(10,7)' => (float) $value,
                    default => $value,
                };
            }
        }
        return $data;
    }

    private static function columns(PDO $db, string $table): array
    {
        $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        return array_column(
            $db->query($sqlite ? "PRAGMA table_info($table)" : "SHOW COLUMNS FROM $table")
                ->fetchAll(PDO::FETCH_ASSOC),
            $sqlite ? 'name' : 'Field',
        );
    }

    /** Run with all application writers stopped, after verifying a restorable database backup. */
    public static function migrate(PDO $db): array
    {
        $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $tables = [
            'locations' => ['data', self::LOCATION, ''],
            'orders' => ['details', self::ORDER, 'contact_'],
        ];
        $snapshots = [];
        // Validate both tables before any DDL, including on MariaDB where DDL commits implicitly.
        foreach ($tables as $table => [$legacy, $fields, $prefix]) {
            $columns = self::columns($db, $table);
            if (!in_array($legacy, $columns, true)) {
                continue;
            }
            $snapshots[$table] = [];
            foreach ($db->query("SELECT id,$legacy FROM $table") as $row) {
                $payload = json_decode($row[$legacy], false, 512, JSON_THROW_ON_ERROR);
                if (!$payload instanceof \stdClass) {
                    throw new RuntimeException("Expected an object in $table row " . $row['id']);
                }
                $payload = (array) $payload;
                // Location IDs came from the row even when seed JSON included an ID.
                if ($table === 'locations') {
                    unset($payload['id']);
                }
                foreach ($payload as $key => $value) {
                    $valid = match ($fields[$key] ?? null) {
                        'INTEGER' => is_bool($value),
                        'DECIMAL(10,7)' => $value === null || is_numeric($value),
                        'TEXT', 'LONGTEXT' => is_string($value),
                        default => false,
                    };
                    if (!$valid) {
                        throw new RuntimeException("Unrecognized payload field or type in $table row " . $row['id']);
                    }
                    if ($fields[$key] === 'DECIMAL(10,7)' && $value !== null) {
                        $limit = $key === 'latitude' ? 90 : 180;
                        if (!is_finite((float) $value) || abs((float) $value) > $limit) {
                            throw new RuntimeException("Invalid coordinates in $table row " . $row['id']);
                        }
                        $payload[$key] = round((float) $value, 7);
                    }
                }
                $snapshots[$table][$row['id']] = $payload;
            }
        }

        if ($sqlite) {
            $db->beginTransaction();
        }
        try {
            foreach ($snapshots as $table => $payloads) {
                [$legacy, $fields, $prefix] = $tables[$table];
                $columns = self::columns($db, $table);
                foreach ($fields as $key => $type) {
                    $column = $prefix . $key;
                    if (!in_array($column, $columns, true)) {
                        $db->exec("ALTER TABLE $table ADD COLUMN `$column` $type");
                    }
                }
                if (!$sqlite) {
                    $db->beginTransaction();
                }
                $set = array_map(static fn($key) => "`$prefix$key`=?", array_keys($fields));
                // Explicitly keep historical timestamps on installations with ON UPDATE defaults.
                if ($table === 'orders' && in_array('updated_at', $columns, true)) {
                    $set[] = 'updated_at=updated_at';
                }
                $update = $db->prepare("UPDATE $table SET " . implode(',', $set) . ' WHERE id=?');
                foreach ($payloads as $id => $payload) {
                    $values = array_map(
                        static fn($value) => is_bool($value) ? (int) $value : $value,
                        self::values($payload, $fields),
                    );
                    $update->execute([...$values, $id]);
                }
                $verified = 0;
                foreach ($db->query("SELECT * FROM $table") as $row) {
                    $actual = self::unpack($row, $fields, $prefix);
                    $expected = array_replace(array_fill_keys(array_keys($fields), null),
                        $payloads[$row['id']] ?? []);
                    if (!isset($payloads[$row['id']]) ||
                        $actual !== array_filter($expected, static fn($value) => $value !== null)) {
                        throw new RuntimeException("Scalar verification failed for $table row " . $row['id']);
                    }
                    $verified++;
                }
                if ($verified !== count($payloads)) {
                    throw new RuntimeException("Row count changed during migration of $table");
                }
                if (!$sqlite) {
                    $db->commit();
                }
                $db->exec("ALTER TABLE $table DROP COLUMN $legacy");
            }
            if ($sqlite) {
                $db->commit();
            }
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
        return array_map('count', $snapshots);
    }
}
