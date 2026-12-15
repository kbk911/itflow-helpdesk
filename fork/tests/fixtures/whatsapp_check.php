<?php
// Dev check of the WhatsApp channel against the Meta stand-in on :9001 (meta_mock.php). In the app container: php fork/tests/fixtures/whatsapp_check.php. Wipes WhatsApp messages and makes test contacts - dev only.
chdir('/var/www/html');
require 'config.php';
require 'functions.php';
$session_name = 'Check'; $session_user_id = 1; $session_ip = '127.0.0.1'; $session_user_agent = 'cli';
$q = function ($sql) use ($mysqli) { return mysqli_query($mysqli, $sql); };
$one = function ($sql) use ($q) { $r = mysqli_fetch_row($q($sql)); return $r[0] ?? null; };
$q("UPDATE companies SET company_phone_country_code = '27' WHERE company_id = 1");
$q("DELETE FROM fork_wa_messages"); $q("DELETE FROM fork_wa_client_settings"); $q("DELETE FROM fork_wa_contact_allowed"); $q("DELETE FROM notifications");
$q("DELETE FROM contacts WHERE contact_name IN ('Thandi Acme','Ben Beta','Sam Acme','Sam Beta','Lindiwe Acme')");
$q("INSERT INTO contacts SET contact_name = 'Thandi Acme', contact_client_id = 1, contact_mobile = '082 123 4567'");
$thandi = mysqli_insert_id($mysqli);
$q("INSERT INTO contacts SET contact_name = 'Ben Beta', contact_client_id = 2, contact_mobile = '083 555 0000'");
$q("INSERT INTO contacts SET contact_name = 'Sam Acme', contact_client_id = 1, contact_mobile = '084 111 2222'");
$q("INSERT INTO contacts SET contact_name = 'Sam Beta', contact_client_id = 2, contact_phone = '+27 84 111 2222'");
$q("INSERT INTO contacts SET contact_name = 'Lindiwe Acme', contact_client_id = 1, contact_email = 'l@example.com'");
$lindiwe = mysqli_insert_id($mysqli);
forkWaSaveSettings(['enabled' => 1, 'phone_number_id' => '123456', 'display_number' => '+27 82 000 0000', 'token' => 'test-token', 'app_secret' => 'appsecret',
    'verify_token' => 'verify-me', 'graph_url' => 'http://127.0.0.1:9001/v23.0']);
forkWaClientSave(1, true, true, []);

$post = function (array $value, string $secret = 'appsecret') {
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => 'W', 'changes' => [['field' => 'messages', 'value' => $value]]]]]);
    $ch = curl_init('http://localhost/api/whatsapp/meta.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Hub-Signature-256: sha256=' . hash_hmac('sha256', $body, $secret)]]);
    $out = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    usleep(700000);
    return "$code $out";
};
$msg = function ($id, $from, $text, $extra = []) {
    return ['contacts' => [['profile' => ['name' => 'WA ' . $from], 'wa_id' => $from]], 'messages' => [array_merge(['from' => $from, 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $text]], $extra)]];
};
$check = function ($label, $ok) { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; };

$g = file_get_contents('http://localhost/api/whatsapp/meta.php?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=987');
$check('verify answers the challenge', $g === '987');
$bad = @file_get_contents('http://localhost/api/whatsapp/meta.php?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=987');
$check('wrong verify token refused', $bad === false);
$check('bad signature is 401, nothing kept', str_starts_with($post($msg('wamid.bad', '27821234567', 'x'), 'wrong'), '401') && $one("SELECT COUNT(*) FROM fork_wa_messages") == 0);

echo $post($msg('wamid.A1', '27821234567', "Printer is down\nIn reception")), "\n";
$t1 = intval($one("SELECT msg_ticket_id FROM fork_wa_messages WHERE msg_wamid = 'wamid.A1'"));
$check('known contact opens a WhatsApp ticket on their client', $t1 && $one("SELECT CONCAT(ticket_source,'|',ticket_client_id,'|',ticket_contact_id,'|',ticket_subject) FROM tickets WHERE ticket_id = $t1") === "WhatsApp|1|$thandi|Printer is down");
$check('they got the ticket number back', $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_direction = 'out' AND msg_kind = 'acknowledge' AND msg_status = 'sent' AND msg_ticket_id = $t1") == 1);
$post($msg('wamid.A1', '27821234567', "Printer is down\nIn reception"));
$check('Meta sending it again keeps one', $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_wamid = 'wamid.A1'") == 1 && $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_ticket_id = $t1 AND msg_direction = 'in'") == 1);

$post($msg('wamid.A2', '27821234567', '', ['type' => 'image', 'image' => ['id' => 'MEDIA77', 'mime_type' => 'image/png', 'caption' => 'The error'], 'text' => null]));
$r2 = intval($one("SELECT msg_ticket_reply_id FROM fork_wa_messages WHERE msg_wamid = 'wamid.A2'"));
$check('next message is a client reply on the same ticket', $r2 && $one("SELECT CONCAT(ticket_reply_type,'|',ticket_reply_ticket_id) FROM ticket_replies WHERE ticket_reply_id = $r2") === "Client|$t1");
$check('its photo is on the reply', $one("SELECT COUNT(*) FROM ticket_attachments WHERE ticket_attachment_reply_id = $r2") == 1);
$file = $one("SELECT ticket_attachment_reference_name FROM ticket_attachments WHERE ticket_attachment_reply_id = $r2");
$check('the photo file is saved', $file && filesize("uploads/tickets/$t1/$file") > 50);

$post($msg('wamid.U1', '27719998888', 'Hi who do I talk to'));
$post($msg('wamid.U2', '27719998888', 'Hello?'));
$check('unknown number waits, unmatched', $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_number = '27719998888' AND msg_status = 'unmatched'") == 2);
$check('they are asked who they are once', $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_number = '27719998888' AND msg_kind = 'ask_who'") == 1);
$check('techs are told once', $one("SELECT COUNT(*) FROM notifications WHERE notification_type = 'WhatsApp' AND notification LIKE '%27 71%'") >= 1);

$post($msg('wamid.S1', '27841112222', 'Sam here'));
$check('number at two clients waits, nobody guesses', $one("SELECT msg_status FROM fork_wa_messages WHERE msg_wamid = 'wamid.S1'") === 'unmatched' && $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_number = '27841112222' AND msg_direction = 'out'") == 0);

$post($msg('wamid.B1', '27835550000', 'Bakery till broken'));
$check('contact whose client is off waits as not_allowed', $one("SELECT msg_status FROM fork_wa_messages WHERE msg_wamid = 'wamid.B1'") === 'not_allowed');

$link = forkWaLink(intval($one("SELECT msg_id FROM fork_wa_messages WHERE msg_wamid = 'wamid.U1'")), $lindiwe, 1);
$check('linking opens their ticket with both messages', $link && $one("SELECT COUNT(*) FROM fork_wa_messages WHERE msg_number = '27719998888' AND msg_direction = 'in' AND msg_ticket_id = $link") == 2 && $one("SELECT COUNT(*) FROM ticket_replies WHERE ticket_reply_ticket_id = $link") == 1);
$check('the contact now has the number', smsNumber($one("SELECT contact_mobile FROM contacts WHERE contact_id = $lindiwe"), $one("SELECT contact_mobile_country_code FROM contacts WHERE contact_id = $lindiwe")) === '27719998888');

// Out
$ticket = ticketRow($t1);
$q("INSERT INTO ticket_replies SET ticket_reply = '<p>Restarted the <b>spooler</b>.</p><p>Try now</p>', ticket_reply_type = 'Public', ticket_reply_time_worked = '00:00:00', ticket_reply_by = 1, ticket_reply_ticket_id = $t1");
$rid = mysqli_insert_id($mysqli);
$sent = forkWaTicketReplySend($ticket, $rid, '<p>Restarted the <b>spooler</b>.</p><p>Try now</p>', 1);
$check('reply within 24h goes as words', $sent['ok'] && $sent['mode'] === 'text' && $one("SELECT msg_body FROM fork_wa_messages WHERE msg_ticket_reply_id = $rid") === "Restarted the spooler.\nTry now");
$wamid = $one("SELECT msg_wamid FROM fork_wa_messages WHERE msg_ticket_reply_id = $rid");
$post(['statuses' => [['id' => $wamid, 'status' => 'read', 'timestamp' => '1']]]);
$post(['statuses' => [['id' => $wamid, 'status' => 'delivered', 'timestamp' => '1']]]);
$check('read stays read after a late delivered', $one("SELECT msg_status FROM fork_wa_messages WHERE msg_ticket_reply_id = $rid") === 'read');
$check('the reply shows it was read', str_contains(forkWaReplyStateHtml($rid), 'Read on WhatsApp'));

$q("UPDATE fork_wa_messages SET msg_sent_at = NOW() - INTERVAL 25 HOUR, msg_created_at = NOW() - INTERVAL 25 HOUR WHERE msg_number = '27821234567' AND msg_direction = 'in'");
$q("INSERT INTO ticket_replies SET ticket_reply = 'Any luck?', ticket_reply_type = 'Public', ticket_reply_time_worked = '00:00:00', ticket_reply_by = 1, ticket_reply_ticket_id = $t1");
$rid2 = mysqli_insert_id($mysqli);
$sent2 = forkWaTicketReplySend($ticket, $rid2, 'Any luck?', 1);
$check('reply after 25h goes as the template with the ticket number', $sent2['ok'] && $sent2['mode'] === 'template' && str_contains($one("SELECT msg_body FROM fork_wa_messages WHERE msg_ticket_reply_id = $rid2"), ticketReference($ticket)));
$check('the ticket history says so', $one("SELECT COUNT(*) FROM ticket_history WHERE ticket_history_ticket_id = $t1 AND ticket_history_description LIKE '%template%'") == 1);
$check('internal-only tickets: a non-WhatsApp ticket sends nothing', forkWaTicketReplySend(ticketRow(1), 0, 'x', 1) === null);

$fail = forkWaSend('27000000000', forkWaTextPayload('27000000000', 'x'), ['ticket_reply_id' => 999999]);
$check('Meta error is kept and shown', !$fail['ok'] && str_contains(forkWaReplyStateHtml(999999), '24 hours'));
$c = forkWaMonthCount(date('Y-m'));
$check('month count splits words and templates', $c['service'] >= 3 && $c['template'] == 1);
echo "month: ", json_encode($c), "\n";
