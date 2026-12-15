<?php

/*
 * Fork - Meta's WhatsApp Cloud API webhook (fork/functions/fork_whatsapp_glue.php, forkWaWebhook()).
 * GET: Meta checking the address with our verify token. POST: messages and delivery statuses, signed
 * with the app secret (X-Hub-Signature-256). New messages are kept, Meta is answered, then they are
 * worked - and by the WhatsApp cron job should this run stop short.
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../functions.php';
require_once __DIR__ . '/../../includes/inc_set_timezone.php';
require_once __DIR__ . '/../../includes/load_global_settings.php';

// logAudit() reads these
$session_ip = escapeSql(getIP());
$session_user_agent = escapeSql($_SERVER['HTTP_USER_AGENT'] ?? '');
$session_user_id = 0;
$session_name = 'WhatsApp';

$fork_wa_answer = forkWaWebhook((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_GET, (string) file_get_contents('php://input'), (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''));

// Answered now - Meta waits a few seconds at most, and sends again what it thinks failed
ignore_user_abort(true);
http_response_code($fork_wa_answer['status']);
header('Content-Type: text/plain');
header('Cache-Control: no-store');
header('Content-Length: ' . strlen($fork_wa_answer['body']));
header('Connection: close');
echo $fork_wa_answer['body'];
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    @ob_end_flush();
    flush();
}

if ($fork_wa_answer['new'] > 0) {
    forkWaProcessPending();
}
