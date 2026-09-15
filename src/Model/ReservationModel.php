<?php
declare(strict_types=1);
namespace App\Model;
use PDO;
use PDOException;
use InvalidArgumentException;

final class ReservationModel
{
    public const TIMES = ['12:00','14:00','16:00','18:00','20:00'];
    public function __construct(private PDO $db) {}

    public function validate(array $data): void
    {
        $location = Catalog::locations()[(int)($data['location_id'] ?? 0)] ?? null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($data['date'] ?? ''));
        if (!$location || !$date || $date->format('Y-m-d') !== ($data['date'] ?? '') || $date < new \DateTimeImmutable('today') || $date > new \DateTimeImmutable('today +90 days')
            || !in_array($data['time'] ?? '', self::TIMES, true)
            || !in_array($data['seating'] ?? '', ['indoor','outdoor'], true)
            || (($data['seating'] ?? '') === 'outdoor' && !$location['patio'])
            || filter_var($data['guests'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>6]]) === false
            || trim((string)($data['name'] ?? '')) === '' || strlen($data['name']) > 100
            || !filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 254
            || strlen($data['requests'] ?? '') > 2000) {
            throw new InvalidArgumentException('invalid_booking');
        }
        if (new \DateTimeImmutable($data['date'].' '.$data['time']) <= new \DateTimeImmutable()) {
            throw new InvalidArgumentException('invalid_booking');
        }
    }

    public function available(int $location, string $seating, string $date, string $time): array
    {
        if (!isset(Catalog::locations()[$location]) || !in_array($seating, ['indoor','outdoor'], true) || ($seating === 'outdoor' && !Catalog::locations()[$location]['patio'])) return [];
        $query = $this->db->prepare('SELECT table_number FROM reservation_slots WHERE location_id=? AND seating=? AND booking_date=? AND booking_time=?');
        $query->execute([$location,$seating,$date,$time]);
        return array_values(array_diff(range(1, $seating === 'outdoor' ? 2 : 5), $query->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function book(array $data, string $owner): string
    {
        $this->validate($data);
        foreach ($this->available((int)$data['location_id'], $data['seating'], $data['date'], $data['time']) as $table) {
            $this->db->beginTransaction();
            try {
                $code = 'TQ-'.strtoupper(bin2hex(random_bytes(5)));
                $query = $this->db->prepare('INSERT INTO reservations (confirmation,owner_token,location_id,table_number,seating,booking_date,booking_time,guests,name,email,requests) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $query->execute([$code,$owner,$data['location_id'],$table,$data['seating'],$data['date'],$data['time'],$data['guests'],trim($data['name']),trim($data['email']),trim($data['requests'] ?? '')]);
                $id = $this->db->lastInsertId();
                $query = $this->db->prepare('INSERT INTO reservation_slots (location_id,table_number,seating,booking_date,booking_time,reservation_id) VALUES (?,?,?,?,?,?)');
                $query->execute([$data['location_id'],$table,$data['seating'],$data['date'],$data['time'],$id]);
                $this->db->commit();
                return $code;
            } catch (PDOException $e) {
                $this->db->rollBack();
                if (!in_array((string)$e->getCode(), ['23000','23505'], true)) throw $e;
            }
        }
        throw new InvalidArgumentException('fully_booked');
    }

    public function history(string $owner): array
    {
        $query = $this->db->prepare('SELECT * FROM reservations WHERE owner_token=? ORDER BY booking_date DESC, booking_time DESC');
        $query->execute([$owner]);
        return $query->fetchAll();
    }

    public function cancel(int $id, string $owner): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("UPDATE reservations SET status='Cancelled' WHERE id=? AND owner_token=? AND status='Confirmed'");
            $query->execute([$id,$owner]);
            if ($query->rowCount()) {
                $query = $this->db->prepare('DELETE FROM reservation_slots WHERE reservation_id=?');
                $query->execute([$id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
