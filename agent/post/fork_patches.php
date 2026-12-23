<?php

/*
 * Fork - approve or ignore an asset's Windows patches, scan for them or install the approved ones, in
 * Tactical RMM, from agent/fork_patches.php (fork/functions/fork_patches.php).
 * Loaded by agent/post.php with every other handler.
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['fork_patch_action']) || isset($_POST['fork_patch_run'])) {

    validateCSRFToken();
    enforceUserPermission('module_support', 2);

    $asset_id = intval($_POST['asset_id'] ?? 0);
    $asset = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT asset_client_id FROM assets WHERE asset_id = $asset_id"));
    $client_id = intval($asset['asset_client_id'] ?? 0);
    enforceClientAccess($client_id);
    $device = $asset ? forkPatchDevice(rmmDevicesForAsset($asset_id)) : null;
    if (!$device) {
        flashAlert('That asset isn\'t a Windows PC in Tactical RMM.', 'error');
        redirect('/agent/fork_assets.php');
    }
    $hostname = (string) $device['rmm_device_hostname'];

    if (isset($_POST['fork_patch_run'])) {
        $run = (string) $_POST['fork_patch_run'];
        if (!in_array($run, ['patch_scan', 'patch_install'], true)) {
            redirect("/agent/fork_patches.php?asset_id=$asset_id");
        }
        $label = forkRmmActions()[$run];
        $result = forkRmmRun($device, $run);
        logAudit('Asset', 'RMM Action', "$session_name ran " . escapeSql("$label on $hostname" . ($result['ok'] ? '' : " - it failed: {$result['error']}")), $client_id, $asset_id);
        if ($result['ok']) {
            flashAlert(escapeHtml($label) . ' sent to <strong>' . escapeHtml($hostname) . '</strong>. It works in the background - look again in a few minutes.');
        } else {
            flashAlert(escapeHtml($label) . ' on <strong>' . escapeHtml($hostname) . '</strong> failed: ' . escapeHtml($result['error']), 'error');
        }
        redirect("/agent/fork_patches.php?asset_id=$asset_id");
    }

    $action = (string) $_POST['fork_patch_action'];
    $patches = isset(forkPatchActions()[$action]) ? forkPatches($device) : ['ok' => false, 'rows' => [], 'error' => 'that can\'t be done to a patch'];
    if (!$patches['ok']) {
        flashAlert('Nothing was changed: ' . escapeHtml($patches['error']), 'error');
        redirect("/agent/fork_patches.php?asset_id=$asset_id");
    }
    // Only this PC's own patches, as Tactical lists them now
    $ids = forkPatchPick($patches['rows'], (array) ($_POST['patch_ids'] ?? []));
    if (!$ids) {
        flashAlert('Tick the patches first.', 'error');
        redirect();
    }
    $names = array_column($patches['rows'], 'kb', 'id');
    $done = [];
    $error = '';
    foreach ($ids as $id) {
        $result = forkRmmHttp($device, 'PUT', "/winupdate/$id/", ['action' => $action], 30);
        if (!$result['ok']) {
            $error = $result['error'];
            break; // the rest would most likely fail the same way, each after its own wait
        }
        $done[] = $names[$id] !== '' ? $names[$id] : "patch $id";
    }
    $did = ['approve' => 'approved', 'ignore' => 'ignored', 'nothing' => 'cleared the approval of'][$action];
    if ($done) {
        logAudit('Asset', 'Patches', "$session_name " . escapeSql("$did " . implode(', ', $done) . " on $hostname"), $client_id, $asset_id);
    }
    $count = count($done) . ' of ' . count($ids) . ' patch' . (count($ids) === 1 ? '' : 'es');
    if ($error !== '') {
        flashAlert("Changed $count, then Tactical stopped it: " . escapeHtml($error), 'error');
    } else {
        flashAlert("Changed $count on <strong>" . escapeHtml($hostname) . '</strong>.' . ($action === 'approve' ? ' Approved patches install at the scheduled time, or with Install approved now.' : ''));
    }
    redirect("/agent/fork_patches.php?asset_id=$asset_id");

}
