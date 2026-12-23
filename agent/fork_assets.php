<?php

/*
 * Fork - Assets in the main menu: every asset the agent can see, in one list, or grouped by company or by
 * client and site in Tactical RMM. Each says who is signed in and the time on it over the last 30 days,
 * and its menu opens a remote session (fork/functions/fork_assets.php, agent/post/fork_assets.php).
 * ITFlow's own list, with its bulk actions and more columns, is still assets.php.
 */

$sort = "asset_name";
$order = "ASC";

require_once "includes/inc_all.php";
enforceUserPermission('module_support');

$can_edit = lookupUserPermission('module_support') >= 2;

$grouping = forkAssetGrouping($_GET['group'] ?? '');
$groupings = ['' => ['All assets', 'fa-list'], 'company' => ['By company', 'fa-building'], 'tactical' => ['By Tactical client and site', 'fa-laptop-medical']];

$client_filter = intval($_GET['client'] ?? 0);
$client_query = $client_filter ? "AND asset_client_id = $client_filter" : '';

$status_filters = [
    'online' => ['Online', "AND rmm_device_status = 'online'"],
    'offline' => ['Offline', "AND rmm_device_id IS NOT NULL AND rmm_device_status != 'online'"],
    'patches' => ['Approved patches waiting', "AND rmm_device_patches_pending = 1"],
    'none' => ['Not in Tactical', "AND rmm_device_id IS NULL"],
];
$status_filter = isset($status_filters[$_GET['status'] ?? '']) ? (string) $_GET['status'] : '';
$status_query = $status_filter !== '' ? $status_filters[$status_filter][1] : '';

// Only these sort - anything else would be an unknown column
if (!in_array($sort, ['asset_name', 'asset_type', 'client_name', 'rmm_device_logged_user', 'rmm_device_last_seen_at'], true)) {
    $sort = 'asset_name';
}
$group_order = [
    '' => '',
    'company' => 'client_name IS NULL, client_name, client_id, ',
    'tactical' => "rmm_device_id IS NULL, rmm_client_name, rmm_clients.rmm_client_id, COALESCE(rmm_device_site, ''), ",
][$grouping];

// Each asset with the Tactical device that is it - the one seen last, if it has had more
$from = "FROM assets
    LEFT JOIN clients ON client_id = asset_client_id
    LEFT JOIN rmm_devices ON rmm_device_id = (SELECT picked.rmm_device_id FROM rmm_devices AS picked JOIN rmm_providers ON rmm_provider_id = picked.rmm_device_provider_id
        WHERE picked.rmm_device_asset_id = asset_id AND picked.rmm_device_removed_at IS NULL AND rmm_provider_kind = 'tactical'
        ORDER BY picked.rmm_device_last_seen_at DESC, picked.rmm_device_id LIMIT 1)
    LEFT JOIN rmm_clients ON rmm_clients.rmm_client_id = rmm_device_rmm_client_id
    WHERE asset_archived_at IS NULL AND client_archived_at IS NULL
    AND (asset_name LIKE '%$q%' OR asset_description LIKE '%$q%' OR asset_type LIKE '%$q%' OR asset_make LIKE '%$q%' OR asset_model LIKE '%$q%' OR asset_serial LIKE '%$q%'
        OR asset_os LIKE '%$q%' OR client_name LIKE '%$q%' OR rmm_client_name LIKE '%$q%' OR rmm_device_site LIKE '%$q%' OR rmm_device_logged_user LIKE '%$q%')
    $client_query $status_query" . clientScopeSql('asset_client_id');

$sql = mysqli_query($mysqli, "SELECT SQL_CALC_FOUND_ROWS asset_id, asset_name, asset_description, asset_type, asset_os, asset_client_id, client_id, client_name,
        rmm_device_id, rmm_device_site, rmm_device_logged_user, rmm_device_status, rmm_device_patches_pending, rmm_device_last_seen_at, rmm_clients.rmm_client_id, rmm_client_name
    $from ORDER BY $group_order $sort $order, asset_id LIMIT $record_from, $record_to");
$num_rows = mysqli_fetch_row(mysqli_query($mysqli, "SELECT FOUND_ROWS()"));

$assets = [];
while ($row = mysqli_fetch_assoc($sql)) {
    $assets[intval($row['asset_id'])] = $row;
}
$assets_rmm = rmmDevicesForAssets(array_keys($assets));
$assets_times = forkAssetTimes(array_keys($assets));

// How many each group has, over every page
$group_counts = [];
if ($grouping !== '') {
    $sql = mysqli_query($mysqli, "SELECT client_id, client_name, rmm_device_id, rmm_device_site, rmm_clients.rmm_client_id, rmm_client_name, COUNT(*) AS num $from
        GROUP BY " . ($grouping === 'company' ? 'client_id' : "rmm_device_id IS NULL, rmm_clients.rmm_client_id, COALESCE(rmm_device_site, '')"));
    while ($row = mysqli_fetch_assoc($sql)) {
        $group_counts[forkAssetGroupOf($row, $grouping)[0]] = intval($row['num']);
    }
}

$can_report_signins = reportCanOpen('fork_asset_signins');
$can_report_time = reportCanOpen('fork_asset_time');
$columns = $grouping === '' ? 9 : 8; // not the one the group's own heading says
$group_open = null;
$none = '<span class="text-body-secondary">-</span>';

?>

<div class="card" data-fork-assets>
    <div class="card-header bg-dark py-2">
        <h3 class="card-title mt-2"><i class="fas fa-fw fa-desktop me-2"></i>Assets</h3>
        <div class="card-tools">
            <?php if ($can_report_signins) { ?>
                <a class="btn btn-outline-light" href="reports/fork_asset_signins.php"><i class="fas fa-fw fa-user-clock"></i><span class="d-none d-lg-inline ms-2">Time report</span></a>
            <?php } ?>
            <?php if ($can_edit) { ?>
                <button type="button" class="btn btn-primary ajax-modal" data-modal-size="lg" data-modal-url="modals/asset/asset_add.php"><i class="fas fa-plus"></i><span class="d-none d-lg-inline ms-2">New Asset</span></button>
            <?php } ?>
        </div>
    </div>

    <div class="card-header py-3">
        <form autocomplete="off">
            <input type="hidden" name="group" value="<?= $grouping ?>">
            <div class="row g-2 align-items-center">
                <div class="col-lg-4 col-md-6">
                    <div class="input-group">
                        <input type="search" class="form-control" name="q" value="<?= stripslashes(escapeHtml($q)) ?>" placeholder="Search assets..." title="Name, serial number, company, Tactical site, who is signed in">
                        <button class="btn btn-dark" title="Search"><i class="fas fa-search"></i></button>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <select class="form-select select2" name="client" onchange="this.form.submit()" aria-label="Company">
                        <option value="">- Any company -</option>
                        <?php
                        $sql_clients = mysqli_query($mysqli, "SELECT DISTINCT client_id, client_name, client_abbreviation FROM clients JOIN assets ON asset_client_id = client_id
                            WHERE client_archived_at IS NULL AND asset_archived_at IS NULL " . clientScopeSql('clients.client_id') . " ORDER BY client_name");
                        while ($row = mysqli_fetch_assoc($sql_clients)) { ?>
                            <option value="<?= intval($row['client_id']) ?>" <?= $client_filter === intval($row['client_id']) ? 'selected' : '' ?><?= selectOptionClient($row['client_id'], $row['client_name'], $row['client_abbreviation'] ?? '') ?>><?= escapeHtml($row['client_name']) ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <select class="form-select select2" name="status" onchange="this.form.submit()" aria-label="Status in Tactical">
                        <option value="">- Any status -</option>
                        <?php foreach ($status_filters as $key => [$label]) { ?>
                            <option value="<?= $key ?>" <?= $status_filter === $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php } ?>
                    </select>
                </div>
            </div>
        </form>
        <nav class="nav nav-pills itflow-asset-tabs mt-2 flex-nowrap overflow-auto" aria-label="Group assets">
            <?php foreach ($groupings as $key => [$label, $icon]) { ?>
                <a class="nav-link text-nowrap <?= $grouping === $key ? 'active' : '' ?>" href="?<?= escapeHtml(http_build_query(array_filter(['group' => $key, 'q' => $_GET['q'] ?? '', 'client' => $client_filter ?: '', 'status' => $status_filter], 'strlen'))) ?>"><i class="fas fa-fw <?= $icon ?> me-1"></i><?= $label ?></a>
            <?php } ?>
        </nav>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 itflow-asset-table itflow-list-stack">
            <thead class="<?= $num_rows[0] ? '' : 'd-none' ?> text-nowrap table-light">
                <tr>
                    <th><?= sortLink('asset_name', 'Name') ?></th>
                    <th><?= sortLink('asset_type', 'Type / OS') ?></th>
                    <?php if ($grouping !== 'company') { ?><th><?= sortLink('client_name', 'Company') ?></th><?php } ?>
                    <?php if ($grouping !== 'tactical') { ?><th>Tactical client / site</th><?php } ?>
                    <th><?= sortLink('rmm_device_logged_user', 'User') ?></th>
                    <th>Patches</th>
                    <th class="text-end" title="How long someone was signed in to it, last 30 days">Signed in<div class="small fw-normal text-body-secondary">30 days</div></th>
                    <th class="text-end" title="Time worked on its tickets, last 30 days">Ticket time<div class="small fw-normal text-body-secondary">30 days</div></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($assets as $asset_id => $row) {
                $client_id = intval($row['asset_client_id']);
                if ($grouping !== '') {
                    [$group_key, $group_name] = forkAssetGroupOf($row, $grouping);
                    if ($group_key !== $group_open) {
                        $group_open = $group_key; ?>
                        <tr class="table-light" data-fork-asset-group><td colspan="<?= $columns ?>" class="fw-semibold">
                            <i class="fas fa-fw <?= $groupings[$grouping][1] ?> text-secondary me-2"></i><?= escapeHtml($group_name) ?>
                            <span class="badge rounded-pill text-bg-secondary fw-normal ms-1"><?= number_format($group_counts[$group_key] ?? 0) ?></span>
                        </td></tr>
                    <?php }
                }
                $devices = $assets_rmm[$asset_id] ?? [];
                $times = $assets_times[$asset_id];
                $remote_menu = forkAssetMenuHtml($devices);
                $user = trim((string) $row['rmm_device_logged_user']);
                $asset_url = "asset.php?client_id=$client_id&asset_id=$asset_id"; ?>
                <tr data-fork-asset="<?= $asset_id ?>">
                    <td class="position-relative itflow-asset-name-cell">
                        <div class="d-flex align-items-center gap-3">
                            <span class="itflow-asset-icon itflow-asset-tone-<?= assetTypeTone($row['asset_type']) ?>" aria-hidden="true"><i class="fas fa-fw fa-<?= getAssetIcon($row['asset_type']) ?>"></i></span>
                            <div class="min-w-0">
                                <a class="fw-semibold text-body stretched-link" href="<?= $asset_url ?>"><?= escapeHtml($row['asset_name']) ?></a>
                                <?= rmmDeviceStateDot($devices) ?>
                                <?php if ((string) $row['asset_description'] !== '') { ?><div class="small text-body-secondary text-truncate itflow-asset-desc"><?= escapeHtml($row['asset_description']) ?></div><?php } ?>
                            </div>
                        </div>
                    </td>
                    <td data-label="Type"><?= escapeHtml($row['asset_type']) ?>
                        <?php if ((string) $row['asset_os'] !== '') { ?><div class="small text-body-secondary"><i class="<?= assetOsIcon($row['asset_os']) ?> fa-fw me-1"></i><?= escapeHtml($row['asset_os']) ?></div><?php } ?>
                    </td>
                    <?php if ($grouping !== 'company') { ?>
                        <td data-label="Company"><?php if ($client_id) { ?><a data-client-card="<?= $client_id ?>" href="assets.php?client_id=<?= $client_id ?>"><?= escapeHtml($row['client_name']) ?></a><?php } else { echo $none; } ?></td>
                    <?php } ?>
                    <?php if ($grouping !== 'tactical') { ?>
                        <td data-label="Tactical"><?= $row['rmm_device_id'] ? escapeHtml(forkAssetGroupOf($row, 'tactical')[1]) : $none ?></td>
                    <?php } ?>
                    <td data-label="User"><?= $user !== '' ? escapeHtml($user) : $none ?>
                        <?php if ($row['rmm_device_id'] && $row['rmm_device_status'] !== 'online' && $row['rmm_device_last_seen_at']) { ?><div class="small text-body-secondary text-nowrap">Last seen <?= escapeHtml(timeAgo($row['rmm_device_last_seen_at'])) ?></div><?php } ?>
                    </td>
                    <td data-label="Patches"><?php if (forkPatchDevice($devices)) { ?><a class="text-nowrap" href="fork_patches.php?asset_id=<?= $asset_id ?>"><?= $row['rmm_device_patches_pending'] ? '<span class="badge rounded-pill text-bg-warning fw-normal" title="Approved, not installed yet">Waiting to install</span>' : 'View' ?></a><?php } else { echo $none; } ?></td>
                    <?php foreach ([['signin', 'Signed in', $can_report_signins, 'fork_asset_signins'], ['ticket', 'Ticket time', $can_report_time, 'fork_asset_time']] as [$kind, $label, $can_report, $report]) {
                        $time = $times[$kind] ? escapeHtml(reportDuration($times[$kind])) : ''; ?>
                        <td class="text-end text-nowrap" data-label="<?= $label ?>"><?php if ($time === '') { echo $none; } elseif ($can_report) { ?><a class="text-body" href="reports/<?= $report ?>.php?period=last_30&asset_id=<?= $asset_id ?>"><?= $time ?></a><?php } else { echo $time; } ?></td>
                    <?php } ?>
                    <td class="text-end">
                        <div class="dropdown dropstart">
                            <button class="btn btn-sm btn-light" title="Actions" type="button" data-bs-toggle="dropdown"><i class="fas fa-fw fa-ellipsis-v"></i></button>
                            <div class="dropdown-menu">
                                <?= $remote_menu ?>
                                <a class="dropdown-item" href="<?= $asset_url ?>"><i class="fas fa-fw fa-eye text-secondary me-2"></i>View asset</a>
                                <?php if ($can_report_signins) { ?><a class="dropdown-item" href="reports/fork_asset_signins.php?period=last_30&asset_id=<?= $asset_id ?>"><i class="fas fa-fw fa-user-clock text-secondary me-2"></i>Time report</a><?php } ?>
                                <?php if ($can_edit) { ?><a class="dropdown-item ajax-modal" href="#" data-modal-size="lg" data-modal-url="modals/asset/asset_edit.php?id=<?= $asset_id ?>"><i class="fas fa-fw fa-edit text-secondary me-2"></i>Edit</a><?php } ?>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
    <?php
    $empty_state = ['thing' => 'assets', 'icon' => 'fa-desktop', 'views' => ['group'], 'text' => 'Computers, servers and network gear, for every company.'];
    require_once "../includes/filter_footer.php"; ?>
</div>

<?php
$page_title = 'Assets'; // the browser tab's, else made from the file name
require_once "../includes/footer.php";
