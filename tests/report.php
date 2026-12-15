<?php
declare(strict_types=1);

// Keep local test runs separate from the course evidence in docs/responses.
function saveTestReport(string $filename, array $report): void
{
    $directory = __DIR__ . '/../var/test-results';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create the test results directory.');
    }

    $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $contents = $json . "\n";
    if (file_put_contents("$directory/$filename", $contents, LOCK_EX) !== strlen($contents)) {
        throw new RuntimeException("Could not save test report $filename.");
    }
}
