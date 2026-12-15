<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Model\Database;
use App\Model\LocationModel;
use App\Model\OrderModel;
use App\Model\PayloadSchema;

$dsn = getenv('TABLEQUEST_DISPOSABLE_DSN') ?: 'sqlite::memory:';
if ($dsn !== 'sqlite::memory:' && !preg_match('/^mysql:.*;dbname=tablequest_payload_test(?:;|$)/', $dsn)) {
    throw new RuntimeException('Use an empty disposable database named tablequest_payload_test.');
}
$db = new PDO($dsn, getenv('TABLEQUEST_TEST_USER') ?: null, getenv('TABLEQUEST_TEST_PASSWORD') ?: null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$sqlite = $dsn === 'sqlite::memory:';
if (!$sqlite && $db->query('SHOW TABLES')->fetchColumn() !== false) {
    throw new RuntimeException('The test database must be empty.');
}
// Work backwards from the current schema to test a database that still has JSON columns.
$schema = file_get_contents(__DIR__ . '/../db/tablequest-phpmyadmin.sql');
$schema = preg_replace('/^ (?:contact_\w+|name|area|address|color|patio|`accessible`) (?:LONGTEXT|TEXT|INTEGER),\R/m',
    '', $schema);
$schema = str_replace('CREATE TABLE IF NOT EXISTS locations (', "CREATE TABLE IF NOT EXISTS locations (\n data TEXT NOT NULL,", $schema);
$schema = str_replace('CREATE TABLE IF NOT EXISTS orders (', "CREATE TABLE IF NOT EXISTS orders (\n details TEXT NOT NULL,", $schema);
if ($sqlite) {
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec(Database::sqliteSchema($schema));
} else {
    $db->exec(preg_replace('/^\s*(?:CREATE DATABASE|USE\b)[^;]*;/mi', '', $schema));
}
$db->exec("INSERT INTO users (id,name,email,password_hash,owner_token) VALUES (5,'Test','history@example.test','unused','test-owner')");
$location = ['id' => 1, 'name' => 'Café', 'area' => 'Québec', 'address' => '1 rue des Jeux',
    'color' => 'sage', 'patio' => false, 'accessible' => true, 'latitude' => 46.813878, 'longitude' => -71.207981];
$insertLocation = $db->prepare('INSERT INTO locations (id,data,deleted) VALUES (?,?,?)');
$insertLocation->execute([8, json_encode($location, JSON_THROW_ON_ERROR), 0]);
$insertLocation->execute([9, json_encode($location, JSON_THROW_ON_ERROR), 1]);
$details = array_fill_keys(array_keys(PayloadSchema::ORDER), '');
$details = array_replace($details, ['name' => 'Zoé Test', 'email' => 'history@example.test',
    'language' => 'fr', 'billing_same' => '0', 'billing_address' => '99 rue Exemple',
    'method' => 'delivery', 'comments' => "Sans noix\nMerci"]);
$insertOrder = $db->prepare("INSERT INTO orders (id,user_id,confirmation,checkout_token,details,status,tracking,updated_at,subtotal,discount,shipping,tax,total) VALUES (?,5,?,?,?,'Shipped','TRACK-1','2026-01-01 12:00:00',1000,0,200,100,1300)");
$insertOrder->execute([42, 'TQ-OLD', 'old-token', json_encode($details, JSON_THROW_ON_ERROR)]);
$insertOrder->execute([43, 'TQ-OLDER', 'older-token', '{"method":"pickup","language":"en"}']);
$db->exec("INSERT INTO order_items VALUES (42,7,'Historical name',1000,1)");
$db->exec("INSERT INTO order_notifications (order_id,recipient_id,kind,email,status) VALUES (42,5,'customer','history@example.test','sent')");
$db->exec("UPDATE orders SET details='{\"unexpected\":[]}' WHERE id=43");

function verifyPayload(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

try {
    PayloadSchema::migrate($db);
    throw new RuntimeException('Unknown field accepted');
} catch (RuntimeException $error) {
    verifyPayload(str_contains($error->getMessage(), 'Unrecognized payload'), 'Unexpected migration error');
}
verifyPayload($db->query('SELECT COUNT(data) FROM locations')->fetchColumn() == 2, 'Validation changed locations');
$db->exec("UPDATE orders SET details='{\"method\":\"pickup\",\"language\":\"en\"}' WHERE id=43");
verifyPayload(PayloadSchema::migrate($db) === ['locations' => 2, 'orders' => 2], 'Migration counts changed');
PayloadSchema::requireNormalized($db);
verifyPayload(PayloadSchema::migrate($db) === [], 'Migration should be safe to rerun');
verifyPayload(LocationModel::find($db, 8) == array_replace($location, ['id' => 8]), 'Location changed');
verifyPayload(LocationModel::find($db, 9) === null && $db->query('SELECT deleted FROM locations WHERE id=9')->fetchColumn() == 1,
    'Deleted location lost');
verifyPayload(LocationModel::save($db, null, $location) > 9, 'Location ID sequence regressed');
$orders = new OrderModel($db);
$order = $orders->find(5, 'TQ-OLD');
verifyPayload($order['details'] === $details && $order['id'] == 42, 'Receipt details changed');
verifyPayload($order['tracking'] === 'TRACK-1' && $order['status'] === 'Shipped' &&
    $order['updated_at'] === '2026-01-01 12:00:00' && $order['checkout_token'] === 'old-token' &&
    $order['total'] == 1300, 'Historical metadata changed');
verifyPayload($order['items'][0]['name'] === 'Historical name' && $order['notifications'][0]['status'] === 'sent',
    'Related receipt rows changed');
verifyPayload($orders->find(5, 'TQ-OLDER')['details'] === ['method' => 'pickup', 'language' => 'en'],
    'Older sparse receipt changed');
echo 'Payload migration verified on ' . $db->getAttribute(PDO::ATTR_DRIVER_NAME) . PHP_EOL;
