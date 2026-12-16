<?php
use App\Model\Catalog;
use App\Model\LocationHours;
use App\Model\LocationManager;
use App\Model\ReservationModel;

(function (PDO $db): void {
    $manager = new LocationManager($db);
    $place = ['name' => 'Holiday Cafe', 'area' => 'Quebec', 'address' => '101 Example',
        'accessible' => true, 'patio' => true, 'latitude' => 46.81, 'longitude' => -71.21];
    $hours = LocationHours::defaults();
    $date = date('Y-m-d', strtotime('+6 days'));
    $weekday = (int) date('N', strtotime($date));
    $hours[$weekday] = ['', ''];
    $hours[$date] = ['13:30', '16:00'];
    $id = $manager->save(null, $place, $hours);
    $model = new ReservationModel($db);
    b3(LocationHours::all($db, $id)[$id] === $hours, 'Weekly and special hours survive a database read');
    b3($model->available($id, 'indoor', $date, '12:00') === [], 'No booking before opening');
    b3(count($model->available($id, 'indoor', $date, '14:00')) === 5, 'A booking may end at closing');
    b3(!$model->available($id, 'indoor', date('Y-m-d', strtotime('+13 days')), '14:00'), 'Weekly closure resumes next week');
    $db->prepare('INSERT INTO game_locations (game_id,location_id) VALUES (1,?)')->execute([$id]);
    $manager->save($id, $place, $hours, 'temporary');
    b3(!isset(Catalog::locations()[$id]) && Catalog::locations(true)[$id]['status'] === 'temporary', 'Temporary closure stays visible to staff');
    b3(!in_array($id, Catalog::games(true)[1]['locations'], true), 'Shop hides closed branch');
    $manager->save($id, $place, $hours);
    b3(in_array($id, Catalog::games(true)[1]['locations'], true), 'Reopening restores game availability');
    $booking = ['location_id' => $id, 'date' => $date, 'time' => '14:00', 'seating' => 'indoor',
        'guests' => 2, 'name' => 'Holiday Guest', 'email' => 'hours@example.test', 'phone' => '5145550100'];
    $code = $model->book($booking, 'schedule-test');
    try {
        $manager->save($id, ['name' => 'Should roll back'] + $place, [$date => ['', '']] + $hours);
        throw new RuntimeException('Conflicting closure accepted');
    } catch (InvalidArgumentException $error) {
        b3($error->getMessage() === 'location_conflict' && $manager->conflicts[0]['confirmation'] === $code,
            'Conflict identifies the affected reservation');
    }
    b3(Catalog::locations()[$id]['name'] === $place['name'] && LocationHours::all($db, $id)[$id] === $hours,
        'A conflict leaves the location and its hours unchanged');
    $db->prepare("UPDATE reservations SET status='Cancelled' WHERE confirmation=?")->execute([$code]);
    $manager->delete($id);
    foreach (['locations' => 'id', 'location_hours' => 'location_id', 'game_locations' => 'location_id', 'reservation_slots' => 'location_id'] as $table => $column) {
        b3(!$db->query("SELECT COUNT(*) FROM $table WHERE $column=$id")->fetchColumn(), "Delete location from $table");
    }
    b3(isset(Catalog::games()[1]) && $db->query("SELECT COUNT(*) FROM reservations WHERE location_id=$id")->fetchColumn() == 1,
        'Deleting a location keeps games and reservation history');
})($db);
