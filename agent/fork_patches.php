<?php

/*
 * Fork - an asset's Windows patches, live from Tactical RMM: the ones it needs, approved, ignored and
 * installed, and when they install (fork/functions/fork_patches.php). Approve, ignore, scan and install
 * post to agent/post/fork_patches.php and need Support edit access.
 */

require_once "includes/inc_all.php";
enforceUserPermission('module_support');

$asset_id = intval($_GET['asset_id'] ?? 0);
$asset = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT asset_id, asset_name, asset_client_id, client_name FROM assets LEFT JOIN clients ON client_id = asset_client_id
    WHERE asset_id = $asset_id" . clientScopeSql('asset_client_id')));
$device = $asset ? forkPatchDevice(rmmDevicesForAsset($asset_id)) : null;
if (!$device) { ?>
    <div class="alert alert-warning">Patches show for Windows PCs in Tactical RMM - that asset isn't one, or you can't see it. <a href="fork_assets.php">Back to Assets</a></div>
    <?php require_once "../includes/footer.php";
    return;
}

$client_id = intval($asset['asset_client_id']);
$can_act = forkRmmCanAct(lookupUserPermission('module_support'));
$patches = forkPatches($device);
$policy = forkPatchPolicy($device);
$schedule = forkPatchSchedule($policy['policy']);

$states = [
    'required' => ['To approve', 'fa-exclamation-circle', 'Missing, and nobody has approved them'],
    'approved' => ['Approved, waiting to install', 'fa-tasks', 'These go in at the next scheduled time, or with Install approved now'],
    'ignored' => ['Ignored', 'fa-ban', ''],
    'installed' => ['Installed', 'fa-check', ''],
];
$by_state = array_fill_keys(array_keys($states), []);
foreach ($patches['rows'] as $row) {
    $by_state[$row['state']][] = $row;
}
$state = isset($states[$_GET['state'] ?? '']) ? (string) $_GET['state'] : ($by_state['required'] || !$by_state['approved'] ? 'required' : 'approved');
$rows = $by_state[$state];
$can_change = $can_act && $state !== 'installed' && $rows;
$severity_tones = ['Critical' => 'danger', 'Important' => 'warning', 'Moderate' => 'info', 'Low' => 'secondary', 'Other' => 'secondary'];
$approvals = ['approve' => 'Approved automatically', 'ignore' => 'Ignored', 'manual' => 'By hand'];

?>

<form action="post.php" method="post" data-fork-patches>
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="asset_id" value="<?= $asset_id ?>">
    <div class="card">
        <div class="card-header bg-dark py-2">
            <h3 class="card-title mt-2"><i class="fas fa-fw fa-shield-alt me-2"></i>Patches on <a class="text-reset" href="asset.php?client_id=<?= $client_id ?>&asset_id=<?= $asset_id ?>"><?= escapeHtml($asset['asset_name']) ?></a>
                <small class="opacity-75 ms-1"><?= escapeHtml($asset['client_name'] ?? '') ?></small></h3>
            <?php if ($can_act) { ?>
                <div class="card-tools">
                    <button type="submit" class="btn btn-outline-light" name="fork_patch_run" value="patch_scan"><i class="fas fa-fw fa-search"></i><span class="d-none d-lg-inline ms-2">Scan now</span></button>
                    <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#forkPatchInstall"><i class="fas fa-fw fa-download"></i><span class="d-none d-lg-inline ms-2">Install approved now</span></button>
                </div>
            <?php } ?>
        </div>
        <?php if ($can_act) { ?>
            <div class="collapse" id="forkPatchInstall">
                <div class="card-body border-bottom">
                    <p class="mb-2">This starts installing the approved patches on <strong><?= escapeHtml($device['rmm_device_hostname']) ?></strong> straight away, and any others its policy approves automatically. It may restart, depending on that policy.</p>
                    <button type="submit" class="btn btn-danger" name="fork_patch_run" value="patch_install">Install now</button>
                </div>
            </div>
        <?php } ?>
        <div class="card-body border-bottom">
            <?php if (!$policy['ok']) { ?>
                <div class="text-warning-emphasis"><i class="fas fa-fw fa-exclamation-triangle me-1"></i>The schedule couldn't be read: <?= escapeHtml($policy['error']) ?></div>
            <?php } else { ?>
                <div class="row g-3">
                    <div class="col-md-4"><div class="small text-body-secondary">Installs approved patches</div>
                        <strong data-fork-patch-schedule><?= $schedule !== '' ? escapeHtml($schedule) : 'No schedule set' ?></strong>
                        <div class="small text-body-secondary"><?= $schedule !== '' ? 'The PC\'s own time' . ($policy['timezone'] !== '' ? ', ' . escapeHtml($policy['timezone']) : '') : 'Only when someone installs them' ?></div></div>
                    <div class="col-md-4"><div class="small text-body-secondary">Approval by severity</div>
                        <?php foreach (FORK_PATCH_SEVERITIES as $severity) { ?>
                            <div class="small"><?= $severity ?>: <?= $approvals[$policy['policy'][strtolower($severity)] ?? ''] ?? 'By hand' ?></div>
                        <?php } ?></div>
                    <div class="col-md-4"><div class="small text-body-secondary">Restart after installing</div>
                        <strong><?= ['never' => 'Never', 'required' => 'When a patch needs it', 'always' => 'Always'][$policy['policy']['reboot_after_install'] ?? ''] ?? 'Not set' ?></strong>
                        <div class="small text-body-secondary mt-1">Last scheduled install: <?= $policy['last_installed'] ? escapeHtml(formatDateTime($policy['last_installed'])) : 'never' ?></div></div>
                </div>
                <div class="small text-body-secondary mt-2">The schedule and automatic approval are set in Tactical RMM, on the PC or its automation policy.</div>
            <?php } ?>
        </div>
        <?php if (!$patches['ok']) { ?>
            <div class="card-body"><div class="alert alert-warning mb-0">The patches couldn't be read: <?= escapeHtml($patches['error']) ?>. The API key's role in Tactical needs Manage Windows Updates.</div></div>
        <?php } else { ?>
            <div class="card-header py-3">
                <nav class="nav nav-pills itflow-asset-tabs flex-nowrap overflow-auto" aria-label="Patches">
                    <?php foreach ($states as $key => [$label, $icon]) { ?>
                        <a class="nav-link text-nowrap <?= $state === $key ? 'active' : '' ?>" href="?asset_id=<?= $asset_id ?>&state=<?= $key ?>"><i class="fas fa-fw <?= $icon ?> me-1"></i><?= $label ?> <span class="badge rounded-pill ms-1"><?= count($by_state[$key]) ?></span></a>
                    <?php } ?>
                </nav>
                <?php if ($states[$state][2] !== '') { ?><div class="small text-body-secondary mt-2"><?= $states[$state][2] ?></div><?php } ?>
                <?php if ($can_change) { ?>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <?php foreach (forkPatchActions() as $action => $label) {
                            if ($action === ['required' => 'nothing', 'approved' => 'approve', 'ignored' => 'ignore'][$state]) {
                                continue;
                            } ?>
                            <button type="submit" class="btn btn-sm <?= $action === 'approve' ? 'btn-primary' : 'btn-outline-secondary' ?>" name="fork_patch_action" value="<?= $action ?>"><?= $action === 'nothing' && $state === 'ignored' ? 'Stop ignoring' : $label ?> ticked</button>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr>
                        <?php if ($can_change) { ?><th><input class="form-check-input" type="checkbox" onclick="document.querySelectorAll('[name=\'patch_ids[]\']').forEach(box => box.checked = this.checked)" aria-label="Tick all"></th><?php } ?>
                        <th>Severity</th><th>Patch</th><th><?= $state === 'installed' ? 'Installed' : 'Status' ?></th></tr></thead>
                    <tbody>
                    <?php if (!$rows) { ?><tr><td colspan="4" class="text-center text-body-secondary py-4">None<?= $state === 'required' ? ' - nothing is waiting for approval' : '' ?></td></tr><?php } ?>
                    <?php foreach ($rows as $row) { ?>
                        <tr data-fork-patch="<?= $row['id'] ?>">
                            <?php if ($can_change) { ?><td><input class="form-check-input" type="checkbox" name="patch_ids[]" value="<?= $row['id'] ?>" aria-label="Tick <?= escapeHtml($row['kb']) ?>"></td><?php } ?>
                            <td><span class="badge rounded-pill text-bg-<?= $severity_tones[$row['severity']] ?> fw-normal"><?= $row['severity'] ?></span></td>
                            <td><?= escapeHtml($row['title']) ?><?php if ($row['kb'] !== '') { ?><div class="small text-body-secondary"><?= escapeHtml($row['kb']) ?></div><?php } ?></td>
                            <td class="small text-nowrap"><?php if ($state === 'installed') { echo $row['installed_at'] ? escapeHtml(formatDateTime($row['installed_at'])) : 'Before Tactical'; }
                                elseif (strtolower($row['result']) === 'failed') { ?><span class="text-danger-emphasis">Failed last time</span><?php }
                                elseif ($state !== 'approved' && forkPatchPolicyApproves($policy['policy'], $row['severity'])) { ?><span class="text-warning-emphasis">Its policy will approve it</span><?php }
                                else { echo $states[$state][0]; } ?></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</form>

<?php
$page_title = 'Patches'; // the browser tab's, else made from the file name
require_once "../includes/footer.php";
