<?php

/*
 * Fork - WhatsApp: works messages the webhook kept but didn't finish (forkWaProcessPending(),
 * fork/functions/fork_whatsapp_glue.php). Listed in includes/cron_jobs.php by forkCronJobs().
 */

// Set working directory to the directory this cron script lives at.
chdir(dirname(__FILE__));

if (php_sapi_name() !== 'cli') {
    die("This script must be run from the command line.\n");
}

// Prevent overlapping runs of this script
$cron_lock_script = __FILE__;
require_once "includes/cron_lock.php";

require_once "../config.php";
require_once "../includes/inc_set_timezone.php";
require_once "../functions.php";

$session_ip = '127.0.0.1';
$session_user_agent = 'cron';
$session_user_id = 0;
$session_name = 'WhatsApp';

if (!forkWaReady()) {
    cronJobStop("WhatsApp needs the database update\n");
}

$fork_wa_done = forkWaProcessPending(200);
echo "WhatsApp: $fork_wa_done message" . ($fork_wa_done === 1 ? '' : 's') . " worked\n";
