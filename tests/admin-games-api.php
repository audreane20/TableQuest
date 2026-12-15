<?php
declare(strict_types=1);
require __DIR__ . '/build2.php';
// Build 2 already ran its checks. Count only the extra ones for the game editor here.
$before = count($checks);
App\Model\Catalog::seed($db);
$original = App\Model\GameModel::find($db, 1);
$details = array_intersect_key(
    $original,
    array_flip([
        'players',
        'duration',
        'publisher',
        'languages',
        'age',
        'locations',
        'description_en',
        'description_fr',
        'contents_en',
        'contents_fr',
    ]),
);
$details['new_genre'] = 'Cooperative puzzles';
$details['new_genre_fr'] = 'Casse-têtes coopératifs';
$payload = [
    'name' => 'Website editor game',
    'genre' => 'family',
    'priceCents' => 1299,
    'stock' => 8,
    'details' => $details,
];
[$status, $created] = req2('POST', '/api/v1/games', json_encode($payload));
check2($status === 201, 'Full website editor creates through POST');
$id = $created['id'];
$read = req2('GET', '/api/v1/games/' . $id . '/editor');
check2(
    $read[0] === 200 && $read[1]['description_fr'] === $details['description_fr'],
    'Full details read from game columns',
);
check2($read[1]['locations'] === $details['locations'], 'Game locations read from membership rows');
$genre = $read[1]['genre'];
check2(
    App\Model\Catalog::genres()[$genre]['name_fr'] === $details['new_genre_fr'],
    'Website custom category is retained',
);
$details['new_genre'] = '';
$details['new_genre_fr'] = '';
$details['description_en'] = 'Website edited description';
$payload['details'] = $details;
$payload['genre'] = $genre;
$payload['stock'] = 3;
check2(
    req2('PUT', '/api/v1/games/' . $id, json_encode($payload))[0] === 200,
    'Full editor PUT succeeds',
);
check2(
    req2('GET', '/api/v1/games/' . $id . '/editor')[1]['description_en'] ===
        $details['description_en'],
    'Description edit persists',
);
check2(
    req2('PATCH', '/api/v1/games/' . $id, '{"stock":4}')[1]['stock'] === 4,
    'Inline website stock PATCH succeeds',
);
check2(
    req2('GET', '/api/v1/games/' . $id . '/editor')[1]['description_en'] ===
        $details['description_en'],
    'Stock PATCH preserves rich details',
);
check2(
    req2('GET', '/api/v1/games/' . $id . '/editor', null, [], app2(null))[0] === 401,
    'Anonymous editor read denied',
);
check2(
    req2('GET', '/api/v1/games/' . $id . '/editor', null, [], app2(['is_admin' => 0]))[0] === 403,
    'Customer editor read denied',
);
check2(
    req2('PUT', '/api/v1/games/' . $id, json_encode($payload), ['X-CSRF-Token' => 'wrong'])[0] ===
        403,
    'Website save requires CSRF',
);
$bad = $payload;
$bad['details']['locations'] = ['1'];
check2(
    req2('PUT', '/api/v1/games/' . $id, json_encode($bad))[0] === 422,
    'Location type validation',
);
$bad = $payload;
$bad['details']['image'] = '/outside.jpg';
check2(
    req2('PUT', '/api/v1/games/' . $id, json_encode($bad))[0] === 422,
    'Arbitrary image paths rejected',
);
$bad = $payload;
$bad['details']['age'] = -1;
check2(req2('PUT', '/api/v1/games/' . $id, json_encode($bad))[0] === 422, 'Age range validation');
check2(
    req2('POST', '/api/v1/games/' . $id . '/image')[0] === 422,
    'Missing uploaded picture rejected',
);
$picture = tempnam(sys_get_temp_dir(), 'tq-editor-image-');
$storedImage = null;
try {
    file_put_contents(
        $picture,
        base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
        ),
    );
    $upload = new Slim\Psr7\UploadedFile($picture, 'test.png', 'image/png', filesize($picture));
    $request = (new Slim\Psr7\Factory\ServerRequestFactory())
        ->createServerRequest('POST', '/api/v1/games/' . $id . '/image')
        ->withHeader('X-CSRF-Token', 'synthetic-token')
        ->withUploadedFiles(['game_image' => $upload]);
    $response = $app->handle($request);
    check2($response->getStatusCode() === 200, 'Website image upload API succeeds');
    $storedImage = json_decode((string) $response->getBody(), true)['image'];
    check2(is_file(__DIR__ . '/../public' . $storedImage), 'Uploaded image stored');
    check2(App\Model\GameModel::find($db, $id)['image'] === $storedImage, 'Image column updated');
    check2(App\Model\GameModel::find($db, $id)['stock'] === 4, 'Image update preserves stock');
    check2(
        req2('PUT', '/api/v1/games/' . $id, json_encode($payload))[0] === 200 &&
            App\Model\GameModel::find($db, $id)['image'] === $storedImage,
        'Subsequent editor save preserves image',
    );
} finally {
    if (is_file($picture)) {
        unlink($picture);
    }
    if ($storedImage && is_file(__DIR__ . '/../public' . $storedImage)) {
        unlink(__DIR__ . '/../public' . $storedImage);
    }
}
check2(req2('DELETE', '/api/v1/games/' . $id)[0] === 204, 'Website deletion succeeds');
check2(req2('GET', '/api/v1/games/' . $id . '/editor')[0] === 404, 'Deleted editor hidden');
check2(
    !in_array('data', App\Model\GameSchema::columns($db), true),
    'No JSON game data column in fresh schema',
);
echo 'Passed ' . (count($checks) - $before) . " admin game API checks.\n";
