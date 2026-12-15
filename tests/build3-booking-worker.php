<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('America/Toronto');

try {
    // Read the database login from stdin so it stays out of the command line.
    $input = json_decode(
        (string) fgets(STDIN),
        true,
        32,
        JSON_THROW_ON_ERROR
    );

    $db = new PDO(
        $input['dsn'],
        $input['user'],
        $input['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $db->exec('SET SESSION innodb_lock_wait_timeout=15');

    App\Model\Catalog::useDatabase($db);

    echo json_encode([
        'ready' => true,
        'connection' => (int) $db->query(
            'SELECT CONNECTION_ID()'
        )->fetchColumn(),
    ]) . "\n";
    flush();

    // Wait for the other customer to connect before trying to book.
    if (trim((string) fgets(STDIN)) !== 'go') {
        throw new RuntimeException('Missing start signal');
    }

    echo json_encode(['stage' => 'booking_started']) . "\n";
    flush();

    $confirmation = (new App\Model\ReservationModel($db))->book(
        $input['booking'],
        $input['owner']
    );

    echo json_encode([
        'result' => 'booked',
        'confirmation' => $confirmation,
    ]) . "\n";
    flush();
} catch (InvalidArgumentException $e) {
    echo json_encode([
        'result' => $e->getMessage() === 'fully_booked'
            ? 'fully_booked'
            : 'validation_error',
    ]) . "\n";
    flush();
} catch (Throwable $e) {
    echo json_encode([
        'result' => 'unexpected_error',
        'exceptionType' => get_class($e),
        'databaseCode' => $e instanceof PDOException
            ? (int) ($e->errorInfo[1] ?? 0)
            : null,
    ]) . "\n";
    flush();
    exit(1);
}
