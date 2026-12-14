<?php

/*
 * Apply the fork's pending database migrations from the command line:
 *   php fork/scripts/migrate.php
 * Prints each one it applied; exits 1 when one fails.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(__DIR__ . '/../..');
require_once 'config.php';
require_once 'functions.php';

$result = forkRunMigrations($mysqli);
foreach ($result['applied'] as $name) {
    echo "Applied $name\n";
}
if (!$result['applied'] && $result['error'] === null) {
    echo "Nothing to apply\n";
}
if ($result['error'] !== null) {
    fwrite(STDERR, "Failed at " . $result['error'] . "\n");
    exit(1);
}
