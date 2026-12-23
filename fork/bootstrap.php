<?php

/*
 * Fork bootstrap - loads the fork's functions (fork/functions/*.php) after ITFlow's own.
 * Required once at the end of ITFlow's functions.php (see FORK_CHANGES.md).
 */

foreach (glob(__DIR__ . '/functions/*.php') ?: [] as $fork_function_file) {
    require_once $fork_function_file;
}
unset($fork_function_file);

// A new month's ticket prefix, before anything reads the settings (fork/functions/fork_ticket_numbering.php).
// Does nothing before config.php has opened the connection - includes/inc_set_timezone.php does it then
forkTicketPrefixRefresh();
