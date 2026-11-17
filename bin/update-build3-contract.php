<?php
declare(strict_types=1);
// Rebuild synchronized implemented contracts and fake/synthetic request examples.
$root = dirname(__DIR__);
$api = json_decode(file_get_contents($root . '/docs/openapi.yaml'), true, 512, JSON_THROW_ON_ERROR);
$api['info']['title'] = 'TableQuest Build 3 API';
$api['info']['version'] = '3.0.0-rc.1';
$api['info']['description'] = explode(' Build 3 adds', $api['info']['description'])[0];
$api['info']['description'] .= ' Build 3 adds session-owned reservation operations, paginated reservation/order history, cart controls and quote/confirm checkout. Existing HTML login establishes the session; no bearer authentication. All customer APIs remain restricted to the signed-in account, including administrators. Course/demo checkout does not charge a real payment instrument. HEAD on GET routes retains authorization, status and negotiated headers with no body. Member reservation dates must be exact calendar dates in YYYY-MM-DD form; malformed query dates return 400 and invalid body dates return 422. See BUILD3-MANIFEST.md for unverified release work.';
$api['servers'] = [
    ['url' => '/api/v1', 'description' => 'Same-origin server root; include installation subdirectory when applicable'],
    ['url' => '/TableQuest/public/api/v1', 'description' => 'Local Wampoon Build 3 installation'],
];
$schemas = &$api['components']['schemas'];
foreach (['Location', 'LocationInput'] as $schemaName) {
    foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
        $schemas[$schemaName]['properties'][$field] = [
            'type' => 'number',
            'nullable' => true,
            'minimum' => -$limit,
            'maximum' => $limit,
            'description' =>
                'Provide both coordinates together, or leave both null.',
        ];
    }
}

foreach ($api['paths']['/outing']['get']['parameters'] as &$parameter) {
    if ($parameter['name'] === 'location') {
        $parameter['schema'] = [
            'type' => 'integer',
            'minimum' => 1,
        ];
    }
}
unset($parameter);
$ref = static fn(string $name): array => ['$ref' => '#/components/schemas/' . $name];
$obj = static fn(array $properties, array $required = []): array => ['type' => 'object', 'additionalProperties' => false, 'properties' => $properties, 'required' => $required ?: array_keys($properties)];
$str = ['type' => 'string']; $int = ['type' => 'integer'];
$reservationFields = ['location_id' => ['type' => 'integer', 'minimum' => 1], 'seating' => ['type' => 'string', 'enum' => ['indoor', 'outdoor']], 'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Today through 90 days ahead; future time required'], 'time' => ['type' => 'string', 'enum' => ['12:00','14:00','16:00','18:00','20:00']], 'guests' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 6], 'name' => ['type' => 'string', 'maxLength' => 100], 'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 254], 'phone' => ['type' => 'string', 'description' => '7–15 digits with optional formatting'], 'requests' => ['type' => 'string', 'maxLength' => 2000], 'seating_preference' => ['type' => 'string', 'enum' => ['none','quiet','window','near_games']]];
$schemas['ReservationInput'] = $obj($reservationFields, ['location_id','seating','date','time','guests','name','email','phone']);
$schemas['Reservation'] = $obj(['id' => $int, 'confirmation' => $str, 'location_id' => $int, 'seating' => $str, 'booking_date' => $str, 'booking_time' => $str, 'guests' => $int, 'name' => $str, 'email' => $str, 'phone' => $str, 'requests' => $str, 'status' => ['type' => 'string', 'enum' => ['Confirmed','Cancelled']]]);
$schemas['MemberSession'] = $obj(['id' => $int, 'role' => ['type' => 'string', 'enum' => ['customer','administrator']], 'csrf' => $str]);
$schemas['CartItem'] = $obj(['game_id' => ['type' => 'integer', 'minimum' => 1], 'quantity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000]]);
$schemas['Cart'] = ['type' => 'array', 'items' => $ref('CartItem')];
$address = [];
foreach (['name','email','phone','address','apartment','city','province','postal','comments','method','promo','place_id','billing_same','billing_address','billing_apartment','billing_city','billing_province','billing_postal','billing_place_id','language'] as $field) { $address[$field] = $str; }
$address['method']['enum'] = ['pickup','delivery'];
$address['province']['enum'] = ['QC'];
$address['billing_same']['enum'] = ['0','1'];
$address['billing_same']['description'] = 'Use string 1 to copy shipping address; otherwise complete billing fields are required.';
$address['promo']['enum'] = ['', 'TABLE10'];
$schemas['CheckoutAddress'] = $obj($address, ['name','email','phone','address','city','province','postal','method']);
$schemas['QuoteToken'] = $obj(['token' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']]);
$quote = ['items' => ['type' => 'array', 'items' => $obj(['game_id' => $int, 'name' => $str, 'unit_price' => $int, 'quantity' => $int])]];
foreach (['subtotal','discount','shipping','gst','qst','tax','total'] as $field) { $quote[$field] = $int; }
$quote['fingerprint'] = $str;
$schemas['CheckoutQuote'] = $obj(['token' => $str, 'expires_at' => $int, 'quote' => $obj($quote)]);
$schemas['OrderConfirmation'] = $obj(['confirmation' => $str]);
// PDO detail reads retain database scalar types: numeric columns may be strings on MySQL.
$dbNumber = ['oneOf' => [['type' => 'integer'], ['type' => 'string', 'pattern' => '^[0-9]+$']]];
$orderFields = ['id' => $dbNumber, 'confirmation' => $str, 'details' => ['type' => 'object', 'additionalProperties' => true], 'status' => $str, 'tracking' => $str, 'created_at' => $str, 'updated_at' => ['type' => 'string', 'nullable' => true]];
foreach (['subtotal','discount','shipping','tax','total','gst','qst'] as $field) { $orderFields[$field] = $dbNumber; }
$orderFields['items'] = ['type' => 'array', 'items' => $obj(['game_id' => $dbNumber, 'name' => $str, 'unit_price' => $dbNumber, 'quantity' => $dbNumber])];
$orderFields['notifications'] = ['type' => 'array', 'items' => $obj(['kind' => $str, 'status' => $str])];
$schemas['MemberOrder'] = $obj($orderFields);
$schemas['OrderSummary'] = $obj(['confirmation' => $str, 'status' => $str, 'total' => $int, 'created_at' => $str]);
foreach (['Reservation' => 'ReservationCollection', 'OrderSummary' => 'OrderCollection'] as $item => $name) {
    $metadata = $obj(['total_items' => $int, 'total_pages' => $int, 'current_page' => $int, 'per_page' => $int]);
    $schemas[$name] = $obj(['metadata' => $metadata, 'data' => ['type' => 'array', 'items' => $ref($item)], 'links' => $obj(['self' => $str, 'first' => $str, 'previous' => ['type' => 'string', 'nullable' => true], 'next' => ['type' => 'string', 'nullable' => true]])]);
}
$content = static fn(array $schema): array => ['application/json' => ['schema' => $schema], 'application/xml' => ['schema' => $ref('TypedXml')], 'application/yaml' => ['schema' => $schema]];
$operation = static function(string $summary, string $schema, bool $write = false, ?string $input = null, int $success = 200) use ($ref, $content): array {
    $op = ['summary' => $summary, 'security' => [['sessionCookie' => []]], 'responses' => []];
    if ($write) { $op['parameters'] = [['name' => 'X-CSRF-Token', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string']]]; }
    if ($input) { $op['requestBody'] = ['required' => true, 'content' => $content($ref($input))]; }
    $op['responses'][(string) $success] = ['description' => $success === 204 ? 'Cancelled; history retained; no body' : 'Success', 'headers' => ['X-Request-ID' => ['schema' => ['type' => 'string']], 'Vary' => ['schema' => ['type' => 'string']], 'Cache-Control' => ['schema' => ['type' => 'string']]]];
    if ($success !== 204) { $op['responses'][(string) $success]['content'] = $content($ref($schema)); }
    if ($success === 201) { $op['responses']['201']['headers']['Location'] = ['schema' => ['type' => 'string']]; }
    foreach ([400,401,403,404,405,406,409,413,415,422,500] as $code) { $op['responses'][(string) $code] = ['description' => match($code) {401 => 'Missing/invalid session', 403 => 'Invalid/missing CSRF', 404 => 'Not found or owned by another account', 409 => 'Capacity, cart, quote or stock conflict', default => 'Structured error; see representation/security documentation'}, 'content' => $content($ref('Error'))]; }
    foreach ([400,401,403,404,405,406,409,413,415,422,500] as $code) {
        $op['responses'][(string) $code] = ['$ref' => '#/components/responses/MemberError' . $code];
    }
    return $op;
};
foreach ([400,401,403,404,405,406,409,413,415,422,500] as $code) {
    $api['components']['responses']['MemberError' . $code] = ['description' => match($code) {400 => 'Malformed body or invalid query', 401 => 'Missing/invalid session', 403 => 'Invalid/missing CSRF', 404 => 'Not found or owned by another account', 405 => 'Method not allowed', 406 => 'No acceptable representation; error falls back to JSON', 409 => 'Capacity, cart, quote or stock conflict', 413 => 'Request body exceeds 64 KiB', 415 => 'Unsupported request Content-Type', 422 => 'Invalid resource fields', default => 'Safe internal error'}, 'content' => $content($ref('Error'))];
}
$api['paths']['/session'] = ['get' => $operation('Get signed-in identity, role and CSRF token', 'MemberSession')];
$api['paths']['/cart'] = ['get' => $operation('Read own cart', 'Cart'), 'put' => $operation('Set own cart quantity; zero removes an item', 'Cart', true, 'CartItem')];
$api['paths']['/reservations'] = ['get' => $operation('List only own reservations, newest ID first', 'ReservationCollection'), 'post' => $operation('Book a reservation for the signed-in account', 'Reservation', true, 'ReservationInput', 201)];
$api['paths']['/reservations/{id}'] = ['parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]]], 'get' => $operation('Read own reservation', 'Reservation'), 'put' => $operation('Replace own confirmed reservation transactionally', 'Reservation', true, 'ReservationInput'), 'delete' => $operation('Cancel own reservation and release capacity', 'Reservation', true, null, 204)];
$api['paths']['/orders'] = ['get' => $operation('List only own orders, newest ID first', 'OrderCollection'), 'post' => $operation('Confirm a quote from the same session; duplicate token retries return the same confirmation', 'OrderConfirmation', true, 'QuoteToken', 201)];
$api['paths']['/orders/quote'] = ['post' => $operation('Validate address and reserve own cart stock for a reviewed demo checkout', 'CheckoutQuote', true, 'CheckoutAddress')];
$api['paths']['/orders/{confirmation}'] = ['parameters' => [['name' => 'confirmation', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'pattern' => '^TQ-[A-F0-9]+$']]], 'get' => $operation('Read own order; private checkout token omitted', 'MemberOrder')];
foreach (['/reservations', '/orders'] as $path) {
    $parameters = [['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000, 'default' => 1]], ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20]], ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => $path === '/reservations' ? ['Confirmed','Cancelled'] : ['Processing','Shipped','Delivered','Ready','Completed','Demo']]]];
    if ($path === '/reservations') { $parameters[] = ['name' => 'date', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date']]; }
    $api['paths'][$path]['get']['parameters'] = $parameters;
    $api['paths'][$path]['get']['description'] = 'Unknown and array-valued parameters return 400; page beyond end returns 200 with empty data. Filters and pagination remain scoped to the session account. Links preserve filters. Offset pages may drift during concurrent changes.';
}
$api['paths']['/locations/{id}/games'] = ['parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1]]], 'get' => $operation('Read public games belonging to an active location', 'LocationGames')];
$api['paths']['/locations/{id}/games']['get']['security'] = [];
$api['paths']['/locations/{id}/games']['get']['description'] = 'Returns a bare array in stable game ID order. Missing/deleted location is 404. Empty memberships return 200 with an empty array. Unknown query parameters are 400.';
$schemas['LocationGames'] = ['type' => 'array', 'items' => $ref('Game')];
$text = json_encode($api, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
foreach (['docs/openapi.yaml', 'openapi.yaml'] as $path) { file_put_contents($root . '/' . $path, $text); }
$collection = json_decode(file_get_contents($root . '/docs/TableQuest-Build2.postman_collection.json'), true, 512, JSON_THROW_ON_ERROR);
$localVariables = [
    'baseUrl' => 'http://localhost/TableQuest/public',
    'nextUrl' => 'http://localhost/TableQuest/public/api/v1/games?page=1',
];
$collection['variable'] = array_map(static function (array $variable) use ($localVariables): array {
    if (array_key_exists($variable['key'], $localVariables)) {
        $variable['value'] = $localVariables[$variable['key']];
    }
    return $variable;
}, $collection['variable']);
$collection['info']['name'] = 'TableQuest Build 3';
$collection['info']['description'] .= ' New member requests require customer login. Save another account reservation/order ID locally to test 404 cross-user access. Collection is a request aid, not evidence that Postman was run. Checkout is a synthetic/demo purchase with no real payment.';
foreach (['reservationId','quoteToken','orderConfirmation'] as $key) { $collection['variable'][] = ['key' => $key, 'value' => '']; }
$make = static function(string $name, string $method, string $path, ?string $body = null, ?array $test = null): array {
    $request = ['method' => $method, 'header' => [['key' => 'Accept', 'value' => 'application/json'], ['key' => 'X-CSRF-Token', 'value' => '{{csrf}}']], 'url' => '{{baseUrl}}/api/v1/' . $path];
    if ($body !== null) { $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json']; $request['body'] = ['mode' => 'raw', 'raw' => $body]; }
    $item = ['name' => $name, 'request' => $request];
    if ($test) { $item['event'] = [['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => $test]]]; }
    return $item;
};
$items = [];
$items[] = $make('Member session / CSRF', 'GET', 'session', null, ['pm.test("Signed in", () => pm.response.to.have.status(200));', 'if (pm.response.code === 200) pm.collectionVariables.set("csrf", pm.response.json().csrf);']);
$items[] = $make('Own reservations with controls', 'GET', 'reservations?page=1&limit=2&status=Confirmed');
$booking = ['location_id' => 1, 'seating' => 'indoor', 'date' => '{{outingDate}}', 'time' => '18:00', 'guests' => 2, 'name' => 'Synthetic Customer', 'email' => 'customer@example.test', 'phone' => '5145550100', 'requests' => 'Synthetic test only'];
$items[] = $make('Create own reservation', 'POST', 'reservations', json_encode($booking, JSON_PRETTY_PRINT), ['pm.test("Created", () => pm.response.to.have.status(201));', 'if (pm.response.code === 201) pm.collectionVariables.set("reservationId", pm.response.json().id);']);
$items[] = $make('Read own reservation / other account must get 404', 'GET', 'reservations/{{reservationId}}');
$items[] = $make('Replace own reservation', 'PUT', 'reservations/{{reservationId}}', json_encode(array_replace($booking, ['guests' => 3]), JSON_PRETTY_PRINT));
$items[] = $make('Cancel own reservation', 'DELETE', 'reservations/{{reservationId}}');
$items[] = $make('Set own cart item', 'PUT', 'cart', '{"game_id":1,"quantity":1}');
$items[] = $make('Read own cart', 'GET', 'cart');
$address = ['name' => 'Synthetic Customer', 'email' => 'customer@example.test', 'phone' => '5145550100', 'address' => '123 Test Street', 'city' => 'Montreal', 'province' => 'QC', 'postal' => 'H2X 1Y4', 'billing_same' => '1', 'method' => 'pickup'];
$items[] = $make('Review demo order quote', 'POST', 'orders/quote', json_encode($address, JSON_PRETTY_PRINT), ['pm.test("Quoted", () => pm.response.to.have.status(200));', 'if (pm.response.code === 200) pm.collectionVariables.set("quoteToken", pm.response.json().token);']);
$items[] = $make('Confirm demo order / repeat to test idempotency', 'POST', 'orders', '{"token":"{{quoteToken}}"}', ['pm.test("Created", () => pm.response.to.have.status(201));', 'if (pm.response.code === 201) pm.collectionVariables.set("orderConfirmation", pm.response.json().confirmation);']);
$items[] = $make('Read own order / other account must get 404', 'GET', 'orders/{{orderConfirmation}}');
$items[] = $make('Own orders with controls', 'GET', 'orders?page=1&limit=2');
foreach (['application/json','application/xml','application/yaml'] as $media) {
    $item = $make('Own reservation output ' . $media, 'GET', 'reservations/{{reservationId}}');
    $item['request']['header'][0]['value'] = $media;
    $items[] = $item;
}
$collection['item'][] = ['name' => 'Build 3 member workflow (synthetic data only)', 'item' => $items];
$matrix = [];
foreach (['application/json','application/xml','application/yaml'] as $in) {
    foreach (['application/json','application/xml','application/yaml'] as $out) {
        $item = $make("Create reservation $in -> $out", 'POST', 'reservations', json_encode($booking), ['pm.test("Created", () => pm.response.to.have.status(201));', 'const id = pm.response.headers.get("Location").split("/").pop(); pm.collectionVariables.set("reservationId", id);']);
        $item['request']['header'][0]['value'] = $out;
        $item['request']['header'][2]['value'] = $in;
        if ($in === 'application/xml') {
            $raw = '<request type="object">';
            foreach ($booking as $key => $value) { $type = is_int($value) ? 'integer' : 'string'; $raw .= '<' . $key . ' type="' . $type . '">' . htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $key . '>'; }
            $item['request']['body']['raw'] = $raw . '</request>';
        } elseif ($in === 'application/yaml') {
            $raw = '';
            foreach ($booking as $key => $value) { $raw .= $key . ': ' . json_encode($value, JSON_UNESCAPED_UNICODE) . "\n"; }
            $item['request']['body']['raw'] = $raw;
        }
        $matrix[] = $item;
        $matrix[] = $make('Release synthetic reservation after matrix case', 'DELETE', 'reservations/{{reservationId}}');
    }
}
$collection['item'][] = ['name' => 'Reservation 3 by 3 matrix (synthetic database only)', 'item' => $matrix];
$collection['item'][] = $make('Public location membership games', 'GET', 'locations/1/games');
file_put_contents($root . '/docs/TableQuest-Build3.postman_collection.json', json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo "Updated synchronized OpenAPI and Build 3 request collection.\n";
