<?php

/*
 * A PC's Windows patches, from Tactical RMM - agent/fork_patches.php: the ones it needs, approved, ignored
 * and installed, approving and installing them, and when its patch policy installs them. Always asked of
 * Tactical as the page opens; nothing is kept here. The API key's role needs Manage Windows Updates.
 *
 * Tactical's endpoints (amidaware/tacticalrmm, winupdate/ and agents/):
 *   GET  /winupdate/<agent_id>/   its patches: id, kb, title, severity, installed, action, date_installed
 *   PUT  /winupdate/<id>/         {action: approve | ignore | nothing | inherit}
 *   GET  /agents/<agent_id>/      effective_patch_policy, timezone, patches_last_installed
 * Scan and install are the ticket's own actions (fork_rmm_actions.php).
 */

const FORK_PATCH_SEVERITIES = ['Critical', 'Important', 'Moderate', 'Low', 'Other'];

/** What can be done to a patch that isn't installed - Tactical's action => what it is called. */
function forkPatchActions(): array
{
    return ['approve' => 'Approve', 'ignore' => 'Ignore', 'nothing' => 'Clear approval'];
}

/** Where a patch is - required (nobody has decided), approved, ignored or installed. */
function forkPatchState(array $patch): string
{
    if (!empty($patch['installed'])) {
        return 'installed';
    }
    return ['approve' => 'approved', 'ignore' => 'ignored'][$patch['action'] ?? ''] ?? 'required';
}

/** Tactical's list as our rows - worst severity first, then newest. */
function forkPatchRows(array $patches): array
{
    $rows = [];
    foreach ($patches as $patch) {
        if (!is_array($patch) || !isset($patch['id'])) {
            continue;
        }
        $severity = ucfirst(strtolower(trim((string) ($patch['severity'] ?? ''))));
        $installed = DateTime::createFromFormat('!m d Y H:i', (string) ($patch['date_installed'] ?? ''));
        $rows[] = [
            'id' => intval($patch['id']),
            'kb' => (string) ($patch['kb'] ?? ''),
            'title' => (string) ($patch['title'] ?? ''),
            'severity' => in_array($severity, FORK_PATCH_SEVERITIES, true) ? $severity : 'Other',
            'state' => forkPatchState($patch),
            'result' => (string) ($patch['result'] ?? ''),
            'installed_at' => $installed ? $installed->format('Y-m-d H:i:s') : null,
        ];
    }
    usort($rows, fn ($a, $b) => array_search($a['severity'], FORK_PATCH_SEVERITIES) <=> array_search($b['severity'], FORK_PATCH_SEVERITIES) ?: $b['id'] <=> $a['id']);
    return $rows;
}

/** The ids from a form that are this PC's patches ($rows) and not installed - so no other PC's can be changed. */
function forkPatchPick(array $rows, array $ids): array
{
    $open = array_column(array_filter($rows, fn ($row) => $row['state'] !== 'installed'), 'id');
    return array_values(array_intersect($open, array_map('intval', array_filter($ids, 'is_scalar'))));
}

/** When a patch policy installs what is approved, in words - '' when it never does by itself. Hours are the PC's own time. */
function forkPatchSchedule(array $policy): string
{
    $at = sprintf(' at %02d:00', intval($policy['run_time_hour'] ?? 0));
    if (($policy['run_time_frequency'] ?? '') === 'monthly') {
        return 'Monthly, on day ' . intval($policy['run_time_day'] ?? 1) . $at;
    }
    $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $days = array_intersect_key($names, array_flip(array_map('intval', (array) ($policy['run_time_days'] ?? []))));
    if (($policy['run_time_frequency'] ?? '') !== 'daily' || !$days) {
        return '';
    }
    return (count($days) === 7 ? 'Every day' : implode(', ', $days)) . $at;
}

/** Does the policy approve patches of this severity by itself? */
function forkPatchPolicyApproves(array $policy, string $severity): bool
{
    return ($policy[strtolower($severity)] ?? '') === 'approve';
}

/*
 * ------------------------------------------------------------------ ITFlow glue (needs the database)
 */

/** The device of an asset's (rmmDevicesForAssets()) whose patches can be shown - a Windows PC in Tactical - or null. */
function forkPatchDevice(array $devices): ?array
{
    foreach ($devices as $device) {
        if (($device['rmm_provider_kind'] ?? '') === 'tactical' && $device['rmm_device_removed_at'] === null
            && strtolower((string) $device['rmm_device_platform']) === 'windows' && rmmProviderUsable($device)) {
            return $device;
        }
    }
    return null;
}

/** The PC's patches - ['ok', 'rows', 'error']. */
function forkPatches(array $device): array
{
    $answer = rmmTacticalRequest($device, 'GET', '/winupdate/' . rawurlencode((string) $device['rmm_device_remote_id']) . '/');
    if (!$answer['ok'] || !rmmIsList($answer['json'])) {
        return ['ok' => false, 'rows' => [], 'error' => $answer['ok'] ? 'Tactical RMM answered, but not with a list of patches' : (string) $answer['error']];
    }
    return ['ok' => true, 'rows' => forkPatchRows($answer['json']), 'error' => ''];
}

/** Its patch policy - ['ok', 'policy', 'timezone', 'last_installed', 'error']. */
function forkPatchPolicy(array $device): array
{
    $answer = rmmTacticalRequest($device, 'GET', '/agents/' . rawurlencode((string) $device['rmm_device_remote_id']) . '/');
    $policy = $answer['json']['effective_patch_policy'] ?? null;
    if (!$answer['ok'] || !is_array($policy)) {
        return ['ok' => false, 'policy' => [], 'timezone' => '', 'last_installed' => null, 'error' => $answer['ok'] ? 'Tactical RMM didn\'t say what its patch policy is' : (string) $answer['error']];
    }
    return ['ok' => true, 'policy' => $policy, 'timezone' => rmmText($answer['json']['timezone'] ?? '', 100),
        'last_installed' => rmmTime($answer['json']['patches_last_installed'] ?? null), 'error' => ''];
}
