<?php

/*
 * Test bootstrap - loads only the fork's own functions (fork/functions/*.php), never ITFlow's
 * functions.php, so the tests need no database and no config.php.
 */

foreach (glob(__DIR__ . '/../functions/*.php') as $fork_function_file) {
    require_once $fork_function_file;
}
