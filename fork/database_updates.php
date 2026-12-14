<?php

/*
 * Fork database updates - run at the end of ITFlow's admin/database_updates.php, once ITFlow's
 * own updates went in without an error. Leans on nothing from functions.php, as that runner does.
 */

defined('FROM_DB_UPDATER') || die("Direct file access is not allowed");

require_once __DIR__ . '/functions/fork_migrations.php';

$fork_migrations_result = forkRunMigrations($mysqli);
if ($fork_migrations_result['error'] !== null) {
    error_log("Fork database update failed at " . $fork_migrations_result['error']);
    if (function_exists('logApp')) {
        logApp('Database Update', 'error', "Fork database update failed at " . $fork_migrations_result['error']);
    }
}
unset($fork_migrations_result);
