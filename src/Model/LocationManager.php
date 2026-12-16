<?php
declare(strict_types=1);

namespace App\Model;

use InvalidArgumentException;
use PDO;

final class LocationManager
{
    public array $conflicts = [];

    public function __construct(private PDO $db) {}

    public function delete(int $id): void
    {
        $db = $this->db;
        $db->beginTransaction();
        try {
            if (!LocationHours::lock($db, $id, true)) {
                throw new InvalidArgumentException('not_found');
            }
            $this->conflicts = LocationHours::conflicts($db, $id, [], false, false);
            if ($this->conflicts) {
                throw new InvalidArgumentException('location_conflict');
            }
            // Keep the reservations themselves for customer history.
            $db->prepare('DELETE FROM reservation_slots WHERE location_id=?')->execute([$id]);
            $db->prepare('DELETE FROM game_locations WHERE location_id=?')->execute([$id]);
            $db->prepare('DELETE FROM location_hours WHERE location_id=?')->execute([$id]);
            $db->prepare('DELETE FROM locations WHERE id=?')->execute([$id]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public function saveForm(?int $id, array $data): int
    {
        $location = [];
        foreach (['name', 'address', 'area'] as $field) {
            $value = trim($data[$field] ?? '');
            if ($value === '' || strlen($value) > 255) {
                throw new InvalidArgumentException('location_invalid');
            }
            $location[$field] = $value;
        }
        foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
            $value = trim($data[$field] ?? '');
            if ($value !== '' && (!is_numeric($value) || abs((float) $value) > $limit)) {
                throw new InvalidArgumentException('coordinates_invalid');
            }
            $location[$field] = $value === '' ? null : (float) $value;
        }
        if (($location['latitude'] === null) !== ($location['longitude'] === null)) {
            throw new InvalidArgumentException('coordinates_invalid');
        }
        $location['patio'] = isset($data['patio']);
        $location['accessible'] = isset($data['accessible']);
        $status = $data['status'] ?? '';
        if (!in_array($status, ['open', 'temporary', 'permanent'], true) || empty($data['complete'])) {
            throw new InvalidArgumentException('location_invalid');
        }
        $hours = LocationHours::parse($data['hours'] ?? []);
        return $this->save($id, $location, $hours, $status);
    }

    // API edits leave the schedule alone. Only the staff form can reopen a location.
    public function save(?int $id, array $location, ?array $hours = null, string $status = 'open'): int
    {
        $db = $this->db;
        $db->beginTransaction();
        try {
            if ($id !== null) {
                $row = LocationHours::lock($db, $id, true);
                if (!$row || ($hours === null && $row['deleted'])) {
                    throw new InvalidArgumentException('not_found');
                }
                $this->conflicts = LocationHours::conflicts(
                    $db, $id, $hours ?? (LocationHours::all($db, $id)[$id] ?? []),
                    $status === 'open', !empty($location['patio']),
                );
                if ($this->conflicts) {
                    throw new InvalidArgumentException('location_conflict');
                }
                if ($row['deleted']) {
                    $db->prepare('UPDATE locations SET deleted=0 WHERE id=?')->execute([$id]);
                }
                $location['color'] = LocationModel::find($db, $id)['color'] ?? 'sage';
            }
            // Closing a café through the API doesn't send a new name or address.
            if (isset($location['name'])) {
                $id = LocationModel::save($db, $id, $location);
            }
            if ($hours !== null) {
                LocationHours::replace($db, $id, $hours);
            }
            if ($status === 'permanent') {
                LocationModel::remove($db, $id);
            } elseif ($status === 'temporary') {
                $db->prepare('UPDATE locations SET deleted=2 WHERE id=?')->execute([$id]);
            }
            $db->commit();
            return $id;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
