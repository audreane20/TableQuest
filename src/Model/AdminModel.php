<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class AdminModel
{
    public function __construct(private PDO $db) {}

    public function reservation(int $id): ?array
    {
        $q = $this->db->prepare('SELECT * FROM reservations WHERE id=?');
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    // The website editor and API both use these game validation rules.
    public function saveGame(
        ?int $id,
        array $data,
        ?\Psr\Http\Message\UploadedFileInterface $image = null,
    ): int {
        $game = [];
        foreach (
            [
                'name',
                'players',
                'duration',
                'publisher',
                'languages',
                'description_en',
                'description_fr',
                'contents_en',
                'contents_fr',
            ]
            as $key
        ) {
            $game[$key] = trim($data[$key] ?? '');
            if (
                $game[$key] === '' ||
                mb_strlen($game[$key]) >
                    (str_starts_with($key, 'description') || str_starts_with($key, 'contents')
                        ? 4000
                        : 150)
            ) {
                throw new \InvalidArgumentException('admin_invalid');
            }
        }
        foreach (['price' => 10000000, 'stock' => 100000, 'age' => 100] as $key => $max) {
            $value = filter_var($data[$key] ?? '', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => $max],
            ]);
            if ($value === false) {
                throw new \InvalidArgumentException('admin_invalid');
            }
            $game[$key] = $value;
        }
        $newGenre = trim($data['new_genre'] ?? '');
        $newGenreFr = trim($data['new_genre_fr'] ?? '') ?: $newGenre;
        if (mb_strlen($newGenre) > 80 || mb_strlen($newGenreFr) > 80) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        if ($newGenre === '' && !isset(Catalog::genres()[$data['genre'] ?? ''])) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        $game['genre'] = $data['genre'] ?? '';
        $game['locations'] = [];
        foreach (Catalog::locations() as $location) {
            if (($data['location_' . $location['id']] ?? '') === 'yes') {
                $game['locations'][] = $location['id'];
            }
        }
        if ($id) {
            $old = Catalog::games()[$id] ?? null;
            if (!$old) {
                throw new \InvalidArgumentException('not_found');
            }
            if (isset($old['image'])) {
                $game['image'] = $old['image'];
            }
        }
        $imagePath = \App\Service\GameImage::save($image);
        if ($imagePath) {
            $game['image'] = $imagePath;
        }
        $this->db->beginTransaction();
        try {
            if ($newGenre !== '') {
                // Readable, stable category words; suffixes distinguish slug collisions.
                $code = GenreCodes::choose($this->db, $newGenre);
                $insert =
                    $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                        ? 'INSERT IGNORE'
                        : 'INSERT OR IGNORE';
                $this->db
                    ->prepare($insert . ' INTO genres (code,name_en,name_fr) VALUES (?,?,?)')
                    ->execute([$code, $newGenre, $newGenreFr]);
                $game['genre'] = $code;
            }
            $id = GameRepository::save($this->db, $id, $game);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            if ($imagePath) {
                unlink(__DIR__ . '/../../public' . $imagePath);
            }
            throw $e;
        }
    }

    public function delete(string $kind, int $id): void
    {
        $this->db->beginTransaction();
        try {
            if ($kind === 'games') {
                $this->db->prepare('UPDATE games SET deleted=1 WHERE id=?')->execute([$id]);
                $this->db->prepare('DELETE FROM cart_items WHERE game_id=?')->execute([$id]);
                $this->db->prepare('DELETE FROM favorites WHERE game_id=?')->execute([$id]);
            } else {
                $this->db
                    ->prepare('DELETE FROM reservation_slots WHERE reservation_id=?')
                    ->execute([$id]);
                $this->db->prepare('DELETE FROM reservations WHERE id=?')->execute([$id]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function saveReservation(?int $id, array $data): void
    {
        if ($id === null) {
            $data['status'] = 'Confirmed';
        }
        $model = new ReservationModel($this->db);
        $model->validate($data);
        if (!in_array($data['status'] ?? '', ['Confirmed', 'Cancelled'], true)) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        // An explicit account selection controls ownership; contact email never grants access.
        $userId = filter_var($data['user_id'] ?? '', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $user = $userId ? (new UserModel($this->db))->find($userId) : null;
        if (($data['user_id'] ?? '') !== '' && !$user) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        $owner = $user['owner_token'] ?? bin2hex(random_bytes(32));
        $this->db->beginTransaction();
        try {
            if ($id && !$this->reservation($id)) {
                throw new \InvalidArgumentException('not_found');
            }
            if ($id) {
                $this->db
                    ->prepare('DELETE FROM reservation_slots WHERE reservation_id=?')
                    ->execute([$id]);
            }
            $tables = $model->available(
                (int) $data['location_id'],
                $data['seating'],
                $data['date'],
                $data['time'],
            );
            if (!$tables && $data['status'] === 'Confirmed') {
                throw new \InvalidArgumentException('fully_booked');
            }
            $table = $tables[0] ?? 1;
            $values = [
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
                trim($data['requests'] ?? ''),
                $data['status'],
            ];
            if ($id) {
                $values[] = $id;
                $this->db
                    ->prepare(
                        'UPDATE reservations SET owner_token=?,location_id=?,table_number=?,seating=?,booking_date=?,booking_time=?,guests=?,name=?,email=?,phone=?,requests=?,status=? WHERE id=?',
                    )
                    ->execute($values);
            } else {
                $values[] = 'TQ-' . strtoupper(bin2hex(random_bytes(5)));
                $this->db
                    ->prepare(
                        'INSERT INTO reservations (owner_token,location_id,table_number,seating,booking_date,booking_time,guests,name,email,phone,requests,status,confirmation) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    )
                    ->execute($values);
                $id = (int) $this->db->lastInsertId();
            }
            if ($data['status'] === 'Confirmed') {
                $this->db
                    ->prepare(
                        'INSERT INTO reservation_slots (location_id,table_number,seating,booking_date,booking_time,reservation_id) VALUES (?,?,?,?,?,?)',
                    )
                    ->execute([
                        $data['location_id'],
                        $table,
                        $data['seating'],
                        $data['date'],
                        $data['time'],
                        $id,
                    ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            if (
                $e instanceof \PDOException &&
                in_array((string) $e->getCode(), ['23000', '23505'], true)
            ) {
                throw new \InvalidArgumentException('fully_booked');
            }
            throw $e;
        }
    }

    public function ownerId(string $owner): string
    {
        $q = $this->db->prepare('SELECT id FROM users WHERE owner_token=?');
        $q->execute([$owner]);
        return (string) ($q->fetchColumn() ?: '');
    }

    public function reservationTimes(array $data, ?int $id): array
    {
        $model = new ReservationModel($this->db);
        $times = [];
        foreach (ReservationModel::TIMES as $time) {
            $input = $data + ['name' => 'Availability', 'email' => 'availability@example.test'];
            $input['time'] = $time;
            try {
                $model->validate($input);
            } catch (\InvalidArgumentException) {
                continue;
            }
            if (
                $model->available(
                    (int) $input['location_id'],
                    $input['seating'],
                    $input['date'],
                    $time,
                    $id,
                )
            ) {
                $times[] = $time;
            }
        }
        return $times;
    }

    public function overview(): array
    {
        $today = $this->db->prepare(
            "SELECT COUNT(*) FROM reservations WHERE booking_date=? AND status='Confirmed'",
        );
        $today->execute([date('Y-m-d')]);
        $upcoming = $this->db->prepare(
            "SELECT COUNT(*) FROM reservations WHERE status='Confirmed' AND (booking_date>? OR (booking_date=? AND booking_time>=?))",
        );
        $upcoming->execute([date('Y-m-d'), date('Y-m-d'), date('H:i')]);
        return [
            'today' => (int) $today->fetchColumn(),
            'upcoming' => (int) $upcoming->fetchColumn(),
            'customers' => (int) $this->db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'orders' => (int) $this->db
                ->query(
                    "SELECT COUNT(*) FROM orders WHERE status IN ('Processing','Shipped','Ready','Demo')",
                )
                ->fetchColumn(),
        ];
    }

    public function reservations(array $filters, int $page): array
    {
        $where = [];
        $values = [];
        foreach (
            ['date' => 'booking_date', 'location' => 'location_id', 'status' => 'status']
            as $key => $column
        ) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = "$column=?";
                $values[] = $filters[$key];
            }
        }
        foreach (
            preg_split('/\s+/u', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)
            as $term
        ) {
            $pattern =
                '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)) . '%';
            $conditions = [];
            foreach (['name', 'email', 'phone'] as $field) {
                $conditions[] = "LOWER($field) LIKE ? ESCAPE '!'";
                $values[] = $pattern;
            }
            $digits = preg_replace('/[^0-9]/', '', $term);
            if ($digits !== '' && preg_match('/^[0-9+().-]+$/D', $term)) {
                $conditions[] =
                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'(',''),')',''),'+','') LIKE ?";
                $values[] = '%' . $digits . '%';
            }
            $where[] = '(' . implode(' OR ', $conditions) . ')';
        }
        $query = $this->db->prepare(
            'SELECT id,confirmation,location_id,table_number,seating,booking_date,booking_time,guests,name,email,phone,requests,status FROM reservations' .
                ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
                ' ORDER BY booking_date DESC, booking_time DESC, id DESC LIMIT 26 OFFSET ' .
                ($page - 1) * 25,
        );
        $query->execute($values);
        return $query->fetchAll();
    }

    public function customers(int $page, string $search = ''): array
    {
        $where = [];
        $values = [];
        $mysql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $pattern =
                '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)) . '%';
            $fields = ['u.name', 'u.email', 'u.phone'];
            $conditions = [];
            foreach ($fields as $field) {
                $conditions[] = "LOWER($field) LIKE ? ESCAPE '!'";
                $values[] = $pattern;
            }
            $digits = preg_replace('/[^0-9]/', '', $term);
            if ($digits !== '' && preg_match('/^[0-9+().-]+$/D', $term)) {
                $conditions[] =
                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(u.phone,' ',''),'-',''),'(',''),')',''),'+','') LIKE ?";
                $values[] = '%' . $digits . '%';
            }
            $orderConditions = [];
            foreach (
                [
                    'name',
                    'email',
                    'phone',
                    'address',
                    'apartment',
                    'city',
                    'province',
                    'postal',
                    'billing_address',
                    'billing_apartment',
                    'billing_city',
                    'billing_province',
                    'billing_postal',
                ]
                as $field
            ) {
                $expression = "JSON_EXTRACT(o.details,'$." . $field . "')";
                if ($mysql) {
                    $expression = 'JSON_UNQUOTE(' . $expression . ')';
                }
                $orderConditions[] = "LOWER($expression) LIKE ? ESCAPE '!'";
                $values[] = $pattern;
            }
            $conditions[] =
                'EXISTS (SELECT 1 FROM orders o WHERE o.user_id=u.id AND (' .
                implode(' OR ', $orderConditions) .
                '))';
            $where[] = '(' . implode(' OR ', $conditions) . ')';
        }
        $query = $this->db->prepare(
            'SELECT u.id,u.name,u.email,u.phone,u.blocked,u.created_at,s.verified_at,a.user_id AS admin_id FROM users u LEFT JOIN account_security s ON s.user_id=u.id LEFT JOIN admin_users a ON a.user_id=u.id' .
                ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
                ' ORDER BY u.id DESC LIMIT 26 OFFSET ' .
                ($page - 1) * 25,
        );
        $query->execute($values);
        return $query->fetchAll();
    }

    public function cancel(int $id): bool
    {
        $query = $this->db->prepare('SELECT owner_token FROM reservations WHERE id=?');
        $query->execute([$id]);
        $owner = $query->fetchColumn();
        if ($owner === false) {
            return false;
        }
        (new ReservationModel($this->db))->cancel($id, $owner);
        return true;
    }
}
