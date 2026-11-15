<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
date_default_timezone_set('America/Toronto');
// Private connection settings arrive over stdin, never process arguments or logs.
try {
    $input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
    $db = new PDO($input['dsn'], $input['user'], $input['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('SET SESSION innodb_lock_wait_timeout=8');
    App\Model\Catalog::useDatabase($db);
    echo json_encode(['ready' => true, 'connection' => (int) $db->query('SELECT CONNECTION_ID()')->fetchColumn()]) . "\n";
    flush();
    (new App\Model\MemberApiModel($db))->replaceReservation($input['id'], $input['owner'], $input['booking']);
    echo json_encode(['result' => 'updated']) . "\n";
} catch (InvalidArgumentException $e) {
    echo json_encode(['result' => $e->getMessage() === 'not_found' ? 'not_found' : 'validation_error']) . "\n";
} catch (Throwable) {
    echo json_encode(['result' => 'unexpected_error']) . "\n";
    exit(1);
}
