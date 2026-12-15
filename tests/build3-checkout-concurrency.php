<?php
declare(strict_types=1);

require_once __DIR__ . '/php-command.php';

// Two customers try to buy the last copy of the same game.
function concurrentCheckout3(PDO $db, PDO $observer, array $connection, array $address): void
{
    $prefix = 'checkout-race-' . bin2hex(random_bytes(5));
    $workers = [];
    $customers = [];
    $users = new App\Model\UserModel($db);
    $orders = new App\Model\OrderModel($db);
    $game = App\Model\GameModel::save($db, null, [
        'name' => $prefix, 'price' => 1499, 'stock' => 1, 'genre' => 'family',
    ]);
    for ($i = 0; $i < 2; $i++) {
        $email = "$prefix-$i@example.test";
        $user = $users->register('Synthetic Checkout ' . $i, $email, 'SyntheticPassword123', 'SyntheticPassword123');
        $db->prepare('INSERT INTO cart_items(user_id,game_id,quantity) VALUES(?,?,1)')->execute([$user['id'], $game]);
        $input = array_replace($address, ['name' => 'Synthetic Checkout ' . $i, 'email' => $email]);
        $quote = $orders->quote((int) $user['id'], $orders->validate($input));
        $customers[] = ['id' => (int) $user['id'], 'address' => $input,
            'token' => bin2hex(random_bytes(32)), 'fingerprint' => $quote['fingerprint']];
    }
    b3((int) $db->query('SELECT stock FROM games WHERE id=' . $game)->fetchColumn() === 1,
        'Concurrent checkout fixture has one stock unit and separate customer carts');
    $statistics = $db->query('ANALYZE TABLE games, users, cart_items, orders, order_items, checkout_holds');
    $statistics->fetchAll();
    $statistics->closeCursor();

    $readEvent = static function (string $file, string $field): ?array {
        $lines = explode("\n", (string) file_get_contents($file));
        array_pop($lines); // A worker may still be writing the final line.
        foreach ($lines as $line) {
            if ($line === '') { continue; }
            $event = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
            if (array_key_exists($field, $event)) { return $event; }
        }
        return null;
    };

    try {
        $db->beginTransaction();
        // Both shoppers can still see the price, but neither order can finish while we hold this lock.
        $lock = $db->prepare('SELECT stock FROM games WHERE id=? FOR UPDATE');
        $lock->execute([$game]);
        $lock->fetchAll();
        $lock->closeCursor();
        $blockerId = (int) $db->query('SELECT CONNECTION_ID()')->fetchColumn();

        foreach ($customers as $customer) {
            $events = tempnam(sys_get_temp_dir(), 'tq-checkout-events-');
            $errors = tempnam(sys_get_temp_dir(), 'tq-checkout-errors-');
            $pipes = [];
            $process = proc_open(testPhpCommand(__DIR__ . '/build3-checkout-worker.php'), [
                0 => ['pipe', 'r'],
                1 => ['file', $events, 'a'],
                2 => ['file', $errors, 'a'],
            ], $pipes);
            $workers[] = ['process' => $process, 'pipes' => $pipes, 'events' => $events, 'errors' => $errors];
            if (!is_resource($process)) { throw new RuntimeException('Cannot start checkout worker'); }
            fwrite($pipes[0], json_encode($connection + [
                'customerId' => $customer['id'], 'address' => $customer['address'], 'token' => $customer['token'],
            ], JSON_THROW_ON_ERROR) . "\n");
            fflush($pipes[0]);
        }

        foreach ($workers as &$worker) {
            $deadline = microtime(true) + 8;
            do {
                $ready = $readEvent($worker['events'], 'ready');
                if ($ready !== null) { break; }
                $early = $readEvent($worker['events'], 'result');
                if ($early !== null) {
                    throw new RuntimeException('Checkout worker failed before ready: ' . json_encode($early));
                }
                usleep(20000);
            } while (microtime(true) < $deadline);
            b3(($ready['ready'] ?? false) === true, 'Independent checkout worker reviewed its quote and is ready');
            $worker['connection'] = $ready['connection'];
        }
        unset($worker);
        foreach ($workers as &$worker) {
            fwrite($worker['pipes'][0], "go\n");
            fflush($worker['pipes'][0]);
            fclose($worker['pipes'][0]);
        }
        unset($worker);

        $wait = $observer->prepare(
            'SELECT COUNT(DISTINCT requesting.trx_mysql_thread_id)
             FROM information_schema.INNODB_LOCK_WAITS waits
             JOIN information_schema.INNODB_TRX requesting ON requesting.trx_id=waits.requesting_trx_id
             JOIN information_schema.INNODB_TRX blocking ON blocking.trx_id=waits.blocking_trx_id
             WHERE requesting.trx_mysql_thread_id IN (?,?) AND blocking.trx_mysql_thread_id=?'
        );
        $deadline = microtime(true) + 8;
        do {
            $wait->execute([$workers[0]['connection'], $workers[1]['connection'], $blockerId]);
            $waiting = (int) $wait->fetchColumn();
            $wait->closeCursor();
            if ($waiting === 2) { break; }
            // Give InnoDB time to update the list of waiting requests.
            usleep(250000);
        } while (microtime(true) < $deadline);
        if ($waiting !== 2) {
            $diagnostics = [];
            foreach ($workers as $i => $worker) {
                $state = $observer->prepare('SELECT STATE FROM information_schema.PROCESSLIST WHERE ID=?');
                $state->execute([$worker['connection']]);
                $connectionState = $state->fetchColumn();
                $state->closeCursor();
                $diagnostics[] = ['worker' => $i + 1, 'state' => $connectionState ?: 'none',
                    'stage' => $readEvent($worker['events'], 'stage')['stage'] ?? 'awaiting_start',
                    'result' => $readEvent($worker['events'], 'result')];
            }
            throw new RuntimeException('Expected two checkout lock waits; observed ' . $waiting . '. Diagnostics: ' . json_encode($diagnostics));
        }
        b3($waiting === 2, 'InnoDB observes both checkout workers waiting on the last-stock row');
        $db->commit();

        $results = [];
        foreach ($workers as $worker) {
            $deadline = microtime(true) + 8;
            do {
                $result = $readEvent($worker['events'], 'result');
                if ($result !== null) { break; }
                usleep(20000);
            } while (microtime(true) < $deadline);
            b3($result !== null, 'Concurrent checkout worker returns a result');
            $results[] = $result;
        }
        $outcomes = array_column($results, 'result');
        sort($outcomes);
        $safeResults = array_map(static fn(array $result): array => [
            'result' => $result['result'] ?? 'missing',
            'exceptionType' => $result['exceptionType'] ?? null,
            'databaseCode' => $result['databaseCode'] ?? null,
        ], $results);
        b3($outcomes === ['ordered', 'out_of_stock'],
            'Exactly one concurrent checkout purchases the last item. Outcomes: ' .
            json_encode($safeResults, JSON_THROW_ON_ERROR));
        b3((int) $db->query('SELECT stock FROM games WHERE id=' . $game)->fetchColumn() === 0,
            'Concurrent checkout reduces stock to zero without overselling');

        $q = $db->prepare('SELECT id,user_id,confirmation FROM orders WHERE user_id IN (?,?)');
        $q->execute(array_column($customers, 'id'));
        $created = $q->fetchAll(PDO::FETCH_ASSOC);
        b3(count($created) === 1, 'Concurrent checkout creates exactly one order, with no losing partial order');
        $q = $db->prepare('SELECT quantity FROM order_items WHERE order_id=? AND game_id=?');
        $q->execute([$created[0]['id'], $game]);
        b3(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)) === [1], 'Winning concurrent order contains exactly one purchased unit');
        $winner = (int) $created[0]['user_id'];
        foreach ($customers as $customer) {
            $q = $db->prepare('SELECT quantity FROM cart_items WHERE user_id=? AND game_id=?');
            $q->execute([$customer['id'], $game]);
            $quantity = $q->fetchColumn();
            b3($customer['id'] === $winner ? $quantity === false : (int) $quantity === 1,
                $customer['id'] === $winner ? 'Winning checkout clears its cart' : 'Losing checkout preserves its cart');
            if ($customer['id'] === $winner) { $winningCustomer = $customer; }
        }
        $repeat = $orders->place($winner, $winningCustomer['address'], $winningCustomer['token'], $winningCustomer['fingerprint'], false);
        b3($repeat === $created[0]['confirmation'], 'Retrying the winning checkout returns the same confirmation');
        b3((int) $db->query('SELECT stock FROM games WHERE id=' . $game)->fetchColumn() === 0,
            'Retrying the winning concurrent order does not decrement stock again');
    } finally {
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                $status = proc_get_status($worker['process']);
                if ($status['running']) { proc_terminate($worker['process']); }
                foreach ($worker['pipes'] as $pipe) {
                    if (is_resource($pipe)) { fclose($pipe); }
                }
                proc_close($worker['process']);
            }
            unlink($worker['events']);
            unlink($worker['errors']);
        }
        if ($db->inTransaction()) { $db->rollBack(); }
    }
}
