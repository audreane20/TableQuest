<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use PDOException;
use InvalidArgumentException;

final class ReservationModel
{
    public const TIMES = ['12:00', '14:00', '16:00', '18:00', '20:00'];
    public const SEATING_PREFERENCES = ['none', 'quiet', 'window', 'near_games'];

    public function __construct(private PDO $db) {}

    public function validate(array $data): void
    {
        $location = Catalog::locations()[(int) ($data['location_id'] ?? 0)] ?? null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($data['date'] ?? ''));

        if (
            !$location ||
            !$date ||
            $date->format('Y-m-d') !== ($data['date'] ?? '') ||
            $date < new \DateTimeImmutable('today') ||
            $date > new \DateTimeImmutable('today +90 days') ||
            !in_array($data['time'] ?? '', self::TIMES, true) ||
            !$this->withinHours((int) $data['location_id'], $data['date'], $data['time']) ||
            !in_array($data['seating'] ?? '', ['indoor', 'outdoor'], true) ||
            !in_array($data['seating_preference'] ?? 'none', self::SEATING_PREFERENCES, true) ||
            (($data['seating'] ?? '') === 'outdoor' && !$location['patio']) ||
            filter_var($data['guests'] ?? '', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 6],
            ]) === false ||
            trim((string) ($data['name'] ?? '')) === '' ||
            strlen($data['name']) > 100 ||
            !filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL) ||
            strlen($data['email']) > 254 ||
            !UserModel::validPhone((string) ($data['phone'] ?? '')) ||
            strlen($data['requests'] ?? '') > 2000
        ) {
            throw new InvalidArgumentException('invalid_booking');
        }

        if (
            new \DateTimeImmutable($data['date'] . ' ' . $data['time']) <= new \DateTimeImmutable()
        ) {
            throw new InvalidArgumentException('invalid_booking');
        }
    }

    private function withinHours(int $id, string $date, string $time): bool
    {
        return LocationHours::permits(LocationHours::all($this->db, $id)[$id] ?? [], $date, $time);
    }

    public function checkSchedule(array $data): void
    {
        $id = (int) $data['location_id'];
        $row = LocationHours::lock($this->db, $id);
        if (($row && ($row['deleted'] || ($data['seating'] === 'outdoor' && !$row['patio']))) ||
            !$this->withinHours($id, $data['date'], $data['time'])) {
            throw new InvalidArgumentException('invalid_booking');
        }
    }

    public function available(
        int $location,
        string $seating,
        string $date,
        string $time,
        ?int $excludeReservation = null,
    ): array {
        if (
            !isset(Catalog::locations()[$location]) ||
            !$this->withinHours($location, $date, $time) ||
            !in_array($seating, ['indoor', 'outdoor'], true) ||
            ($seating === 'outdoor' && !Catalog::locations()[$location]['patio'])
        ) {
            return [];
        }

        // When editing, leave out the current booking so it can keep its own table.
        $query = $this->db->prepare(
            'SELECT table_number FROM reservation_slots WHERE location_id=? AND seating=? AND booking_date=? AND booking_time=?' .
                ($excludeReservation ? ' AND reservation_id<>?' : ''),
        );

        $values = [$location, $seating, $date, $time];

        if ($excludeReservation) {
            $values[] = $excludeReservation;
        }

        $query->execute($values);

        return array_values(
            array_diff(
                range(1, $seating === 'outdoor' ? 2 : 5),
                $query->fetchAll(PDO::FETCH_COLUMN),
            ),
        );
    }

    public function book(array $data, string $owner): string
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return $this->bookOnce($data, $owner);
            } catch (PDOException $e) {
                $retryable =
                    $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' &&
                    in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true);

                if (
                    !$retryable ||
                    $attempt === 3 ||
                    $this->db->inTransaction()
                ) {
                    throw $e;
                }

                // Start over only after the previous booking attempt rolled back.
                usleep(20000 * $attempt);
            }
        }

        throw new \LogicException('Booking retry loop ended unexpectedly.');
    }

    private function bookOnce(array $data, string $owner): string
    {
        $this->validate($data);

        foreach (
            $this->available(
                (int) $data['location_id'],
                $data['seating'],
                $data['date'],
                $data['time'],
            )
            as $table
        ) {
            $this->db->beginTransaction();
            $claimingSlot = false;

            try {
                $this->checkSchedule($data);
                $code = 'TQ-' . strtoupper(bin2hex(random_bytes(5)));

                $query = $this->db->prepare(
                    'INSERT INTO reservations (confirmation,owner_token,location_id,table_number,seating,booking_date,booking_time,guests,name,email,phone,requests) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                );

                $requests = trim($data['requests'] ?? '');
                $preference =
                    $data['seating'] === 'indoor'
                        ? ($data['seating_preference'] ?? 'none')
                        : 'none';

                if ($preference !== 'none') {
                    $requests =
                        'Seating preference: ' .
                        str_replace('_', ' ', $preference) .
                        ($requests !== '' ? "\n" . $requests : '');
                }

                $query->execute([
                    $code,
                    $owner,
                    $data['location_id'],
                    $table,
                    $data['seating'],
                    $data['date'],
                    $data['time'],
                    $data['guests'],
                    trim($data['name']),
                    trim($data['email']),
                    trim($data['phone'] ?? ''),
                    $requests,
                ]);

                $id = $this->db->lastInsertId();

                $query = $this->db->prepare(
                    'INSERT INTO reservation_slots (location_id,table_number,seating,booking_date,booking_time,reservation_id) VALUES (?,?,?,?,?,?)',
                );

                $claimingSlot = true;

                $query->execute([
                    $data['location_id'],
                    $table,
                    $data['seating'],
                    $data['date'],
                    $data['time'],
                    $id,
                ]);

                $claimingSlot = false;

                $this->db->commit();

                return $code;
            } catch (\Throwable $e) {
                try {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                } catch (\Throwable) {
                    // Keep the original booking error if the rollback also fails.
                }

                $duplicateSlot = false;

                if ($claimingSlot && $e instanceof PDOException) {
                    $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);

                    $duplicateSlot = $driver === 'mysql'
                        ? (int) ($e->errorInfo[1] ?? 0) === 1062
                        : (
                            $driver === 'sqlite' &&
                            str_contains(
                                (string) ($e->errorInfo[2] ?? ''),
                                'UNIQUE constraint failed: reservation_slots.location_id, reservation_slots.table_number, reservation_slots.seating, reservation_slots.booking_date, reservation_slots.booking_time'
                            )
                        );
                }

                if (!$duplicateSlot) {
                    throw $e;
                }

                // Someone just took this table. Try the next one.
            }
        }

        throw new InvalidArgumentException('fully_booked');
    }

    public function history(string $owner): array
    {
        $query = $this->db->prepare(
            'SELECT * FROM reservations WHERE owner_token=? ORDER BY booking_date DESC, booking_time DESC',
        );

        $query->execute([$owner]);

        return $query->fetchAll();
    }

    public function cancel(int $id, string $owner): void
    {
        $this->db->beginTransaction();

        try {
            $query = $this->db->prepare(
                "UPDATE reservations SET status='Cancelled' WHERE id=? AND owner_token=? AND status='Confirmed'",
            );

            $query->execute([$id, $owner]);

            if ($query->rowCount()) {
                $query = $this->db->prepare(
                    'DELETE FROM reservation_slots WHERE reservation_id=?',
                );

                $query->execute([$id]);
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } catch (\Throwable) {
                // Keep the original cancellation error.
            }

            throw $e;
        }
    }
}
