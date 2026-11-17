<?php
declare(strict_types=1);

function concurrentOwnership3(PDO $db, PDO $observer, array $connection, int $id, string $oldOwner, string $newOwner, array $booking): array
{
    $process = null;
    $pipes = [];
    $buffer = '';
    $events = [];
    // Windows process pipes do not reliably support nonblocking reads.
    $eventFile = tempnam(sys_get_temp_dir(), 'tq-ownership-events-');
    $offset = 0;
    $readEvent = static function () use (&$buffer, &$events, $eventFile, &$offset): ?array {
        $contents = file_get_contents($eventFile);
        $buffer .= substr($contents, $offset);
        $offset = strlen($contents);
        while (($end = strpos($buffer, "\n")) !== false) {
            $line = substr($buffer, 0, $end);
            $buffer = substr($buffer, $end + 1);
            $events[] = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        }
        return array_shift($events);
    };
    try {
        // Prepare statistics in the isolated test database before taking locks.
        $statistics = $db->query(
            'ANALYZE TABLE reservations, reservation_slots, locations'
        );
        $statistics->fetchAll(PDO::FETCH_ASSOC);
        $statistics->closeCursor();

        $db->beginTransaction();
        $q = $db->prepare('UPDATE reservations SET owner_token=? WHERE id=? AND owner_token=?');
        $q->execute([$newOwner, $id, $oldOwner]);
        b3($q->rowCount() === 1, 'Concurrent fixture holds an uncommitted ownership change');
        $expectedRows = $db->query('SELECT * FROM reservations ORDER BY id')->fetchAll();
        $expectedSlots = $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll();
        $process = proc_open([
            PHP_BINARY, '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'browscap=',
            __DIR__ . '/build3-ownership-worker.php',
        ], [0 => ['pipe','r'], 1 => ['file', $eventFile, 'a'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start ownership worker'); }
        fwrite($pipes[0], json_encode($connection + ['id' => $id, 'owner' => $oldOwner, 'booking' => $booking], JSON_THROW_ON_ERROR) . "\n");
        fclose($pipes[0]);
        $deadline = microtime(true) + 6;
        $ready = null;
        do {
            $ready = $readEvent();
            if ($ready !== null) { break; }
            usleep(20000);
        } while (microtime(true) < $deadline);
        b3(($ready['ready'] ?? false) === true, 'Independent MariaDB PUT worker starts while reassignment is uncommitted');
        // Observe an actual InnoDB lock wait, rather than inferring overlap from a delay.
        $wait = $observer->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON w.requesting_trx_id=t.trx_id WHERE t.trx_mysql_thread_id=?');
        $waiting = false;
            do {
                $wait->execute([$ready['connection']]);
                $waiting = (int) $wait->fetchColumn() > 0;
                $wait->closeCursor();
                if ($waiting) { break; }
                // Allow the cached InnoDB monitoring snapshot to refresh.
                usleep(250000);
            } while (microtime(true) < $deadline);
                if (!$waiting) {
            $workerEvent = $readEvent();
            $workerStatus = proc_get_status($process);

            $stateQuery = $observer->prepare(
                'SELECT STATE
                FROM information_schema.PROCESSLIST
                WHERE ID=?'
            );
            $stateQuery->execute([$ready['connection']]);
            $connectionState = $stateQuery->fetchColumn();
            $stateQuery->closeCursor();

            $transactionQuery = $observer->prepare(
                'SELECT trx_state
                FROM information_schema.INNODB_TRX
                WHERE trx_mysql_thread_id=?'
            );
            $transactionQuery->execute([$ready['connection']]);
            $transactionState = $transactionQuery->fetchColumn();
            $transactionQuery->closeCursor();

            throw new RuntimeException(
                'Lock wait not observed. Worker result: ' .
                ($workerEvent['result'] ?? 'none') .
                '; running: ' . ($workerStatus['running'] ? 'yes' : 'no') .
                '; connection state: ' . ($connectionState ?: 'none') .
                '; transaction state: ' . ($transactionState ?: 'none')
            );
        }

        b3(
            $waiting,
            'InnoDB confirms PUT is blocked by the concurrent ownership-change transaction'
        );
        $db->commit();
        $result = null;
        $deadline = microtime(true) + 6;
        do {
            $result = $readEvent();
            if ($result !== null) { break; }
            usleep(20000);
        } while (microtime(true) < $deadline);
        b3(($result['result'] ?? '') === 'not_found', 'Concurrent PUT rechecks committed ownership and rejects the stale owner');
        b3($db->query('SELECT * FROM reservations ORDER BY id')->fetchAll() === $expectedRows && $db->query('SELECT * FROM reservation_slots ORDER BY reservation_id')->fetchAll() === $expectedSlots, 'Concurrent stale-owner PUT leaves the reassigned row and slots unchanged');
        return ['mode' => 'two PHP processes, independent MariaDB connections', 'overlap' => 'observed InnoDB lock wait before reassignment commit', 'putResult' => $result['result'], 'rowAndSlotsUnchanged' => true];
    } finally {
        if ($db->inTransaction()) { $db->rollBack(); }
        if (is_resource($process)) {
            proc_terminate($process);
            foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            proc_close($process);
        }
        unlink($eventFile);
    }
}
