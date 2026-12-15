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
