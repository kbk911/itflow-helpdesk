<?php

/*
 * Fork - open a remote session or remote background on a PC in its RMM, noting who did and when
 * (fork/functions/fork_assets.php). Opened in a new tab; it sends that tab on to the RMM, where the
 * tech's own sign-in decides what they may do. Loaded by agent/post.php with every other handler.
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_GET['fork_remote'])) {

    validateCSRFToken();
    enforceUserPermission('module_support');

    $kind = (string) $_GET['fork_remote'];
    $device = rmmDeviceById(intval($_GET['device_id'] ?? 0));
    $asset = $device ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT asset_id, asset_name, asset_client_id FROM assets WHERE asset_id = " . intval($device['rmm_device_asset_id']))) : null;
    if (!$asset) {
        flashAlert('That PC isn\'t an asset here any more.', 'error');
        redirect('/agent/index.php');
    }
    $client_id = intval($asset['asset_client_id']);
    enforceClientAccess($client_id);

    $urls = $device['rmm_device_removed_at'] === null && rmmProviderUsable($device) ? rmmDeviceUrls($device) : [];
    if (!isset(forkRemoteKinds()[$kind], $urls[$kind])) {
        flashAlert('A remote session can\'t be opened on that PC - it is no longer in its RMM, or the RMM is turned off here.', 'error');
        redirect("/agent/asset.php?client_id=$client_id&asset_id=" . intval($asset['asset_id']));
    }

    // Which ticket it was opened from, when that is one of this client's
    $ticket_id = intval($_GET['ticket_id'] ?? 0);
    if ($ticket_id && !mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM tickets WHERE ticket_id = $ticket_id AND ticket_client_id = $client_id"))) {
        $ticket_id = 0;
    }

    $hostname = escapeSql($device['rmm_device_hostname']);
    if (forkAssetsReady()) {
        mysqli_query($mysqli, "INSERT INTO fork_remote_sessions SET remote_kind = '$kind', remote_asset_id = " . intval($asset['asset_id']) . ", remote_client_id = $client_id,
            remote_hostname = '$hostname', remote_ticket_id = $ticket_id, remote_user_id = " . intval($session_user_id));
    }
    logAudit('Asset', forkRemoteKinds()[$kind], "$session_name opened a " . strtolower(forkRemoteKinds()[$kind]) . " on $hostname", $client_id, intval($asset['asset_id']));

    redirect($urls[$kind]);

}
