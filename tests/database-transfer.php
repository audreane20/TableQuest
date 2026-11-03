<?php
// Included immediately after checkout.php: migrate real synthetic checkout records.
$transferTarget = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
$beforeTransfer = [];
foreach (\App\Model\DatabaseTransfer::TABLES as $table) {
    $beforeTransfer[$table] = $db->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC);
}
$transferCounts = \App\Model\DatabaseTransfer::copy($db, $transferTarget);
check($transferCounts['orders'] > 0, 'Transfer fixture must contain completed orders');
foreach ($beforeTransfer as $table => $rows) {
    check(
        $transferTarget->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC) == $rows,
        'Transfer lost data: ' . $table,
    );
    check(
        $db->query("SELECT * FROM `$table`")->fetchAll(\PDO::FETCH_ASSOC) == $rows,
        'Transfer changed source: ' . $table,
    );
}
$transferredOrders = new \App\Model\OrderModel($transferTarget);
check(
    $transferredOrders->history(null) == (new \App\Model\OrderModel($db))->history(null),
    'Transferred history differs',
);
foreach ($db->query('SELECT user_id,confirmation FROM orders') as $row) {
    check(
        $transferredOrders->find((int) $row['user_id'], $row['confirmation']) ==
            (new \App\Model\OrderModel($db))->find((int) $row['user_id'], $row['confirmation']),
        'Transferred receipt differs',
    );
}
try {
    \App\Model\DatabaseTransfer::copy($db, $transferTarget);
    throw new RuntimeException('Transfer accepted populated target');
} catch (RuntimeException $error) {
    check(str_contains($error->getMessage(), 'not empty'), 'Unexpected transfer rejection');
}
check(
    !$transferTarget->inTransaction() && !$db->inTransaction(),
    'Rejected transfer left transaction open',
);
// A late insert error must roll back accounts and orders copied earlier.
$failedTarget = \App\Model\Database::connect([
    'dsn' => 'sqlite::memory:',
    'db_user' => null,
    'db_password' => null,
]);
$failedTarget->exec(
    "CREATE TRIGGER reject_transfer BEFORE INSERT ON order_items BEGIN SELECT RAISE(ABORT, 'test transfer failure'); END",
);
try {
    \App\Model\DatabaseTransfer::copy($db, $failedTarget);
    throw new RuntimeException('Transfer ignored insert failure');
} catch (\PDOException $error) {
    check(str_contains($error->getMessage(), 'test transfer failure'), 'Unexpected insert failure');
}
check(
    (int) $failedTarget->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0,
    'Failed transfer retained accounts',
);
check(
    (int) $failedTarget->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0,
    'Failed transfer retained orders',
);
