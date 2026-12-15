<?php

/*
 * Fork - the WhatsApp channel, over Meta's WhatsApp Cloud API. The pure parts: checking and reading
 * Meta's webhooks, the 24-hour window, what we send. The parts that touch the database and Meta are
 * in fork_whatsapp_glue.php.
 *
 * In: Meta POSTs to api/whatsapp/meta.php. A client's contact (matched by number, as texts are) gets a
 * ticket, or a reply on their open WhatsApp ticket. Someone we don't know, or a number at two clients,
 * waits under Tickets > WhatsApp (agent/fork_whatsapp.php) to be linked to a contact or let go.
 * Out: a public reply on a WhatsApp ticket goes back on WhatsApp - as words within 24 hours of the
 * client's last message, else as the approved ticket_update template (Meta's rule).
 */

const FORK_WA_WINDOW_SECONDS = 86400;
const FORK_WA_TEXT_MAX = 4096;
const FORK_WA_MEDIA_MAX_BYTES = 16 * 1048576;
const FORK_WA_FREE_SERVICE_PER_MONTH = 1000;

/** Whether Meta signed $raw_body with the app secret (X-Hub-Signature-256: sha256=<hex>). */
function forkWaSignatureOk(string $raw_body, string $header, string $app_secret): bool
{
    if ($app_secret === '' || !str_starts_with($header, 'sha256=')) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $raw_body, $app_secret), substr($header, 7));
}

/** The challenge to echo when Meta checks the webhook with our verify token - null when it isn't ours. */
function forkWaVerify(array $query, string $verify_token): ?string
{
    if ($verify_token === '' || ($query['hub_mode'] ?? '') !== 'subscribe' || !hash_equals($verify_token, (string) ($query['hub_verify_token'] ?? ''))) {
        return null;
    }
    $challenge = (string) ($query['hub_challenge'] ?? '');
    return preg_match('/^[A-Za-z0-9_-]{1,100}$/', $challenge) ? $challenge : null;
}

/**
 * A webhook's messages and delivery statuses.
 * messages: wamid, from (digits), name (their WhatsApp name), kind (text, image, document, audio,
 * video, sticker...), body (the text or caption), media_id, media_type, filename, sent_at.
 * statuses: wamid, status (sent, delivered, read, failed), error.
 */
function forkWaParse(array $payload): array
{
    $out = ['messages' => [], 'statuses' => []];
    foreach (is_array($payload['entry'] ?? null) ? $payload['entry'] : [] as $entry) {
        foreach (is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
            $value = is_array($change['value'] ?? null) ? $change['value'] : [];
            $names = [];
            foreach (is_array($value['contacts'] ?? null) ? $value['contacts'] : [] as $contact) {
                $names[(string) ($contact['wa_id'] ?? '')] = mb_substr((string) ($contact['profile']['name'] ?? ''), 0, 100);
            }
            foreach (is_array($value['messages'] ?? null) ? $value['messages'] : [] as $message) {
                $wamid = (string) ($message['id'] ?? '');
                $from = preg_replace('/\D/', '', (string) ($message['from'] ?? ''));
                if ($wamid === '' || $from === '') {
                    continue;
                }
                $kind = preg_replace('/[^a-z_]/', '', (string) ($message['type'] ?? ''));
                $part = is_array($message[$kind] ?? null) ? $message[$kind] : [];
                $body = $kind === 'text' ? (string) ($part['body'] ?? '') : (string) ($part['caption'] ?? '');
                $has_media = in_array($kind, ['image', 'document', 'audio', 'video'], true);
                $out['messages'][] = [
                    'wamid' => mb_substr($wamid, 0, 128),
                    'from' => $from,
                    'name' => $names[$from] ?? '',
                    'kind' => $kind,
                    'body' => mb_substr($body, 0, 5000),
                    'media_id' => $has_media ? (string) ($part['id'] ?? '') : '',
                    'media_type' => $has_media ? strtolower(trim(explode(';', (string) ($part['mime_type'] ?? ''))[0])) : '',
                    'filename' => $kind === 'document' ? mb_substr(basename((string) ($part['filename'] ?? '')), 0, 200) : '',
                    'sent_at' => intval($message['timestamp'] ?? 0),
                ];
            }
            foreach (is_array($value['statuses'] ?? null) ? $value['statuses'] : [] as $status) {
                $wamid = (string) ($status['id'] ?? '');
                if ($wamid === '') {
                    continue;
                }
                $error = $status['errors'][0] ?? null;
                $out['statuses'][] = [
                    'wamid' => mb_substr($wamid, 0, 128),
                    'status' => (string) ($status['status'] ?? ''),
                    'error' => is_array($error) ? trim(($error['code'] ?? '') . ' ' . ($error['title'] ?? $error['message'] ?? '')) : '',
                ];
            }
        }
    }
    return $out;
}

/** An outbound message's status after Meta says $new - it only moves forward, and failed always lands. */
function forkWaNextStatus(string $current, string $new): string
{
    $rank = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];
    if ($new === 'failed') {
        return 'failed';
    }
    if (!isset($rank[$new])) {
        return $current;
    }
    return ($rank[$new] > ($rank[$current] ?? -1)) ? $new : $current;
}

/** Whether we may still send free-form words: within 24 hours of the client's last message (a unix time). */
function forkWaInWindow(?int $last_inbound_at, int $now): bool
{
    return $last_inbound_at !== null && $now - $last_inbound_at < FORK_WA_WINDOW_SECONDS;
}

/** Words to send - cut to what WhatsApp takes. */
function forkWaTextCut(string $text): string
{
    return mb_strlen($text) > FORK_WA_TEXT_MAX ? mb_substr($text, 0, FORK_WA_TEXT_MAX - 3) . '...' : $text;
}

/** The Cloud API body for words to $to (digits). */
function forkWaTextPayload(string $to, string $text): array
{
    return ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, 'type' => 'text', 'text' => ['preview_url' => false, 'body' => forkWaTextCut($text)]];
}

/** The Cloud API body for an approved template, its {{1}}, {{2}}... from $params. */
function forkWaTemplatePayload(string $to, string $name, string $language, array $params): array
{
    $template = ['name' => $name, 'language' => ['code' => $language]];
    if ($params) {
        $template['components'] = [['type' => 'body', 'parameters' => array_map(function ($param) {
            return ['type' => 'text', 'text' => (string) $param];
        }, array_values($params))]];
    }
    return ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => $template];
}

/** Of the contacts with a number: the one it is, or ambiguous when they are at more than one client. */
function forkWaPickContact(array $contacts): array
{
    $clients = array_unique(array_map(function ($contact) {
        return intval($contact['contact_client_id']);
    }, $contacts));
    if (count($clients) > 1) {
        return ['contact' => null, 'ambiguous' => true];
    }
    return ['contact' => $contacts[0] ?? null, 'ambiguous' => false];
}

/** Whether a client's contact may open tickets on WhatsApp - off until the client is turned on. */
function forkWaAllowed(?array $client_setting, bool $contact_listed): bool
{
    if (!$client_setting || !intval($client_setting['enabled'])) {
        return false;
    }
    return intval($client_setting['all_contacts']) === 1 || $contact_listed;
}

/** The extension a file from WhatsApp is kept with - '' for a kind a ticket doesn't take. */
function forkWaMediaExtension(string $mime, string $filename): string
{
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf', 'text/plain' => 'txt',
        'text/csv' => 'csv', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac', 'audio/amr' => 'amr',
        'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/zip' => 'zip'];
    $extension = $types[$mime] ?? strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $extension = $extension === 'jpeg' ? 'jpg' : $extension;
    return in_array($extension, array_values($types), true) ? $extension : '';
}
