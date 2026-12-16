<?php
// Reuse the server and login from the Build 2 HTTP tests.
[$status, $body] = send2('GET', '/api/v1/session');
httpCheck($status === 200 && json_decode($body, true)['role'] === 'administrator', 'New session route sees the real administrator cookie');
$booking = ['location_id' => 1, 'seating' => 'indoor', 'date' => date('Y-m-d', strtotime('+1 day')), 'time' => '18:00', 'guests' => 2, 'name' => 'Synthetic HTTP', 'email' => 'http@example.test', 'phone' => '5145550100'];
[$status, $body] = send2('POST', '/api/v1/reservations', json_encode($booking), $headers);
$rid = json_decode($body, true)['id'] ?? 0;
httpCheck($status === 201 && $rid > 0, 'Real reservation POST establishes session ownership');
[$status, $body] = send2('PUT', '/api/v1/cart', '{"game_id":1,"quantity":1}', $headers);
httpCheck($status === 200, 'Real member cart update succeeds');
$address = ['name' => 'Synthetic HTTP', 'email' => 'http@example.test', 'phone' => '5145550100', 'address' => '123 Test Street', 'city' => 'Montreal', 'province' => 'QC', 'postal' => 'H2X 1Y4', 'billing_same' => '1', 'method' => 'pickup'];
[$status, $body] = send2('POST', '/api/v1/orders/quote', json_encode($address), $headers);
$quoteToken = json_decode($body, true)['token'] ?? '';
httpCheck($status === 200 && strlen($quoteToken) === 64, 'Real quote route returns a session-bound token');
[$status, $body] = send2('POST', '/api/v1/orders', json_encode(['token' => $quoteToken]), $headers);
$order = json_decode($body, true)['confirmation'] ?? '';
httpCheck($status === 201 && $order !== '', 'Real order confirmation route succeeds');
$originalReservation = json_decode(send2('GET', '/api/v1/reservations/' . $rid)[1], true);
$originalCount = json_decode(send2('GET', '/api/v1/reservations?limit=2')[1], true)['metadata']['total_items'];
foreach (['', '2026-02-30', "2026-11-15\0", '2026-11-15suffix'] as $badDate) {
    foreach (['POST', 'PUT'] as $method) {
        $path = '/api/v1/reservations' . ($method === 'PUT' ? '/' . $rid : '');
        [$status, $body] = send2($method, $path, json_encode(array_replace($booking, ['date' => $badDate])), $headers);
        httpCheck($status === 422 && isset(json_decode($body, true)['error']), "Real $method malformed/NUL date returns structured 422");
    }
    [$status, $body] = send2('GET', '/api/v1/reservations?date=' . rawurlencode($badDate));
    httpCheck($status === 400 && isset(json_decode($body, true)['error']), 'Real malformed/NUL collection date returns structured 400');
}
httpCheck(json_decode(send2('GET', '/api/v1/reservations/' . $rid)[1], true) === $originalReservation && json_decode(send2('GET', '/api/v1/reservations?limit=2')[1], true)['metadata']['total_items'] === $originalCount, 'Rejected date mutations preserve reservation and collection count');
foreach (['application/json', 'application/xml', 'application/yaml'] as $media) {
    [$status, , $headers405] = send2('POST', '/api/v1/session', null, ['Accept: ' . $media]);
    preg_match('/^Allow:\h*([^\r\n]+)/mi', $headers405, $allow);
    $methods = array_map('trim', explode(',', $allow[1] ?? ''));
    httpCheck(
        $status === 405 && in_array('GET', $methods, true) && !in_array('POST', $methods, true),
        "Unsupported session POST keeps the Allow header in $media",
    );
    foreach (['/api/v1/session', '/api/v1/cart', '/api/v1/reservations', '/api/v1/reservations/' . $rid, '/api/v1/orders', '/api/v1/orders/' . $order, '/api/v1/games/1'] as $path) {
        [$getStatus, , $getHeaders] = send2('GET', $path, null, ['Accept: ' . $media]);
        [$headStatus, $headBody, $headHeaders] = send2('HEAD', $path, null, ['Accept: ' . $media]);
        preg_match('/^Content-Type:\s*([^\r\n]+)/mi', $getHeaders, $getType);
        preg_match('/^Content-Type:\s*([^\r\n]+)/mi', $headHeaders, $headType);
        httpCheck($headStatus === $getStatus && $headBody === '' && ($headType[1] ?? '') === ($getType[1] ?? ''), "Real $media HEAD $path inherits GET status/type without CSRF or body");
    }
    [$status, $body] = send2('HEAD', '/api/v1/reservations?date=2026-11-15%00', null, ['Accept: ' . $media]);
    httpCheck($status === 400 && $body === '', "Real $media HEAD malformed date is bodyless 400");
    [$status, $body] = send2('HEAD', '/api/v1/games/999999', null, ['Accept: ' . $media]);
    httpCheck($status === 404 && $body === '', "Original game $media HEAD retains bodyless 404");
}
$head = send2('HEAD', '/api/v1/session', null, ['Accept: text/plain']);
httpCheck($head[0] === 406 && $head[1] === '', 'Real unsupported HEAD representation is bodyless 406');
$adminCookie = $cookie;
$cookie = tempnam(sys_get_temp_dir(), 'tq-guest-');
try {
    httpCheck(send2('GET', '/api/v1/session')[0] === 401, 'Real member route rejects missing cookie');
    [$status, $body] = send2('HEAD', '/api/v1/session');
    httpCheck($status === 401 && $body === '', 'Real HEAD rejects missing identity with empty 401');
    [$status, $html] = send2('GET', '/login');
    preg_match('/name="csrf"\s+value="([^"]+)"/', $html, $m);
    send2('POST', '/login', http_build_query(['csrf' => $m[1], 'email' => 'build2-http@example.test', 'password' => 'incorrect']), ['Content-Type: application/x-www-form-urlencoded']);
    httpCheck(send2('GET', '/api/v1/session')[0] === 401, 'Invalid login does not create an authenticated session');
    [$status, $html] = send2('GET', '/register');
    preg_match('/name="csrf"\s+value="([^"]+)"/', $html, $m);
    [$status] = send2('POST', '/register', http_build_query(['csrf' => $m[1], 'name' => 'Synthetic Other', 'email' => 'other-' . bin2hex(random_bytes(4)) . '@example.test', 'password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123']), ['Content-Type: application/x-www-form-urlencoded']);
    httpCheck($status === 303, 'A test customer can register through the website');
    [$status, $body] = send2('GET', '/api/v1/session');
    $session = json_decode($body, true);
    httpCheck($status === 200 && ($session['role'] ?? '') === 'customer', 'Real customer session has no administrator role');
    httpCheck(send2('GET', '/admin/locations/1')[0] === 403, 'Customers cannot open the location editor');
    httpCheck(send2('POST', '/admin/locations/1', http_build_query(['csrf' => $session['csrf']]),
        ['Content-Type: application/x-www-form-urlencoded'])[0] === 403, 'Customers cannot change a schedule');
    $customerHeaders = ['Content-Type: application/json', 'Accept: application/json', 'X-CSRF-Token: ' . $session['csrf']];
    httpCheck(send2('GET', '/api/v1/reservations/' . $rid)[0] === 404, 'Real cross-user reservation read denied');
    httpCheck(send2('PUT', '/api/v1/reservations/' . $rid, json_encode($booking), $customerHeaders)[0] === 404, 'Real cross-user reservation write denied');
    httpCheck(send2('DELETE', '/api/v1/reservations/' . $rid, null, $customerHeaders)[0] === 404, 'Real cross-user reservation cancellation denied');
    httpCheck(send2('GET', '/api/v1/orders/' . $order)[0] === 404, 'Real cross-user order read denied');
    [$status, $body] = send2('HEAD', '/api/v1/orders/' . $order);
    httpCheck($status === 404 && $body === '', 'Real cross-user HEAD is empty 404');
    httpCheck(send2('PATCH', '/api/v1/games/1', '{"stock":2}', $customerHeaders)[0] === 403, 'Customer role cannot mutate catalogue');
    httpCheck(send2('PUT', '/api/v1/cart', '{"game_id":1,"quantity":1}', ['Content-Type: application/json'])[0] === 403, 'Real member mutation rejects missing CSRF');
    [$status, $body] = send2('GET', '/api/v1/reservations?limit=2');
    httpCheck($status === 200 && json_decode($body, true)['data'] === [], 'Real customer collection excludes administrator-owned reservation');
} finally {
    unlink($cookie);
    $cookie = $adminCookie;
}
httpCheck(send2('GET', '/api/v1/reservations/' . $rid)[0] === 200, 'Denied cross-user operations preserve original reservation');
foreach (['application/json','application/xml','application/yaml'] as $media) {
    [$status, $body] = send2('OPTIONS', '/api/v1/cart', null, ['Accept: ' . $media]);
    httpCheck($status === 200 && $body === '', 'Real preflight stays empty for ' . $media);
}
[$status, $body] = send2('DELETE', '/api/v1/reservations/' . $rid, null, $headers);
httpCheck($status === 204 && $body === '', 'Real owner cancels reservation with empty 204');
