<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

// Keep the original IDs so orders and reservations still belong to the right accounts.
final class DatabaseTransfer
{
    public const TABLES = [
        'users',
        'reservations',
        'games',
        'auth_attempts',
        'account_security',
        'account_tokens',
        'admin_users',
        'cart_items',
        'favorites',
        'reservation_slots',
        'locations',
        'location_hours',
        'game_locations',
        'genres',
        'orders',
        'order_items',
        'order_notifications',
        'checkout_holds',
    ];

    public static function copy(PDO $source, PDO $target): array
    {
        $counts = [];
        $source->beginTransaction();
        try {
            $target->beginTransaction();
            if (in_array('data', GameSchema::columns($source), true)) {
                throw new RuntimeException(
                    'Legacy game storage: back up and migrate the source game columns before transferring to this schema.',
                );
            }
            PayloadSchema::requireNormalized($source);
            // Genres are seeded during connection; all other tables must be empty.
            foreach (self::TABLES as $table) {
                if (
                    $table !== 'genres' &&
                    (int) $target->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() !== 0
                ) {
                    throw new RuntimeException(
                        "Target table $table is not empty; no rows copied. Use a new database or resolve conflicts explicitly.",
                    );
                }
            }
            foreach (self::TABLES as $table) {
                // Older SQLite installations use the original hours for every location.
                if ($table === 'location_hours' && $source->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' &&
                    !$source->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='location_hours'")->fetchColumn()) {
                    $counts[$table] = 0;
                    continue;
                }
                $rows = $source->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
                $counts[$table] = count($rows);
                foreach ($rows as $row) {
                    if ($table === 'genres') {
                        $existing = $target->prepare(
                            'SELECT code,name_en,name_fr FROM genres WHERE code=?',
                        );
                        $existing->execute([$row['code']]);
                        if ($genre = $existing->fetch(PDO::FETCH_ASSOC)) {
                            if ($genre != $row) {
                                throw new RuntimeException(
                                    'Target genre differs; transfer rolled back.',
                                );
                            }
                            continue;
                        }
                    }
                    $columns = array_keys($row);
                    $sql =
                        "INSERT INTO `$table` (`" .
                        implode('`,`', $columns) .
                        '`) VALUES (' .
                        implode(',', array_fill(0, count($columns), '?')) .
                        ')';
                    $target->prepare($sql)->execute(array_values($row));
                }
                if (
                    $table !== 'genres' &&
                    (int) $target->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() !==
                        $counts[$table]
                ) {
                    throw new RuntimeException(
                        "Verification failed for $table; transfer rolled back.",
                    );
                }
            }
            $source->commit();
            $target->commit();
            return $counts;
        } catch (\Throwable $error) {
            if ($source->inTransaction()) {
                $source->rollBack();
            }
            if ($target->inTransaction()) {
                $target->rollBack();
            }
            throw $error;
        }
    }
}
