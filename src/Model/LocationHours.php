<?php
declare(strict_types=1);

namespace App\Model;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

final class LocationHours
{
    // Keys 1 to 7 run from Monday to Sunday. A date takes priority over its weekday.
    public static function defaults(): array
    {
        $week = array_fill(1, 7, ['12:00', '22:00']);
        $week[5] = $week[6] = ['12:00', '23:00'];
        return $week;
    }

    public static function all(PDO $db, ?int $id = null): array
    {
        $sql = 'SELECT * FROM location_hours WHERE (LENGTH(day_key)=1 OR day_key>=?)';
        $args = [date('Y-m-d')];
        if ($id !== null) {
            $sql .= ' AND location_id=?';
            $args[] = $id;
        }
        $q = $db->prepare($sql . ' ORDER BY LENGTH(day_key), day_key');
        $q->execute($args);
        $hours = [];
        foreach ($q as $row) {
            $hours[$row['location_id']][$row['day_key']] = [$row['opens'], $row['closes']];
        }
        return $hours;
    }

    public static function permits(array $hours, string $date, string $time): bool
    {
        if (!in_array($time, ReservationModel::TIMES, true)) {
            return false;
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$day || $day->format('Y-m-d') !== $date) {
            return false;
        }
        $weekday = (int) $day->format('N');
        [$open, $close] = $hours[$date] ?? $hours[$weekday] ?? self::defaults()[$weekday];
        // A table stays booked for two hours, even on a day with shorter hours.
        $end = sprintf('%02d:00', (int) $time + 2);
        return $open !== '' && $time >= $open && $end <= $close;
    }

    public static function parse(array $rows): array
    {
        $hours = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('hours_invalid');
            }
            $key = $row['day'] ?? null;
            if (!is_string($key) || isset($hours[$key])) {
                throw new InvalidArgumentException('hours_invalid');
            }
            if (!preg_match('/^[1-7]$/D', $key)) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $key) ||
                    !checkdate((int) substr($key, 5, 2), (int) substr($key, 8), (int) $key) ||
                    $key < date('Y-m-d')) {
                    throw new InvalidArgumentException('hours_invalid');
                }
            }
            if (isset($row['closed'])) {
                $hours[$key] = ['', ''];
                continue;
            }
            foreach (['open','close'] as $field) {
                if (!is_string($row[$field] ?? null) ||
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $row[$field])) {
                    throw new InvalidArgumentException('hours_invalid');
                }
            }
            if ($row['open'] >= $row['close']) {
                throw new InvalidArgumentException('hours_invalid');
            }
            $hours[$key] = [$row['open'], $row['close']];
        }
        if (array_diff_key(self::defaults(), $hours)) {
            throw new InvalidArgumentException('hours_invalid');
        }
        return $hours;
    }

    // Schedule edits and reservation writes lock the same location until commit.
    public static function lock(PDO $db, int $id, bool $editing = false): ?array
    {
        $lock = '';
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $lock = $editing ? ' FOR UPDATE' : ' LOCK IN SHARE MODE';
        }
        $q = $db->prepare('SELECT id,deleted,patio FROM locations WHERE id=?' . $lock);
        $q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function conflicts(PDO $db, int $id, array $hours, bool $open, bool $patio): array
    {
        $q = $db->prepare("SELECT id,confirmation,booking_date,booking_time,seating FROM reservations
            WHERE location_id=? AND status='Confirmed' AND booking_date>=? ORDER BY booking_date,booking_time");
        $q->execute([$id, date('Y-m-d')]);
        $conflicts = [];
        foreach ($q as $row) {
            $date = $row['booking_date'];
            $time = substr($row['booking_time'], 0, 5);
            if (strtotime("$date $time +2 hours") <= time()) {
                continue;
            }
            if (!$open || (!$patio && $row['seating'] === 'outdoor') || !self::permits($hours, $date, $time)) {
                $conflicts[] = $row;
            }
        }
        return $conflicts;
    }

    public static function replace(PDO $db, int $id, array $hours): void
    {
        $db->prepare('DELETE FROM location_hours WHERE location_id=?')->execute([$id]);
        $insert = $db->prepare('INSERT INTO location_hours (location_id,day_key,opens,closes) VALUES (?,?,?,?)');
        foreach ($hours as $key => [$open, $close]) {
            $insert->execute([$id, $key, $open, $close]);
        }
    }
}
