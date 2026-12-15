<?php

/*
 * Fork - the WhatsApp channel's parts that touch the database and Meta (fork_whatsapp.php has the pure
 * ones, and says how it fits together). Modelled on ITFlow's texts (functions/sms.php), in tables of
 * its own (fork/database/F0003_whatsapp.php) so the two never collide. Tickets it opens have
 * ticket_source 'WhatsApp'.
 */

const FORK_WA_CONVERSATION_DAYS = 30;

/** Whether the WhatsApp tables are there. */
function forkWaReady(): bool
{
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) mysqli_num_rows(mysqli_query($mysqli, "SHOW TABLES LIKE 'fork_wa_settings'"));
    }
    return $ready;
}

/** The settings row - defaults when there is none yet. $fresh after a change. */
function forkWaSettings(bool $fresh = false): array
{
    global $mysqli;
    static $settings = null;
    if ($fresh || $settings === null) {
        $settings = (forkWaReady() ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_wa_settings WHERE wa_id = 1")) : null) ?: [
            'wa_enabled' => 0, 'wa_phone_number_id' => '', 'wa_display_number' => '', 'wa_token' => '', 'wa_app_secret' => '', 'wa_verify_token' => '',
            'wa_graph_url' => 'https://graph.facebook.com/v23.0', 'wa_template_language' => 'en', 'wa_template_update' => 'ticket_update',
            'wa_template_unknown' => 'unknown_sender', 'wa_last_inbound_at' => null,
        ];
    }
    return $settings;
}

/** A sealed setting, opened - token or app_secret. */
function forkWaSecret(string $field): string
{
    return secretOpen((string) (forkWaSettings()["wa_$field"] ?? ''), 'fork_whatsapp');
}

/** Whether replies can go out: turned on, with a number id and token. */
function forkWaSends(): bool
{
    $settings = forkWaSettings();
    return intval($settings['wa_enabled']) === 1 && $settings['wa_phone_number_id'] !== '' && forkWaSecret('token') !== '';
}

/** Our webhook's address, for Meta's app settings. */
function forkWaWebhookUrl(): string
{
    global $config_base_url;
    return "https://$config_base_url/api/whatsapp/meta.php";
}

/** Saves the settings form. Token and app secret are kept as they are when left blank. */
function forkWaSaveSettings(array $in): void
{
    global $mysqli;
    $settings = forkWaSettings(true);
    $graph = rtrim(trim((string) ($in['graph_url'] ?? $settings['wa_graph_url'])), '/');
    if (!preg_match('#^https?://[^\s/]+(/[^\s]*)?$#i', $graph)) {
        $graph = 'https://graph.facebook.com/v23.0';
    }
    $set = [
        'wa_enabled' => !empty($in['enabled']) ? 1 : 0,
        'wa_phone_number_id' => preg_replace('/\D/', '', (string) ($in['phone_number_id'] ?? '')),
        'wa_display_number' => mb_substr(trim((string) ($in['display_number'] ?? '')), 0, 32),
        'wa_verify_token' => (string) ($in['verify_token'] ?? '') !== '' ? mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $in['verify_token']), 0, 64) : ($settings['wa_verify_token'] ?: bin2hex(random_bytes(16))),
        'wa_graph_url' => $graph,
        'wa_template_language' => preg_replace('/[^A-Za-z_]/', '', (string) ($in['template_language'] ?? 'en')) ?: 'en',
        'wa_template_update' => preg_replace('/[^a-z0-9_]/', '', (string) ($in['template_update'] ?? 'ticket_update')) ?: 'ticket_update',
        'wa_template_unknown' => preg_replace('/[^a-z0-9_]/', '', (string) ($in['template_unknown'] ?? 'unknown_sender')) ?: 'unknown_sender',
    ];
    foreach (['token', 'app_secret'] as $field) {
        if (trim((string) ($in[$field] ?? '')) !== '') {
            $set["wa_$field"] = secretSeal(trim((string) $in[$field]), 'fork_whatsapp');
        }
    }
    $sql = [];
    foreach ($set as $column => $value) {
        $sql[] = "$column = '" . escapeSql((string) $value) . "'";
    }
    mysqli_query($mysqli, "INSERT INTO fork_wa_settings SET wa_id = 1, " . implode(', ', $sql) . " ON DUPLICATE KEY UPDATE " . implode(', ', $sql));
    forkWaSettings(true);
}

/**
 * A call to the Cloud API - $path under the Graph address, or a full media address. JSON in and out.
 * ['ok', 'code', 'json', 'body', 'type', 'error'].
 */
function forkWaHttp(string $method, string $path, ?array $body = null, int $timeout = 20, int $max_bytes = 2097152): array
{
    $settings = forkWaSettings();
    $url = preg_match('#^https?://#', $path) ? $path : $settings['wa_graph_url'] . '/' . ltrim($path, '/');
    $data = '';
    $ch = curl_init($url);
    $headers = ['Authorization: Bearer ' . forkWaSecret('token')];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT => 'ITFlow',
        CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$data, $max_bytes) {
            $data .= $chunk;
            return strlen($data) > $max_bytes ? 0 : strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    $type = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
    $curl_error = curl_error($ch);
    curl_close($ch);
    if (strlen($data) > $max_bytes) {
        return ['ok' => false, 'code' => $code, 'json' => null, 'body' => '', 'type' => $type, 'error' => 'too big - over ' . round($max_bytes / 1048576) . ' MB'];
    }
    $json = json_decode($data, true);
    if (!$ok && $code === 0) {
        return ['ok' => false, 'code' => 0, 'json' => null, 'body' => '', 'type' => '', 'error' => "Meta can't be reached - $curl_error"];
    }
    if ($code < 200 || $code >= 300) {
        $meta = is_array($json['error'] ?? null) ? $json['error'] : [];
        $words = trim(($meta['code'] ?? '') . ' ' . ($meta['error_data']['details'] ?? $meta['message'] ?? ''));
        return ['ok' => false, 'code' => $code, 'json' => $json, 'body' => $data, 'type' => $type, 'error' => $words !== '' ? $words : "Meta answered $code"];
    }
    return ['ok' => true, 'code' => $code, 'json' => $json, 'body' => $data, 'type' => $type, 'error' => ''];
}

/*
 * ------------------------------------------------------------------ In: the webhook
 */

/** The webhook (api/whatsapp/meta.php): ['status' => HTTP code, 'body' => what to answer, 'new' => how many new messages]. */
function forkWaWebhook(string $method, array $query, string $raw_body, string $signature): array
{
    global $mysqli;
    if (!forkWaReady()) {
        return ['status' => 503, 'body' => 'not set up', 'new' => 0];
    }
    $settings = forkWaSettings();
    if ($method === 'GET') {
        $challenge = forkWaVerify($query, (string) $settings['wa_verify_token']);
        return $challenge === null ? ['status' => 403, 'body' => 'forbidden', 'new' => 0] : ['status' => 200, 'body' => $challenge, 'new' => 0];
    }
    if ($method !== 'POST') {
        return ['status' => 405, 'body' => 'method not allowed', 'new' => 0];
    }
    if (!forkWaSignatureOk($raw_body, $signature, forkWaSecret('app_secret'))) {
        return ['status' => 401, 'body' => 'bad signature', 'new' => 0];
    }
    $parsed = forkWaParse(json_decode($raw_body, true) ?: []);
    $new = 0;
    foreach ($parsed['messages'] as $message) {
        // Meta sends again what it thinks failed - its wamid is kept once
        mysqli_query($mysqli, "INSERT IGNORE INTO fork_wa_messages SET msg_wamid = '" . escapeSql($message['wamid']) . "', msg_direction = 'in',
            msg_number = '" . escapeSql($message['from']) . "', msg_name = '" . escapeSql($message['name']) . "', msg_kind = '" . escapeSql($message['kind']) . "',
            msg_body = '" . escapeSql($message['body']) . "', msg_media_id = '" . escapeSql($message['media_id']) . "', msg_media_type = '" . escapeSql($message['media_type']) . "',
            msg_filename = '" . escapeSql($message['filename']) . "', msg_status = 'pending',
            msg_sent_at = " . ($message['sent_at'] ? "FROM_UNIXTIME(" . intval($message['sent_at']) . ")" : 'NULL'));
        $new += mysqli_affected_rows($mysqli) > 0 ? 1 : 0;
    }
    if ($parsed['messages']) {
        mysqli_query($mysqli, "UPDATE fork_wa_settings SET wa_last_inbound_at = NOW() WHERE wa_id = 1");
    }
    foreach ($parsed['statuses'] as $status) {
        $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT msg_id, msg_status FROM fork_wa_messages WHERE msg_wamid = '" . escapeSql($status['wamid']) . "' AND msg_direction = 'out'"));
        if ($row) {
            $next = forkWaNextStatus((string) $row['msg_status'], $status['status']);
            mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = '" . escapeSql($next) . "'" . ($next === 'failed' && $status['error'] !== '' ? ", msg_error = '" . escapeSql(mb_substr($status['error'], 0, 500)) . "'" : '') . " WHERE msg_id = " . intval($row['msg_id']));
        }
    }
    return ['status' => 200, 'body' => 'ok', 'new' => $new];
}

/** Works the messages waiting - from the webhook once it has answered, and each minute by the cron job. How many. */
function forkWaProcessPending(int $max = 50): int
{
    global $mysqli;
    if (!forkWaReady()) {
        return 0;
    }
    $done = 0;
    $sql = mysqli_query($mysqli, "SELECT * FROM fork_wa_messages WHERE msg_direction = 'in' AND msg_status = 'pending' ORDER BY msg_id LIMIT " . intval($max));
    while ($row = mysqli_fetch_assoc($sql)) {
        // Claimed first - the webhook and the cron job never both work one
        mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'working' WHERE msg_id = " . intval($row['msg_id']) . " AND msg_status = 'pending'");
        if (mysqli_affected_rows($mysqli) !== 1) {
            continue;
        }
        try {
            forkWaInbound($row);
        } catch (Throwable $e) {
            mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'unmatched', msg_error = '" . escapeSql(mb_substr('Not worked: ' . $e->getMessage(), 0, 500)) . "' WHERE msg_id = " . intval($row['msg_id']));
        }
        $done++;
    }
    // One left half-worked by a run that died - tried again after ten minutes
    mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'pending' WHERE msg_status = 'working' AND msg_updated_at < NOW() - INTERVAL 10 MINUTE");
    return $done;
}

/** A number as it reads - +27 82 123 4567. */
function forkWaNumberText(string $digits): string
{
    return function_exists('smsNumberText') ? smsNumberText($digits) : "+$digits";
}

/** The contacts with a WhatsApp number - matched as texts match them (smsContactsFor()). */
function forkWaContactsFor(string $digits): array
{
    $number = smsNumber('+' . $digits);
    return $number !== '' ? smsContactsFor($number) : [];
}

/** The open WhatsApp ticket a number is on - the last one a message went on, in FORK_WA_CONVERSATION_DAYS - or null. */
function forkWaConversationTicket(string $digits): ?array
{
    global $mysqli;
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT ticket_id, ticket_client_id, ticket_contact_id, ticket_closed_at FROM fork_wa_messages
        JOIN tickets ON ticket_id = msg_ticket_id
        WHERE msg_number = '" . escapeSql($digits) . "' AND msg_ticket_id > 0 AND msg_created_at > NOW() - INTERVAL " . FORK_WA_CONVERSATION_DAYS . " DAY
        AND ticket_archived_at IS NULL ORDER BY msg_id DESC LIMIT 1"));
    return $row && empty($row['ticket_closed_at']) ? $row : null;
}

/** A client's WhatsApp setting row, or null. */
function forkWaClientSetting(int $client_id): ?array
{
    global $mysqli;
    return mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_wa_client_settings WHERE client_id = $client_id")) ?: null;
}

/** Whether a contact may open tickets on WhatsApp (forkWaAllowed()). */
function forkWaContactAllowed(int $client_id, int $contact_id): bool
{
    global $mysqli;
    $listed = $contact_id && mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM fork_wa_contact_allowed WHERE contact_id = $contact_id"));
    return forkWaAllowed(forkWaClientSetting($client_id), (bool) $listed);
}

/**
 * One message in: a reply on its open WhatsApp ticket, a new ticket for a contact whose client has
 * WhatsApp on, or set aside for a tech (unmatched: nobody, or a number at two clients; not_allowed:
 * their client doesn't take WhatsApp). ['outcome', 'ticket_id', 'reply_id'].
 */
function forkWaInbound(array $row): array
{
    global $mysqli;
    $id = intval($row['msg_id']);
    $digits = (string) $row['msg_number'];
    $set = function (string $status, string $more = '') use ($mysqli, $id) {
        mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = '$status'" . ($more !== '' ? ", $more" : '') . " WHERE msg_id = $id");
    };

    $conversation = forkWaConversationTicket($digits);
    if ($conversation) {
        $reply_id = forkWaTicketReply($row, $conversation);
        $set('ticket', "msg_ticket_id = " . intval($conversation['ticket_id']) . ", msg_ticket_reply_id = $reply_id, msg_client_id = " . intval($conversation['ticket_client_id']));
        return ['outcome' => 'reply', 'ticket_id' => intval($conversation['ticket_id']), 'reply_id' => $reply_id];
    }

    $pick = forkWaPickContact(forkWaContactsFor($digits));
    $contact = $pick['contact'];
    if ($contact && forkWaContactAllowed(intval($contact['contact_client_id']), intval($contact['contact_id']))) {
        $ticket_id = forkWaTicketOpen($row, intval($contact['contact_id']), intval($contact['contact_client_id']));
        return ['outcome' => 'new_ticket', 'ticket_id' => $ticket_id, 'reply_id' => 0];
    }

    $outcome = $contact ? 'not_allowed' : 'unmatched';
    $set($outcome, $contact ? 'msg_contact_id = ' . intval($contact['contact_id']) . ', msg_client_id = ' . intval($contact['contact_client_id']) : '');

    // Someone we don't know is asked who they are - once a day, not for every message
    $earlier = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM fork_wa_messages WHERE msg_number = '" . escapeSql($digits) . "' AND msg_id <> $id
        AND msg_created_at > NOW() - INTERVAL 1 DAY AND ((msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed')) OR (msg_direction = 'out' AND msg_kind = 'ask_who'))"))[0]);
    if (!$earlier) {
        if (!$contact && !$pick['ambiguous'] && forkWaSends()) {
            forkWaSend($digits, forkWaTextPayload($digits, 'Thanks for your message. Please reply with your name and company so we can help.'), ['kind' => 'ask_who']);
        }
        $who = $contact ? $contact['contact_name'] . ' (' . $contact['client_name'] . ')' : ($row['msg_name'] !== '' ? $row['msg_name'] . ' ' : '') . forkWaNumberText($digits);
        $why = $pick['ambiguous'] ? ' - the number is on contacts at more than one client' : ($contact ? " - their client doesn't take tickets on WhatsApp" : '');
        appNotify('WhatsApp', escapeSql("A WhatsApp message from $who is waiting$why"), '/agent/fork_whatsapp.php', $contact ? intval($contact['contact_client_id']) : 0);
    }
    return ['outcome' => $outcome, 'ticket_id' => 0, 'reply_id' => 0];
}

/** What a message says, for a ticket - its words, or what it brought. HTML. */
function forkWaMessageHtml(array $row): string
{
    $text = trim((string) $row['msg_body']);
    $what = ['image' => 'A photo', 'document' => 'A file', 'audio' => 'A voice note', 'video' => 'A video'][$row['msg_kind']] ?? '';
    if ($text === '') {
        $text = $what !== '' ? "($what, attached)" : '(A ' . $row['msg_kind'] . ' message, which a ticket can\'t show)';
    }
    return nl2br(escapeHtml($text));
}

/** A new WhatsApp ticket for a contact, from message $row (and any $more_ids of theirs waiting). Its id. */
function forkWaTicketOpen(array $row, int $contact_id, int $client_id, int $by = 0, array $more_ids = []): int
{
    global $mysqli;
    $settings = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT config_ticket_prefix, config_ticket_default_billable FROM settings WHERE company_id = 1"));
    mysqli_query($mysqli, "UPDATE settings SET config_ticket_next_number = LAST_INSERT_ID(config_ticket_next_number), config_ticket_next_number = config_ticket_next_number + 1 WHERE company_id = 1");
    $ticket_number = intval(mysqli_insert_id($mysqli));
    $digits = (string) $row['msg_number'];
    $contact_name = $contact_id ? trim((string) getFieldById('contacts', $contact_id, 'contact_name')) : '';
    $who = $contact_name !== '' ? $contact_name : forkWaNumberText($digits);
    $first_line = trim(strtok((string) $row['msg_body'], "\n") ?: '');
    $subject = $first_line !== '' ? mb_strimwidth($first_line, 0, 80, '...') : "WhatsApp from $who";
    $prefix = (string) $settings['config_ticket_prefix'];

    mysqli_query($mysqli, "INSERT INTO tickets SET ticket_prefix = '" . escapeSql($prefix) . "', ticket_number = $ticket_number, ticket_source = 'WhatsApp',
        ticket_subject = '" . escapeSql($subject) . "', ticket_details = '" . escapeSql(forkWaMessageHtml($row)) . "', ticket_priority = 'Medium', ticket_status = 1,
        ticket_billable = " . (intval($settings['config_ticket_default_billable']) ? 1 : 0) . ", ticket_created_by = " . intval($by) . ",
        ticket_contact_id = $contact_id, ticket_url_key = '" . randomString(32) . "', ticket_client_id = $client_id");
    $ticket_id = intval(mysqli_insert_id($mysqli));
    applyTicketSla($ticket_id);
    mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'ticket', msg_ticket_id = $ticket_id, msg_contact_id = $contact_id, msg_client_id = $client_id WHERE msg_id = " . intval($row['msg_id']));
    forkWaSaveMedia($row, $ticket_id, null);

    $reference = $prefix . $ticket_number;
    logAudit('Ticket', 'Create', escapeSql("WhatsApp: ticket $reference was opened from a message from $who ($subject)"), $client_id, $ticket_id);
    logTicketHistory($ticket_id, escapeSql("Opened from a WhatsApp message from $who" . ($contact_name !== '' ? ' (' . forkWaNumberText($digits) . ')' : '')));
    ticketMailNewTicketAddress($ticket_id, 'text');
    ticketMailColleaguesNew($ticket_id);
    triggerCustomAction('ticket_create', $ticket_id);

    // Their other messages waiting, as replies on it, in order
    foreach (array_map('intval', $more_ids) as $more_id) {
        $more = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_wa_messages WHERE msg_id = $more_id AND msg_direction = 'in'"));
        if ($more) {
            $reply_id = forkWaTicketReply($more, ['ticket_id' => $ticket_id]);
            mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'ticket', msg_ticket_id = $ticket_id, msg_ticket_reply_id = $reply_id, msg_contact_id = $contact_id, msg_client_id = $client_id WHERE msg_id = $more_id");
        }
    }

    // They hear back the number - within the 24 hours they opened by writing; not one a tech linked later, maybe past that
    if (forkWaSends() && !$by) {
        $company = trim((string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT company_name FROM companies WHERE company_id = 1"))[0] ?? ''));
        forkWaSend($digits, forkWaTextPayload($digits, ($company !== '' ? "$company: " : '') . "thanks, we got your message and opened ticket $reference. Reply here to add to it."),
            ['kind' => 'acknowledge', 'ticket_id' => $ticket_id, 'contact_id' => $contact_id, 'client_id' => $client_id]);
    }
    return $ticket_id;
}

/** A message on the ticket it belongs to - a client reply, reopening the ticket. The reply's id. */
function forkWaTicketReply(array $row, array $conversation): int
{
    global $mysqli;
    $ticket_id = intval($conversation['ticket_id']);
    $ticket = ticketRow($ticket_id);
    $client_id = intval($ticket['ticket_client_id']);
    $contact_id = 0;
    foreach (forkWaContactsFor((string) $row['msg_number']) as $contact) {
        if (intval($contact['contact_id']) === intval($ticket['ticket_contact_id'])) {
            $contact_id = intval($contact['contact_id']);
            break;
        }
        if (!$contact_id && intval($contact['contact_client_id']) === $client_id) {
            $contact_id = intval($contact['contact_id']);
        }
    }
    $who = $contact_id ? (string) getFieldById('contacts', $contact_id, 'contact_name') : forkWaNumberText((string) $row['msg_number']);
    $html = forkWaMessageHtml($row);

    mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = '" . escapeSql($html) . "', ticket_reply_type = 'Client', ticket_reply_time_worked = '00:00:00',
        ticket_reply_by = $contact_id, ticket_reply_ticket_id = $ticket_id");
    $reply_id = intval(mysqli_insert_id($mysqli));
    mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_contact_id = $contact_id, msg_ticket_reply_id = $reply_id WHERE msg_id = " . intval($row['msg_id']));
    forkWaSaveMedia($row, $ticket_id, $reply_id);

    $status = intval($ticket['ticket_status']);
    $new_status = ticketStatusAfterClientReply($status);
    mysqli_query($mysqli, "UPDATE tickets SET ticket_status = $new_status, ticket_resolved_at = NULL, ticket_updated_at = NOW() WHERE ticket_id = $ticket_id");
    resetTicketResolutionSla($ticket_id);
    logTicketHistory($ticket_id, escapeSql("$who replied on WhatsApp" . ($new_status !== $status ? ', reopening the ticket' : '')));
    logAudit('Ticket', 'Edit', escapeSql("WhatsApp: $who replied on ticket " . ticketReference($ticket)), $client_id, $ticket_id);

    $assigned = intval($ticket['ticket_assigned_to']);
    if ($assigned) {
        appNotifyUsers([$assigned], 'Ticket', escapeSql("$who replied on WhatsApp on Ticket " . ticketReference($ticket) . " - " . $ticket['ticket_subject']),
            '/agent/' . ticketUrl($ticket_id, $client_id), $client_id, $ticket_id);
    }
    ticketMailAssigneeReplied($ticket_id, 'text', $html, $who);
    triggerCustomAction('ticket_reply_client', $ticket_id);
    return $reply_id;
}

/** A message's photo or file, fetched from Meta and kept on the ticket (on the reply, when there is one). Whether it was. */
function forkWaSaveMedia(array $row, int $ticket_id, ?int $reply_id): bool
{
    global $mysqli;
    $media_id = (string) $row['msg_media_id'];
    if ($media_id === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $media_id)) {
        return false;
    }
    $missed = function (string $why) use ($mysqli, $row) {
        mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_error = '" . escapeSql(mb_substr("Not kept on the ticket: $why", 0, 500)) . "' WHERE msg_id = " . intval($row['msg_id']));
        return false;
    };
    $extension = forkWaMediaExtension((string) $row['msg_media_type'], (string) $row['msg_filename']);
    if ($extension === '' || (defined('TICKET_ATTACHMENT_EXTENSIONS') && !in_array($extension, TICKET_ATTACHMENT_EXTENSIONS, true) && !in_array($extension, ['ogg', 'm4a', 'aac', 'amr', '3gp'], true))) {
        return $missed('a kind of file a ticket doesn\'t take (' . $row['msg_media_type'] . ')');
    }
    // Its address first, then the file - both with our token
    $info = forkWaHttp('GET', rawurlencode($media_id));
    $url = (string) ($info['json']['url'] ?? '');
    $graph_host = parse_url((string) forkWaSettings()['wa_graph_url'], PHP_URL_HOST);
    $host = (string) parse_url($url, PHP_URL_HOST);
    $meta_host = preg_match('/(^|\.)(fbsbx\.com|facebook\.com|fbcdn\.net|whatsapp\.net)$/i', $host) && str_starts_with($url, 'https://');
    if (!$info['ok'] || $url === '' || (!$meta_host && $host !== $graph_host)) {
        return $missed($info['ok'] ? 'Meta gave no address for it' : $info['error']);
    }
    $file = forkWaHttp('GET', $url, null, 60, FORK_WA_MEDIA_MAX_BYTES);
    if (!$file['ok'] || $file['body'] === '') {
        return $missed($file['error'] ?: 'it was empty');
    }
    $dir = dirname(__DIR__, 2) . "/uploads/tickets/$ticket_id/";
    mkdirMissing(dirname(__DIR__, 2) . '/uploads/tickets/');
    mkdirMissing($dir);
    $stored = bin2hex(random_bytes(16)) . ".$extension";
    if (file_put_contents($dir . $stored, $file['body']) === false) {
        return $missed('it couldn\'t be saved');
    }
    $label = ['image' => 'WhatsApp photo', 'audio' => 'WhatsApp voice note', 'video' => 'WhatsApp video'][$row['msg_kind']] ?? 'WhatsApp file';
    $name = $row['msg_filename'] !== '' ? (string) $row['msg_filename'] : "$label." . $extension;
    mysqli_query($mysqli, "INSERT INTO ticket_attachments SET ticket_attachment_name = '" . escapeSql($name) . "', ticket_attachment_reference_name = '$stored',
        ticket_attachment_reply_id = " . ($reply_id === null ? 'NULL' : intval($reply_id)) . ", ticket_attachment_ticket_id = $ticket_id");
    return true;
}

/*
 * ------------------------------------------------------------------ Out
 */

/**
 * Sends a Cloud API message body to $digits and keeps it. $meta: kind, mode (text or template),
 * ticket_id, ticket_reply_id, contact_id, client_id, user_id. ['ok', 'id' (ours), 'error'].
 */
function forkWaSend(string $digits, array $payload, array $meta = []): array
{
    global $mysqli;
    $mode = ($payload['type'] ?? '') === 'template' ? 'template' : 'text';
    $body = $mode === 'text' ? (string) ($payload['text']['body'] ?? '') : 'Template ' . ($payload['template']['name'] ?? '') . ': ' . implode(', ', array_map(function ($param) {
        return (string) ($param['text'] ?? '');
    }, $payload['template']['components'][0]['parameters'] ?? []));
    mysqli_query($mysqli, "INSERT INTO fork_wa_messages SET msg_direction = 'out', msg_number = '" . escapeSql($digits) . "', msg_kind = '" . escapeSql((string) ($meta['kind'] ?? 'reply')) . "',
        msg_mode = '$mode', msg_body = '" . escapeSql($body) . "', msg_status = 'queued', msg_ticket_id = " . intval($meta['ticket_id'] ?? 0) . ",
        msg_ticket_reply_id = " . intval($meta['ticket_reply_id'] ?? 0) . ", msg_contact_id = " . intval($meta['contact_id'] ?? 0) . ",
        msg_client_id = " . intval($meta['client_id'] ?? 0) . ", msg_user_id = " . intval($meta['user_id'] ?? 0));
    $id = intval(mysqli_insert_id($mysqli));
    if (!forkWaSends()) {
        $error = 'WhatsApp isn\'t turned on - Admin > Integrations > WhatsApp';
    } else {
        $answer = forkWaHttp('POST', rawurlencode((string) forkWaSettings()['wa_phone_number_id']) . '/messages', $payload);
        $wamid = (string) ($answer['json']['messages'][0]['id'] ?? '');
        if ($answer['ok'] && $wamid !== '') {
            mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'sent', msg_wamid = '" . escapeSql(mb_substr($wamid, 0, 128)) . "' WHERE msg_id = $id");
            return ['ok' => true, 'id' => $id, 'error' => ''];
        }
        $error = $answer['ok'] ? 'Meta took it but gave no message id' : $answer['error'];
    }
    mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'failed', msg_error = '" . escapeSql(mb_substr($error, 0, 500)) . "' WHERE msg_id = $id");
    return ['ok' => false, 'id' => $id, 'error' => $error];
}

/** The number a WhatsApp ticket talks to - the last one that wrote on it - or ''. */
function forkWaTicketNumber(int $ticket_id): string
{
    global $mysqli;
    return (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT msg_number FROM fork_wa_messages WHERE msg_ticket_id = $ticket_id AND msg_direction = 'in' ORDER BY msg_id DESC LIMIT 1"))[0] ?? '');
}

/**
 * A public reply on a WhatsApp ticket, sent back on WhatsApp - as words within 24 hours of the
 * client's last message, else as the ticket_update template. null when the ticket isn't a WhatsApp
 * one; else ['ok', 'mode', 'to', 'error'].
 */
function forkWaTicketReplySend(array $ticket, int $reply_id, string $html, int $user_id): ?array
{
    global $mysqli;
    if (!forkWaReady() || (string) ($ticket['ticket_source'] ?? '') !== 'WhatsApp') {
        return null;
    }
    $ticket_id = intval($ticket['ticket_id']);
    $digits = forkWaTicketNumber($ticket_id);
    if ($digits === '') {
        return ['ok' => false, 'mode' => '', 'to' => '', 'error' => 'nobody has written on it from WhatsApp'];
    }
    $to = forkWaNumberText($digits);
    $text = smsTextFromHtml($html);
    if ($text === '') {
        return ['ok' => false, 'mode' => '', 'to' => $to, 'error' => 'there are no words in it to send'];
    }
    $last = mysqli_fetch_row(mysqli_query($mysqli, "SELECT UNIX_TIMESTAMP(MAX(COALESCE(msg_sent_at, msg_created_at))) FROM fork_wa_messages WHERE msg_number = '" . escapeSql($digits) . "' AND msg_direction = 'in'"))[0] ?? null;
    $now = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT UNIX_TIMESTAMP()"))[0]);
    $settings = forkWaSettings();
    $in_window = forkWaInWindow($last !== null ? intval($last) : null, $now);
    $payload = $in_window ? forkWaTextPayload($digits, $text)
        : forkWaTemplatePayload($digits, (string) $settings['wa_template_update'], (string) $settings['wa_template_language'], [ticketReference($ticket)]);
    $sent = forkWaSend($digits, $payload, ['kind' => 'reply', 'ticket_id' => $ticket_id, 'ticket_reply_id' => $reply_id,
        'contact_id' => intval($ticket['ticket_contact_id']), 'client_id' => intval($ticket['ticket_client_id']), 'user_id' => $user_id]);
    if (!$in_window && $sent['ok']) {
        logTicketHistory($ticket_id, escapeSql("Over 24 hours since their last WhatsApp - the ticket_update template went instead of the reply's words"));
    }
    return ['ok' => $sent['ok'], 'mode' => $in_window ? 'text' : 'template', 'to' => $to, 'error' => $sent['error']];
}

/** Hook (agent/post/ticket.php, after a reply is saved): a public reply on a WhatsApp ticket goes on WhatsApp, and the message says so. */
function forkWaAfterPublicReply(array $ticket, int $reply_id, string $html, int $user_id, string $reference_html): void
{
    $sent = forkWaTicketReplySend($ticket, $reply_id, $html, $user_id);
    if ($sent === null) {
        return;
    }
    if ($sent['ok']) {
        flashAlert("Reply added to ticket $reference_html and sent on WhatsApp to <strong>" . escapeHtml($sent['to']) . "</strong>"
            . ($sent['mode'] === 'template' ? ' - as the update template, since their last message was over 24 hours ago' : ''));
    } else {
        flashAlert("Reply added to ticket $reference_html but not sent on WhatsApp - " . escapeHtml($sent['error']), 'error');
    }
}

/** Hook (agent/ticket.php, each reply): its WhatsApp line - how a reply that went out stands, or that it came in on WhatsApp. HTML, '' for none. */
function forkWaReplyStateHtml(int $reply_id): string
{
    global $mysqli;
    static $ready = null;
    $ready = $ready ?? forkWaReady();
    if (!$ready || !$reply_id) {
        return '';
    }
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT msg_direction, msg_status, msg_mode, msg_number, msg_error FROM fork_wa_messages WHERE msg_ticket_reply_id = $reply_id ORDER BY msg_id DESC LIMIT 1"));
    if (!$row) {
        return '';
    }
    $to = escapeHtml(forkWaNumberText((string) $row['msg_number']));
    if ($row['msg_direction'] === 'in') {
        return "<span class='text-body-secondary' data-reply-whatsapp='in'><i class='fab fa-fw fa-whatsapp me-1 text-success'></i>On WhatsApp</span>";
    }
    $template = $row['msg_mode'] === 'template' ? ' (as the update template)' : '';
    [$icon, $words, $tone] = [
        'sent' => ['fa-check', "Sent on WhatsApp to $to$template", 'text-body-secondary'],
        'delivered' => ['fa-check-double', "Delivered on WhatsApp to $to$template", 'text-body-secondary'],
        'read' => ['fa-check-double text-primary', "Read on WhatsApp by $to$template", 'text-body-secondary'],
        'queued' => ['fa-hourglass-half', "Sending on WhatsApp to $to", 'text-body-secondary'],
    ][$row['msg_status']] ?? ['fa-exclamation-triangle', "Not sent on WhatsApp to $to" . ($row['msg_error'] !== '' ? ' - ' . escapeHtml($row['msg_error']) : ''), 'text-danger-emphasis'];
    return "<span class='$tone' data-reply-whatsapp='" . escapeHtml($row['msg_status']) . "'><i class='fas fa-fw $icon me-1'></i>$words</span>";
}

/** This month's messages out: service (words, free up to 1,000) and template (paid). $month: YYYY-MM. */
function forkWaMonthCount(string $month): array
{
    global $mysqli;
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        return ['service' => 0, 'template' => 0];
    }
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT SUM(msg_mode = 'text') AS service, SUM(msg_mode = 'template') AS template FROM fork_wa_messages
        WHERE msg_direction = 'out' AND msg_status <> 'failed' AND DATE_FORMAT(msg_created_at, '%Y-%m') = '$month'"));
    return ['service' => intval($row['service'] ?? 0), 'template' => intval($row['template'] ?? 0)];
}

/**
 * A waiting message linked by a tech to a contact: a ticket for them with it and their other waiting
 * messages. Their mobile is set to the number when they had none. The ticket's id, 0 when it couldn't be.
 */
function forkWaLink(int $msg_id, int $contact_id, int $user_id): int
{
    global $mysqli;
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_wa_messages WHERE msg_id = $msg_id AND msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed')"));
    $contact = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contact_id, contact_client_id, contact_mobile FROM contacts WHERE contact_id = $contact_id AND contact_archived_at IS NULL"));
    if (!$row || !$contact) {
        return 0;
    }
    $digits = (string) $row['msg_number'];
    $more = [];
    $sql = mysqli_query($mysqli, "SELECT msg_id FROM fork_wa_messages WHERE msg_number = '" . escapeSql($digits) . "' AND msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed') AND msg_id > $msg_id ORDER BY msg_id");
    while ($other = mysqli_fetch_row($sql)) {
        $more[] = intval($other[0]);
    }
    if (trim((string) $contact['contact_mobile']) === '' && smsNumberIsPhone($digits)) {
        [$cc, $national] = smsNumberParts($digits);
        mysqli_query($mysqli, "UPDATE contacts SET contact_mobile = '" . escapeSql($national) . "', contact_mobile_country_code = '" . escapeSql($cc) . "' WHERE contact_id = $contact_id");
    }
    return forkWaTicketOpen($row, $contact_id, intval($contact['contact_client_id']), $user_id, $more);
}

/** Hook (includes/cron_jobs.php): the fork's cron jobs, in its registry's shape. */
function forkCronJobs(): array
{
    return [[
        'name' => 'fork_whatsapp',
        'label' => 'WhatsApp',
        'icon' => 'fa-comments',
        'script' => 'fork_whatsapp.php',
        'description' => 'Turns WhatsApp messages into tickets and replies when the webhook could not finish them straight away.',
        'schedule' => 'Interval',
        'interval_minutes' => 1,
        'not_in_use' => function () {
            return forkWaReady() && intval(forkWaSettings()['wa_enabled']) === 1 ? '' : "WhatsApp isn't turned on - Admin > Integrations > WhatsApp";
        },
    ]];
}

/** Whether WhatsApp is set up and turned on. */
function forkWaOn(): bool
{
    return forkWaReady() && intval(forkWaSettings()['wa_enabled']) === 1;
}

/** Messages waiting for a tech (Tickets > WhatsApp). */
function forkWaWaiting(): int
{
    global $mysqli;
    return forkWaReady() ? intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM fork_wa_messages WHERE msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed')"))[0]) : 0;
}

/** Saves a client's WhatsApp setting, and which of its contacts may use it when not all may. */
function forkWaClientSave(int $client_id, bool $enabled, bool $all_contacts, array $contact_ids): void
{
    global $mysqli;
    mysqli_query($mysqli, "INSERT INTO fork_wa_client_settings SET client_id = $client_id, enabled = " . ($enabled ? 1 : 0) . ", all_contacts = " . ($all_contacts ? 1 : 0) . "
        ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), all_contacts = VALUES(all_contacts)");
    mysqli_query($mysqli, "DELETE fork_wa_contact_allowed FROM fork_wa_contact_allowed JOIN contacts ON contacts.contact_id = fork_wa_contact_allowed.contact_id WHERE contact_client_id = $client_id");
    foreach (array_unique(array_map('intval', $contact_ids)) as $contact_id) {
        if ($contact_id > 0) {
            mysqli_query($mysqli, "INSERT IGNORE INTO fork_wa_contact_allowed (contact_id) SELECT contact_id FROM contacts WHERE contact_id = $contact_id AND contact_client_id = $client_id");
        }
    }
}
