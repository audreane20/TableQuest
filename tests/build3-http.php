<?php
declare(strict_types=1);
// This flag tells the Build 2 test to run the extra account checks before stopping the server.
define('TABLEQUEST_BUILD3_HTTP', true);
require_once __DIR__ . '/build3-evidence.php';
require __DIR__ . '/build2-http.php';
