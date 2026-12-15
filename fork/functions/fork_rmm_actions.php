<?php

/*
 * Tactical RMM actions from a ticket - run an approved script, reboot, scan for or install patches
 * on a PC linked to the ticket, and log what happened on the ticket as an internal note.
 *
 * The logic here is pure and unit-tested (fork/tests/ForkRmmActionsTest.php). The glue at the
 * bottom talks to Tactical through ITFlow's own rmmTacticalRequest() (functions/rmm_tactical.php),
 * so the API key, its timeouts and its error hints are ITFlow's.
 *
 * Tactical's endpoints (amidaware/tacticalrmm, agents/urls.py, winupdate/urls.py, scripts/urls.py):
 *   GET  /scripts/                      the scripts
 *   POST /agents/<agent_id>/runscript/  {script, output: wait, args, run_as_user, env_vars, timeout}
 *   POST /agents/<agent_id>/reboot/     reboot now
 *   POST /winupdate/<agent_id>/scan/    scan for Windows updates
 *   POST /winupdate/<agent_id>/install/ install the updates its patch policy approves
 *
 * Only scripts in one Tactical category can be run - FORK_RMM_SCRIPT_CATEGORY in config.php,
 * "Help desk" when it isn't set - so what techs can run is decided in Tactical, not typed here.
 */

const FORK_RMM_NOTE_OUTPUT_MAX = 20000;
const FORK_RMM_SCRIPT_TIMEOUT_MIN = 10;
const FORK_RMM_SCRIPT_TIMEOUT_MAX = 120;

/** Every action - key => what it is called. */
function forkRmmActions(): array
{
    return [
        'script' => 'Run a script',
        'reboot' => 'Reboot now',
        'patch_scan' => 'Scan for patches',
        'patch_install' => 'Install patches',
    ];
}

/** The actions a PC on $platform (Tactical's plat: windows, linux, darwin) can have - patches are Windows only. */
function forkRmmActionsFor(string $platform): array
{
    $actions = forkRmmActions();
    if (strtolower($platform) !== 'windows') {
        unset($actions['patch_scan'], $actions['patch_install']);
    }
    return $actions;
}

/** The Tactical script category techs may run from a ticket. */
function forkRmmScriptCategory(): string
{
    $category = defined('FORK_RMM_SCRIPT_CATEGORY') ? trim((string) constant('FORK_RMM_SCRIPT_CATEGORY')) : '';
    return $category !== '' ? $category : 'Help desk';
}

/**
 * The scripts from Tactical's list a tech may run on a PC on $platform - in $category (any case),
 * not hidden, and for that platform (none listed = every platform). Sorted by name, each as
 * ['id', 'name', 'description', 'args', 'timeout'] with the timeout kept to 10-120 seconds.
 */
function forkRmmScriptsAllowed(array $scripts, string $category, string $platform): array
{
    $allowed = [];
    foreach ($scripts as $script) {
        if (!is_array($script) || !isset($script['id'], $script['name'])) {
            continue;
        }
        if (strcasecmp(trim((string) ($script['category'] ?? '')), trim($category)) !== 0 || !empty($script['hidden'])) {
            continue;
        }
        $platforms = array_map('strtolower', (array) ($script['supported_platforms'] ?? []));
        if ($platforms && !in_array(strtolower($platform), $platforms, true)) {
            continue;
        }
        $allowed[] = [
            'id' => intval($script['id']),
            'name' => (string) $script['name'],
            'description' => (string) ($script['description'] ?? ''),
            'args' => array_values(array_map('strval', (array) ($script['args'] ?? []))),
            'timeout' => max(FORK_RMM_SCRIPT_TIMEOUT_MIN, min(FORK_RMM_SCRIPT_TIMEOUT_MAX, intval($script['default_timeout'] ?? 60))),
        ];
    }
    usort($allowed, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
    return $allowed;
}

/** The allowed script with this id - null when it isn't one of them. */
function forkRmmFindScript(array $allowed, int $script_id): ?array
{
    foreach ($allowed as $script) {
        if ($script['id'] === $script_id) {
            return $script;
        }
    }
    return null;
}

/**
 * The call to Tactical for an action - ['method', 'path', 'body', 'timeout'] (timeout in seconds, for
 * our HTTP request). A script takes $opts script_id, args and timeout. Unknown actions throw.
 */
function forkRmmActionRequest(string $action, string $agent_id, array $opts = []): array
{
    $id = rawurlencode($agent_id);
    switch ($action) {
        case 'script':
            $timeout = intval($opts['timeout'] ?? 60);
            return [
                'method' => 'POST',
                'path' => "/agents/$id/runscript/",
                'body' => [
                    'script' => intval($opts['script_id'] ?? 0),
                    'output' => 'wait',
                    'args' => array_values(array_map('strval', (array) ($opts['args'] ?? []))),
                    'run_as_user' => false,
                    'env_vars' => [],
                    'timeout' => $timeout,
                ],
                // Tactical waits the script's timeout (and 3 seconds more) before it answers
                'timeout' => $timeout + 15,
            ];
        case 'reboot':
            return ['method' => 'POST', 'path' => "/agents/$id/reboot/", 'body' => null, 'timeout' => 30];
        case 'patch_scan':
            return ['method' => 'POST', 'path' => "/winupdate/$id/scan/", 'body' => null, 'timeout' => 30];
        case 'patch_install':
            return ['method' => 'POST', 'path' => "/winupdate/$id/install/", 'body' => null, 'timeout' => 30];
    }
    throw new InvalidArgumentException("Unknown RMM action: $action");
}

/** Whether a tech at this Support level can run actions - edit (2) and up. */
function forkRmmCanAct(int $support_level): bool
{
    return $support_level >= 2;
}

/** The internal note an action leaves - plain text; the note writer escapes it. */
function forkRmmNoteText(string $who, string $action_label, string $device, bool $ok, string $output, string $error): string
{
    if (!$ok) {
        return "$who tried \"$action_label\" on $device through Tactical RMM, but it failed: $error";
    }
    $note = "$who ran \"$action_label\" on $device through Tactical RMM.";
    $output = rtrim($output);
    if ($output !== '') {
        $cut = strlen($output) > FORK_RMM_NOTE_OUTPUT_MAX;
        $note .= "\n\nOutput:\n" . ($cut ? mb_strcut($output, 0, FORK_RMM_NOTE_OUTPUT_MAX, 'UTF-8') . "\n(output cut)" : $output);
    }
    return $note;
}

/**
 * What Tactical's answer to an action means - ['ok', 'output', 'error']. Tactical answers actions with
 * a JSON string ("ok", a script's output) or an object, and refuses them with a JSON string saying
 * why (notify_error) - which ITFlow's rmmHttp() would take for "not the API", so actions read it here.
 * $code 0 with $transport_error is a request that never got there.
 */
function forkRmmAnswer(int $code, string $raw, string $transport_error): array
{
    if ($code === 0) {
        return ['ok' => false, 'output' => '', 'error' => "Couldn't reach Tactical RMM - $transport_error"];
    }
    if ($code === 401 || $code === 403) {
        return ['ok' => false, 'output' => '', 'error' => "Tactical RMM turned the API key away (HTTP $code) - check the key, and that its user's role may run scripts, reboot and manage Windows updates"];
    }
    $json = json_decode($raw, true);
    $text = is_string($json) ? $json : (is_array($json) ? (string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '');
    if ($code >= 200 && $code <= 299) {
        return ['ok' => true, 'output' => $text, 'error' => ''];
    }
    if (is_string($json) && trim($json) !== '') {
        return ['ok' => false, 'output' => '', 'error' => mb_substr(trim($json), 0, 500)];
    }
    if (is_array($json) && isset($json['detail']) && is_string($json['detail'])) {
        return ['ok' => false, 'output' => '', 'error' => "Tactical RMM answered HTTP $code - " . mb_substr($json['detail'], 0, 300)];
    }
    return ['ok' => false, 'output' => '', 'error' => "Tactical RMM answered HTTP $code"];
}

/*
 * ------------------------------------------------------------------ ITFlow glue (needs the database)
 */

/** Send one call to the device's Tactical - as forkRmmAnswer() answers. $device_row carries its provider's columns. */
function forkRmmHttp(array $device_row, string $method, string $path, ?array $body, int $timeout): array
{
    $base = rmmUrlClean($device_row['rmm_provider_api_url'] ?? '');
    $key = trim((string) ($device_row['rmm_provider_api_key'] ?? ''));
    if ($base === '' || $key === '') {
        return ['ok' => false, 'output' => '', 'error' => "Tactical RMM's API address and key aren't set."];
    }
    $ch = curl_init($base . $path);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-API-KEY: ' . $key],
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'ITFlow',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    if (!empty($device_row['rmm_provider_insecure'])) {
        $options[CURLOPT_SSL_VERIFYPEER] = false;
        $options[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $code = $raw === false ? 0 : intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    curl_close($ch);
    return forkRmmAnswer($code, $raw === false ? '' : (string) $raw, $error);
}

/** The scripts a tech may run on this device - [] when Tactical can't be asked. */
function forkRmmScripts(array $device_row): array
{
    $answer = rmmTacticalRequest($device_row, 'GET', '/scripts/', ['showCommunityScripts' => 'true']);
    if (!$answer['ok'] || !rmmIsList($answer['json'])) {
        return [];
    }
    return forkRmmScriptsAllowed($answer['json'], forkRmmScriptCategory(), (string) $device_row['rmm_device_platform']);
}

/** Run an action on the device - ['ok', 'output', 'error']. */
function forkRmmRun(array $device_row, string $action, array $opts = []): array
{
    $call = forkRmmActionRequest($action, (string) $device_row['rmm_device_remote_id'], $opts);
    return forkRmmHttp($device_row, $call['method'], $call['path'], $call['body'], $call['timeout']);
}

/** An internal note on the ticket, by the tech who ran the action - $text is plain. */
function forkRmmTicketNote(int $ticket_id, int $user_id, string $text): void
{
    global $mysqli;
    $html = mysqli_real_escape_string($mysqli, '<p>' . nl2br(escapeHtml($text)) . '</p>');
    mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = '$html', ticket_reply_type = 'Internal', ticket_reply_time_worked = '00:00:00', ticket_reply_by = $user_id, ticket_reply_ticket_id = $ticket_id");
    mysqli_query($mysqli, "UPDATE tickets SET ticket_updated_at = NOW() WHERE ticket_id = $ticket_id");
}

/**
 * The Tactical devices a tech can act on from this ticket - asset_id => [device rows]: the devices of
 * its primary and other linked assets, those assets the ticket's client's, the devices that client's
 * too and still in Tactical.
 */
function forkTicketRmmDevices(int $ticket_id): array
{
    global $mysqli;
    if (!rmmTablesReady()) {
        return [];
    }
    $ticket = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT ticket_client_id, ticket_asset_id FROM tickets WHERE ticket_id = $ticket_id"));
    if (!$ticket || !intval($ticket['ticket_client_id'])) {
        return [];
    }
    $client_id = intval($ticket['ticket_client_id']);
    $asset_ids = [intval($ticket['ticket_asset_id'])];
    $sql = mysqli_query($mysqli, "SELECT asset_id FROM ticket_assets WHERE ticket_id = $ticket_id");
    while ($row = mysqli_fetch_assoc($sql)) {
        $asset_ids[] = intval($row['asset_id']);
    }
    $asset_ids = array_values(array_unique(array_filter($asset_ids)));
    if (!$asset_ids) {
        return [];
    }
    $client_assets = [];
    $sql = mysqli_query($mysqli, "SELECT asset_id FROM assets WHERE asset_client_id = $client_id AND asset_id IN (" . implode(', ', $asset_ids) . ")");
    while ($row = mysqli_fetch_assoc($sql)) {
        $client_assets[] = intval($row['asset_id']);
    }
    $devices = [];
    foreach (rmmDevicesForAssets($client_assets) as $asset_id => $rows) {
        foreach ($rows as $row) {
            if (($row['rmm_provider_kind'] ?? '') === 'tactical' && $row['rmm_device_removed_at'] === null && intval($row['rmm_device_client_id']) === $client_id && rmmProviderUsable($row)) {
                $devices[$asset_id][] = $row;
            }
        }
    }
    return $devices;
}

/** One device from forkTicketRmmDevices() by its rmm_device_id - null when the ticket can't act on it. */
function forkTicketRmmDevice(int $ticket_id, int $device_id): ?array
{
    foreach (forkTicketRmmDevices($ticket_id) as $rows) {
        foreach ($rows as $row) {
            if (intval($row['rmm_device_id']) === $device_id) {
                return $row;
            }
        }
    }
    return null;
}
