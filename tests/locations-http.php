<?php
// The HTTP suite uses a disposable database and an administrator cookie.
(function (string $token, array $headers): void {
    $get = fn($path) => send2('GET', $path);
    $save = fn($id, $data) => send2('POST', '/admin/locations/' . $id, http_build_query($data),
        ['Content-Type: application/x-www-form-urlencoded']);
    [$status, $form] = $get('/admin/locations/new');
    httpCheck($status === 200 && substr_count($form, 'type="time"') === 16, 'Seven weekdays and special hours template');
    $date = date('Y-m-d', strtotime('+4 days'));
    $holiday = date('Y-m-d', strtotime('+5 days'));
    $name = 'Schedule ' . bin2hex(random_bytes(5));
    $data = [
        'csrf' => $token, 'name' => $name, 'area' => 'Quebec', 'address' => '32 Example',
        'latitude' => '46.81', 'longitude' => '-71.21', 'patio' => '1', 'status' => 'open', 'complete' => '1',
    ];
    foreach (range(1, 7) as $day) {
        $data['hours'][] = ['day' => $day, 'open' => '12:00', 'close' => '22:00'];
    }
    $data['hours'][] = ['day' => $date, 'open' => '14:00', 'close' => '17:00'];
    $data['hours'][] = ['day' => $holiday, 'closed' => 1];
    httpCheck($save('new', ['csrf' => 'wrong'] + $data)[0] === 403, 'Reject invalid location CSRF');
    httpCheck($save('new', ['latitude' => '91'] + $data)[0] === 422, 'Reject invalid coordinates');
    $bad = $data;
    $bad['hours'][] = ['day' => $date, 'closed' => 1];
    httpCheck($save('new', $bad)[0] === 422, 'Reject duplicate exceptions');
    httpCheck($save('new', $data)[0] === 303, 'Create location through dashboard');
    $records = json_decode($get('/api/v1/locations?name=' . rawurlencode($name))[1], true)['data'];
    $id = $records[0]['id'] ?? 0;
    httpCheck($id > 0 && $records[0]['name'] === $name && str_contains($get('/admin?tab=locations')[1], $name), 'Location listed in admin');
    $delete = ['csrf' => $token, 'action' => 'delete', 'confirm' => 'yes'];
    httpCheck(!str_contains($form, 'value="delete"') && str_contains($get('/admin/locations/' . $id)[1], 'value="delete"'), 'Delete only existing locations');
    httpCheck($save($id, ['confirm' => ''] + $delete)[0] === 422, 'Require deletion confirmation');
    httpCheck($save($id, ['csrf' => 'bad'] + $delete)[0] === 403, 'Protect deletion against CSRF');
    $page = $get('/locations')[1];
    httpCheck(str_contains($page, $name) && str_contains($page, $holiday), 'Public holiday schedule');
    httpCheck(str_contains($get('/admin/locations/' . $id)[1], $date), 'Editor reloads special hours');
    $times = fn($day) => json_decode($get("/admin/booking-options/times?location_id=$id&date=$day&guests=2&seating=indoor")[1], true);
    httpCheck($times($date) === ['14:00'], 'Require a full two-hour visit');
    httpCheck($times($holiday) === [], 'No times on closed holiday');
    httpCheck($get("/api/v1/outing?location=$id&date=$holiday&time=18:00")[0] === 422, 'Closed date excluded from forecasts');
    $booking = ['location_id' => $id, 'date' => $date, 'seating' => 'outdoor', 'time' => '16:00',
        'guests' => 2, 'name' => 'Test Guest', 'phone' => '5145550100', 'email' => 'guest@example.test'];
    $book = fn($input) => send2('POST', '/api/v1/reservations', json_encode($input), $headers);
    httpCheck($book($booking)[0] === 422, 'Reject a reservation past special closing');
    foreach (['temporary', 'permanent'] as $status) {
        httpCheck($save($id, ['status' => $status] + $data)[0] === 303, 'Close location ' . $status);
        httpCheck(!str_contains($get('/book')[1], $name) && $get('/api/v1/locations/' . $id)[0] === 404, 'Hide closed location');
        httpCheck($save($id, $data)[0] === 303 && $times($date) === ['14:00'], 'Reopen with hours intact');
    }
    $booking['time'] = '14:00';
    [$status, $result] = $book($booking);
    httpCheck($status === 201, 'Book during special hours');
    httpCheck($save($id, $delete)[0] === 409, 'Protect confirmed reservations during deletion');
    $reservation = json_decode($result, true);
    [$status, $error] = $save($id, ['status' => 'permanent'] + $data);
    httpCheck($status === 409 && str_contains($error, $reservation['confirmation']), 'Identify conflicting booking before closure');
    httpCheck(send2('DELETE', '/api/v1/locations/' . $id, null, $headers)[0] === 409, 'API protects confirmed bookings');
    $bad = $data;
    unset($bad['patio']);
    httpCheck($save($id, $bad)[0] === 409, 'Protect outdoor bookings');
    $bad = $data;
    $bad['hours'][7]['closed'] = 1;
    httpCheck($save($id, $bad)[0] === 409, 'Holiday cannot displace a confirmed booking');
    httpCheck(send2('DELETE', '/api/v1/reservations/' . $reservation['id'], null, $headers)[0] === 204, 'Release test booking');
    unset($data['hours'][7]);
    httpCheck($save($id, $data)[0] === 303 && count($times($date)) === 5, 'Removing an exception restores weekly hours');
    httpCheck($save($id, ['status' => 'permanent'] + $data)[0] === 303, 'Archive after resolving conflict');
    httpCheck($get('/api/v1/reservations/' . $reservation['id'])[0] === 200, 'Archived location retains booking history');
    httpCheck($save($id, $delete)[0] === 303 && $get('/admin/locations/' . $id)[0] === 404, 'Permanently delete archived location');
    httpCheck($get('/api/v1/reservations/' . $reservation['id'])[0] === 200, 'Deleted location retains booking history');
})($token, $headers);
