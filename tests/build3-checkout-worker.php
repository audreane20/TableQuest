<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('America/Toronto');

try {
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

    $orders = new App\Model\OrderModel($db);
    $data = $orders->validate($input['address']);

    // Both customers review a quote before competing for stock.
    $quote = $orders->quote((int) $input['customerId'], $data);

    echo json_encode([
        'ready' => true,
        'connection' => (int) $db->query(
            'SELECT CONNECTION_ID()'
        )->fetchColumn(),
    ]) . "\n";
    flush();

    if (trim((string) fgets(STDIN)) !== 'go') {
        throw new RuntimeException('Missing start signal');
    }

    echo json_encode(['stage' => 'checkout_started']) . "\n";
    flush();

    // Exercise the order transaction's stock protection directly,
    // without an earlier checkout hold reserving the item.
    $confirmation = $orders->place(
        (int) $input['customerId'],
        $input['address'],
        $input['token'],
        $quote['fingerprint'],
        false
    );

    echo json_encode([
        'result' => 'ordered',
        'confirmation' => $confirmation,
    ]) . "\n";
    flush();
} catch (InvalidArgumentException $e) {
    echo json_encode([
        'result' => $e->getMessage() === 'checkout_stock'
            ? 'out_of_stock'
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