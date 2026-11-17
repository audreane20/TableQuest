<?php
declare(strict_types=1);

function concurrentBooking3(
    PDO $db,
    PDO $observer,
    array $connection,
    array $booking
): void {
    $model = new App\Model\ReservationModel($db);
    $booking = array_replace($booking, [
        'date' => date('Y-m-d', strtotime('+41 days')),
        'time' => '12:00',
        'seating' => 'indoor',
    ]);

    $prefix = 'scarcity-' . bin2hex(random_bytes(5));
    $workers = [];

    // Four occupied indoor tables leave exactly one available.
    for ($i = 0; $i < 4; $i++) {
        $model->book($booking, "$prefix-fixture-$i");
    }

    b3(
        count($model->available(
            (int) $booking['location_id'],
            $booking['seating'],
            $booking['date'],
            $booking['time']
        )) === 1,
        'Concurrent booking fixture has exactly one remaining table'
    );

    $statistics = $db->query(
        'ANALYZE TABLE reservations, reservation_slots, locations'
    );
    $statistics->fetchAll();
    $statistics->closeCursor();

    $readEvent = static function (
        string $file,
        string $field
    ): ?array {
        $contents = (string) file_get_contents($file);
        $lines = explode("\n", $contents);

        // Ignore an incomplete final line while the worker is writing.
        array_pop($lines);

        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }

            $event = json_decode($line, true, 32, JSON_THROW_ON_ERROR);

            if (array_key_exists($field, $event)) {
                return $event;
            }
        }

        return null;
    };

    try {
        $available = $model->available(
            (int) $booking['location_id'],
            $booking['seating'],
            $booking['date'],
            $booking['time']
        );
        $fixture = $model->history("$prefix-fixture-0")[0];

        $db->beginTransaction();

        // This uncommitted claim blocks inserts for the exact remaining slot.
        // Other connections' availability reads cannot see the claim yet.
        $claim = $db->prepare(
            'INSERT INTO reservation_slots (
                location_id, table_number, seating,
                booking_date, booking_time, reservation_id
             ) VALUES (?,?,?,?,?,?)'
        );
        $claim->execute([
            $booking['location_id'],
            $available[0],
            $booking['seating'],
            $booking['date'],
            $booking['time'],
            $fixture['id'],
        ]);

        $blockerId = (int) $db->query(
            'SELECT CONNECTION_ID()'
        )->fetchColumn();

        for ($i = 0; $i < 2; $i++) {
            $events = tempnam(sys_get_temp_dir(), 'tq-book-events-');
            $errors = tempnam(sys_get_temp_dir(), 'tq-book-errors-');
            $pipes = [];

            $process = proc_open([
                PHP_BINARY,
                '-d', 'extension_dir=' . ini_get('extension_dir'),
                '-d', 'browscap=',
                __DIR__ . '/build3-booking-worker.php',
            ], [
                0 => ['pipe', 'r'],
                1 => ['file', $events, 'a'],
                2 => ['file', $errors, 'a'],
            ], $pipes);

            $workers[] = [
                'process' => $process,
                'pipes' => $pipes,
                'events' => $events,
                'errors' => $errors,
            ];

            if (!is_resource($process)) {
                throw new RuntimeException('Cannot start booking worker');
            }

            fwrite($pipes[0], json_encode(
                $connection + [
                    'booking' => $booking,
                    'owner' => "$prefix-worker-$i",
                ],
                JSON_THROW_ON_ERROR
            ) . "\n");
            fflush($pipes[0]);
        }

        foreach ($workers as &$worker) {
            $deadline = microtime(true) + 8;
            $ready = null;

            do {
                $ready = $readEvent($worker['events'], 'ready');
                if ($ready !== null) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);

            b3(
                ($ready['ready'] ?? false) === true,
                'Independent booking worker is ready'
            );

            $worker['connection'] = $ready['connection'];
        }
        unset($worker);

        // Release both workers only after both have connected.
        foreach ($workers as &$worker) {
            fwrite($worker['pipes'][0], "go\n");
            fflush($worker['pipes'][0]);
            fclose($worker['pipes'][0]);
        }
        unset($worker);

        $wait = $observer->prepare(
            'SELECT COUNT(DISTINCT requesting.trx_mysql_thread_id)
             FROM information_schema.INNODB_LOCK_WAITS waits
             JOIN information_schema.INNODB_TRX requesting
               ON requesting.trx_id=waits.requesting_trx_id
             JOIN information_schema.INNODB_TRX blocking
               ON blocking.trx_id=waits.blocking_trx_id
             WHERE requesting.trx_mysql_thread_id IN (?,?)
               AND blocking.trx_mysql_thread_id=?'
        );

        $deadline = microtime(true) + 8;
        $waiting = 0;

        do {
            $wait->execute([
                $workers[0]['connection'],
                $workers[1]['connection'],
                $blockerId,
            ]);
            $waiting = (int) $wait->fetchColumn();
            $wait->closeCursor();

            if ($waiting === 2) {
                break;
            }

            // InnoDB's monitoring snapshot needs >100 ms idle between reads.
            // Faster polling can keep returning the same pre-wait snapshot.
            usleep(250000);
        } while (microtime(true) < $deadline);

        if ($waiting !== 2) {
            $diagnostics = [];
            foreach ($workers as $index => $worker) {
                $state = $observer->prepare(
                    'SELECT STATE, INFO FROM information_schema.PROCESSLIST WHERE ID=?'
                );
                $state->execute([$worker['connection']]);
                $row = $state->fetch(PDO::FETCH_ASSOC);
                $state->closeCursor();
                // Report only a statement/table label, never SQL values or credentials.
                $statement = 'none';
                if (preg_match('/^\s*(SELECT|INSERT|UPDATE|DELETE)\b/i', (string) ($row['INFO'] ?? ''), $verb)) {
                    $statement = strtoupper($verb[1]);
                    if (preg_match('/\b(?:FROM|INTO|UPDATE)\s+`?(reservations|reservation_slots|locations)`?\b/i', (string) $row['INFO'], $table)) {
                        $statement .= ':' . strtolower($table[1]);
                    }
                }
                $transaction = $observer->prepare(
                    'SELECT trx_state FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id=?'
                );
                $transaction->execute([$worker['connection']]);
                $transactionState = $transaction->fetchColumn();
                $transaction->closeCursor();
                $resultEvent = $readEvent($worker['events'], 'result');
                $stageEvent = $readEvent($worker['events'], 'stage');
                $processState = proc_get_status($worker['process']);
                $diagnostics[] = [
                    'worker' => $index + 1,
                    'running' => $processState['running'],
                    'stage' => $stageEvent['stage'] ?? 'awaiting_start',
                    'result' => $resultEvent['result'] ?? 'pending',
                    'databaseCode' => $resultEvent['databaseCode'] ?? null,
                    'exceptionType' => $resultEvent['exceptionType'] ?? null,
                    'state' => $row['STATE'] ?? 'disconnected',
                    'statement' => $statement,
                    'transaction' => $transactionState ?: 'none',
                ];
            }
            throw new RuntimeException('Expected two booking lock waits; observed ' . $waiting . '. Diagnostics: ' . json_encode($diagnostics, JSON_THROW_ON_ERROR));
        }

        b3(
            $waiting === 2,
            'InnoDB observes both booking workers waiting before lock release'
        );

        // Remove the temporary claim and release both waiting workers.
        $db->rollBack();

        $outcomes = [];

        foreach ($workers as $worker) {
            $deadline = microtime(true) + 8;
            $result = null;

            do {
                $result = $readEvent($worker['events'], 'result');
                if ($result !== null) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);

            b3(
                $result !== null,
                'Concurrent booking worker returns a result'
            );

            $outcomes[] = $result['result'];
        }

        sort($outcomes);

        b3(
            $outcomes === ['booked', 'fully_booked'],
            'Exactly one worker books the last table'
        );

        $rows = $db->prepare(
            'SELECT id FROM reservations WHERE owner_token IN (?,?)'
        );
        $rows->execute([
            "$prefix-worker-0",
            "$prefix-worker-1",
        ]);
        $ids = $rows->fetchAll(PDO::FETCH_COLUMN);

        b3(
            count($ids) === 1,
            'Losing booking leaves no reservation row'
        );

        $slots = $db->prepare(
            'SELECT COUNT(*) FROM reservation_slots
             WHERE reservation_id=?'
        );
        $slots->execute([$ids[0]]);

        b3(
            (int) $slots->fetchColumn() === 1,
            'Winning booking owns exactly one table slot'
        );
    } finally {
        // Stop workers before releasing a lock after a failed assertion.
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                $status = proc_get_status($worker['process']);

                if ($status['running']) {
                    proc_terminate($worker['process']);
                }

                foreach ($worker['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }

                proc_close($worker['process']);
            }

            unlink($worker['events']);
            unlink($worker['errors']);
        }

        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}
