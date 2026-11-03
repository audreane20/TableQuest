<?php
declare(strict_types=1);

// Read-only PHP consumer. Pass the base URL, location ID and date on the command line.
// Example: php bin/php-consumer.php http://localhost/TableQuest/public 1 2026-11-04
$base = rtrim($argv[1] ?? 'http://localhost/TableQuest/public', '/');
$location = $argv[2] ?? '1';
$date = $argv[3] ?? (new DateTimeImmutable('tomorrow', new DateTimeZone('America/Toronto')))->format('Y-m-d');
$url = $base . '/api/v1/outing?' . http_build_query([
    'location' => $location, 'date' => $date, 'time' => '18:00',
]);
$handle = curl_init($url);
curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
$body = curl_exec($handle);
$status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
if ($body === false || $status !== 200) {
    fwrite(STDERR, "The outing request failed with HTTP $status. Check the server and URL.\n");
    exit(1);
}
$outing = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
echo $outing['location']['name'] . ' on ' . $date . "\n";
echo !empty($outing['degraded'])
    ? "Weather unavailable; the local location is still available.\n"
    : 'Weather status: ' . $outing['weather']['status'] . "\n";
