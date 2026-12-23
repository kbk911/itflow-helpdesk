<?php

/*
 * Fork - Asset Time, PC Sign-ins: who was signed in to each PC, from when to when, as each RMM sync
 * saw it (fork/functions/fork_assets.php). Hours are only those inside the period.
 */

require_once "includes/inc_report.php";
reportEnforce('fork_asset_signins');

$period = reportPeriod('last_30');
$client_id = reportClientId();
$asset = forkReportAsset();

$rows = [];
if (forkAssetsReady()) {
    $sql = mysqli_query($mysqli, "SELECT fork_asset_signins.*, asset_id, asset_client_id, COALESCE(asset_name, signin_hostname) AS asset, client_name, client_abbreviation,
            rmm_device_status = 'online' AND rmm_device_removed_at IS NULL AND signin_seen_at >= rmm_device_synced_at - INTERVAL 30 SECOND AS still_in
        FROM fork_asset_signins LEFT JOIN rmm_devices ON rmm_device_provider_id = signin_provider_id AND rmm_device_remote_id = signin_remote_id
        LEFT JOIN assets ON asset_id = signin_asset_id LEFT JOIN clients ON client_id = signin_client_id
        WHERE signin_seen_at >= '{$period['start']}' AND signin_started_at < '{$period['end']}' + INTERVAL 1 DAY"
        . reportClientSql('signin_client_id', $client_id) . ($asset ? ' AND signin_asset_id = ' . intval($asset['asset_id']) : '') . "
        ORDER BY signin_started_at DESC, signin_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $rows[] = $row + ['seconds' => forkSigninSeconds($row, $period['start'], $period['end'])];
    }
}

// Each PC, with its people
$assets = [];
foreach ($rows as $row) {
    $key = $row['signin_client_id'] . '|' . $row['signin_asset_id'];
    $assets[$key] = $assets[$key] ?? ['seconds' => 0, 'count' => 0, 'users' => []] + $row;
    $assets[$key]['seconds'] += $row['seconds'];
    $assets[$key]['count']++;
    $assets[$key]['users'][mb_strtolower($row['signin_user'])] = $row['signin_user'];
}
foreach ($assets as &$each) {
    $each['people'] = implode(', ', $each['users']);
}
unset($each);
usort($assets, function ($a, $b) { return $b['seconds'] <=> $a['seconds']; });

$asset_column = ['label' => 'Asset', 'html' => function ($row) { return forkReportAssetLink($row, intval($row['signin_client_id'])); }];
$client_column = ['label' => 'Company', 'html' => function ($row) { return reportClientCell($row['signin_client_id'], $row['client_name'], $row['client_abbreviation'] ?? ''); }];
$asset_columns = [
    'asset' => $asset_column,
    'client_name' => $client_column,
    'people' => ['label' => 'Who'],
    'count' => ['label' => 'Sign-ins', 'type' => 'count'],
    'seconds' => ['label' => 'Hours signed in', 'type' => 'hours', 'class' => 'fw-semibold'],
];
$csv_date = function ($key) { return function ($row) use ($key) { return date('Y-m-d H:i', strtotime($row[$key])); }; };
$columns = [
    'signin_user' => ['label' => 'Who'],
    'asset' => $asset_column,
    'client_name' => $client_column,
    'signin_started_at' => ['label' => 'From', 'type' => 'date', 'csv' => $csv_date('signin_started_at'), 'html' => function ($row) { return escapeHtml(formatDateTime($row['signin_started_at'])); }],
    'signin_seen_at' => ['label' => 'Until', 'type' => 'date', 'csv' => $csv_date('signin_seen_at'), 'html' => function ($row) {
        return $row['still_in'] // there when the PC last synced
            ? '<span class="text-success-emphasis">Still signed in</span> <span class="small text-body-secondary">at ' . escapeHtml(formatTime($row['signin_seen_at'])) . '</span>'
            : escapeHtml(formatDateTime($row['signin_seen_at']));
    }],
    'seconds' => ['label' => 'Hours', 'type' => 'hours'],
];
$total = array_sum(array_column($rows, 'seconds'));
$totals = ['seconds' => $total];

if (reportExporting('assets')) {
    reportCsv("PC Sign-ins by asset {$period['start']} to {$period['end']}", $asset_columns, $assets, ['asset' => 'Total', 'count' => count($rows)] + $totals);
}
if (reportExporting()) {
    reportCsv("PC Sign-ins {$period['start']} to {$period['end']}", $columns, $rows, ['signin_user' => 'Total'] + $totals);
}

require_once "includes/inc_report_layout.php";
?>

<div class="itflow-report">
    <?php reportHeader('fork_asset_signins', ['period' => $period, 'client' => $client_id, 'controls' => forkReportAssetControl($asset), 'print_meta' => $asset['asset_name'] ?? '',
        'export' => ['signins' => 'Every sign-in', 'assets' => 'By asset'],
        'note' => 'Tactical RMM says who is signed in at each sync, every 15 minutes, so times are right to about that. A locked PC still counts as signed in. Recording started when this was installed.']); ?>
    <?= reportStats([
        ['label' => 'Hours signed in', 'value' => reportHours($total) . ' h'],
        ['label' => 'Sign-ins', 'value' => reportCount(count($rows))],
        ['label' => 'PCs', 'value' => reportCount(count($assets))],
        ['label' => 'People', 'value' => reportCount(count(array_unique(array_map(function ($row) { return $row['signin_client_id'] . '|' . mb_strtolower($row['signin_user']); }, $rows))))],
    ]) ?>
    <?php if (!$asset) { ?>
        <?= reportSectionOpen('By asset', 'Most hours first') ?>
            <?= reportTable($asset_columns, $assets, ['limit' => 100, 'export_table' => 'assets', 'empty' => 'No sign-ins recorded in this period.', 'totals' => ['asset' => 'Total', 'count' => count($rows)] + $totals]) ?>
        </div>
    <?php } ?>
    <?= reportSectionOpen('Every sign-in', 'Newest first') ?>
        <?= reportTable($columns, $rows, ['limit' => 200, 'export_table' => 'signins', 'empty' => 'No sign-ins recorded in this period.', 'totals' => ['signin_user' => 'Total'] + $totals]) ?>
    </div>
</div>

<?php require_once "../../includes/footer.php"; ?>
<script src="<?= staticFileUrl('/js/reports.js') ?>"></script>
