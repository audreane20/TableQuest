<?php
declare(strict_types=1);
namespace App\Model;

use PDO;

// Use the signed-in account ID in the query so customers only see their own records.
final class MemberApiModel
{
    public function __construct(private PDO $db) {}

    public function reservation(int $id, string $owner): ?array
    {
        $q = $this->db->prepare('SELECT id,confirmation,location_id,seating,booking_date,booking_time,guests,name,email,phone,requests,status FROM reservations WHERE id=? AND owner_token=?');
        $q->execute([$id, $owner]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return $row ? $this->typed($row) : null;
    }

    public function createdReservation(string $code, string $owner): array
    {
        $q = $this->db->prepare('SELECT id FROM reservations WHERE confirmation=? AND owner_token=?');
        $q->execute([$code, $owner]);
        return $this->reservation((int) $q->fetchColumn(), $owner);
    }

    // Check the owner again after locking the booking, in case staff reassigned it.
    public function replaceReservation(int $id, string $owner, array $input): void
    {
        $bookings = new ReservationModel($this->db);
        $bookings->validate($input);
        $this->db->beginTransaction();
        try {
            $lock = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $q = $this->db->prepare('SELECT status FROM reservations WHERE id=? AND owner_token=?' . $lock);
            $q->execute([$id, $owner]);
            $status = $q->fetchColumn();
            $q->closeCursor();
            if ($status === false) { throw new \InvalidArgumentException('not_found'); }
            if ($status !== 'Confirmed') { throw new \InvalidArgumentException('reservation_state'); }
            $bookings->checkSchedule($input);
            $this->db->prepare('DELETE FROM reservation_slots WHERE reservation_id=?')->execute([$id]);
            $tables = $bookings->available($input['location_id'], $input['seating'], $input['date'], $input['time']);
            if ($tables === []) { throw new \InvalidArgumentException('fully_booked'); }
            $requests = trim($input['requests'] ?? '');
            $preference = $input['seating'] === 'indoor' ? ($input['seating_preference'] ?? 'none') : 'none';
            if ($preference !== 'none') {
                $requests = 'Seating preference: ' . str_replace('_', ' ', $preference) . ($requests !== '' ? "\n" . $requests : '');
            }
            $q = $this->db->prepare('UPDATE reservations SET location_id=?,table_number=?,seating=?,booking_date=?,booking_time=?,guests=?,name=?,email=?,phone=?,requests=? WHERE id=? AND owner_token=?');
            $q->execute([$input['location_id'], $tables[0], $input['seating'], $input['date'], $input['time'], $input['guests'], trim($input['name']), trim($input['email']), trim($input['phone']), $requests, $id, $owner]);
            try {
                $this->db->prepare('INSERT INTO reservation_slots (location_id,table_number,seating,booking_date,booking_time,reservation_id) VALUES (?,?,?,?,?,?)')->execute([$input['location_id'], $tables[0], $input['seating'], $input['date'], $input['time'], $id]);
            } catch (\PDOException $e) {
                // Only a duplicate slot means someone else got the table first.
                $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
                $duplicate = $driver === 'mysql'
                    ? (int) ($e->errorInfo[1] ?? 0) === 1062
                    : ($driver === 'sqlite' && str_contains((string) ($e->errorInfo[2] ?? ''),
                        'UNIQUE constraint failed: reservation_slots.location_id, reservation_slots.table_number, reservation_slots.seating, reservation_slots.booking_date, reservation_slots.booking_time'));
                if ($duplicate) {
                    throw new \InvalidArgumentException('fully_booked', 0, $e);
                }
                throw $e;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } catch (\Throwable) {
                // Keep the error that caused the rollback.
            }
            throw $e;
        }
    }

    public function collection(string $resource, array $user, array $query, int $page, int $limit): array
    {
        if (!in_array($resource, ['reservations', 'orders'], true)) {
            throw new \InvalidArgumentException('Invalid collection resource.');
        }
        $reservations = $resource === 'reservations';
        $where = [$reservations ? 'owner_token=?' : 'user_id=?'];
        $values = [$reservations ? $user['owner_token'] : (int) $user['id']];
        if (isset($query['status'])) {
            $where[] = 'status=?';
            $values[] = $query['status'];
        }
        if (isset($query['date'])) {
            $where[] = 'booking_date=?';
            $values[] = $query['date'];
        }
        $predicate = implode(' AND ', $where);
        $q = $this->db->prepare("SELECT COUNT(*) FROM $resource WHERE $predicate");
        $q->execute($values);
        $total = (int) $q->fetchColumn();
        $fields = $reservations ? 'id,confirmation,location_id,seating,booking_date,booking_time,guests,name,email,phone,requests,status' : 'confirmation,status,total,created_at';
        $q = $this->db->prepare("SELECT $fields FROM $resource WHERE $predicate ORDER BY id DESC LIMIT ? OFFSET ?");
        foreach ($values as $i => $value) {
            $q->bindValue($i + 1, $value);
        }
        $q->bindValue(count($values) + 1, $limit, PDO::PARAM_INT);
        $q->bindValue(count($values) + 2, ($page - 1) * $limit, PDO::PARAM_INT);
        $q->execute();
        return ['total' => $total, 'data' => array_map($this->typed(...), $q->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function typed(array $row): array
    {
        foreach (['id', 'location_id', 'guests', 'total'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        return $row;
    }
}
