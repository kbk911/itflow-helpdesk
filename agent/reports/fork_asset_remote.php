<?php

/*
 * Fork - Asset Time, Remote Sessions: each remote session or remote background opened from ITFlow, by
 * whom and on what (agent/post/fork_assets.php). When one ended isn't known.
 */

require_once "includes/inc_report.php";
reportEnforce('fork_asset_remote');

$period = reportPeriod('last_30');
$client_id = reportClientId();
$agent_id = reportAgentId();
$asset = forkReportAsset();

$rows = [];
if (forkAssetsReady()) {
    $sql = mysqli_query($mysqli, "SELECT fork_remote_sessions.*, asset_id, asset_client_id, COALESCE(asset_name, remote_hostname) AS asset, client_name, client_abbreviation, user_name,
            ticket_id, ticket_prefix, ticket_number, ticket_client_id
        FROM fork_remote_sessions LEFT JOIN assets ON asset_id = remote_asset_id LEFT JOIN clients ON client_id = remote_client_id
        LEFT JOIN users ON user_id = remote_user_id LEFT JOIN tickets ON ticket_id = remote_ticket_id AND ticket_client_id = remote_client_id
        WHERE " . reportRangeSql('remote_opened_at', $period) . reportClientSql('remote_client_id', $client_id)
        . ($agent_id ? " AND remote_user_id = $agent_id" : '') . ($asset ? ' AND remote_asset_id = ' . intval($asset['asset_id']) : '') . "
        ORDER BY remote_opened_at DESC, remote_id DESC");
    while ($row = mysqli_fetch_assoc($sql)) {
        $rows[] = $row + ['kind' => forkRemoteKinds()[$row['remote_kind']] ?? $row['remote_kind']];
    }
}
$kinds = array_count_values(array_column($rows, 'remote_kind'));

$columns = [
    'remote_opened_at' => ['label' => 'Opened', 'type' => 'date', 'csv' => function ($row) { return date('Y-m-d H:i', strtotime($row['remote_opened_at'])); },
        'html' => function ($row) { return escapeHtml(formatDateTime($row['remote_opened_at'])); }],
    'user_name' => ['label' => 'Agent'],
    'kind' => ['label' => 'What'],
    'asset' => ['label' => 'Asset', 'html' => function ($row) { return forkReportAssetLink($row, intval($row['remote_client_id'])); }],
    'client_name' => ['label' => 'Company', 'html' => function ($row) { return reportClientCell($row['remote_client_id'], $row['client_name'], $row['client_abbreviation'] ?? ''); }],
    'ticket' => ['label' => 'From ticket', 'csv' => function ($row) { return $row['ticket_id'] ? ticketReference($row) : ''; },
        'html' => function ($row) { return $row['ticket_id'] ? reportTicketLink($row, false) : '<span class="itflow-report-zero">–</span>'; }],
];

if (reportExporting()) {
    reportCsv("Remote Sessions {$period['start']} to {$period['end']}", $columns, $rows);
}

require_once "includes/inc_report_layout.php";
?>

<div class="itflow-report">
    <?php reportHeader('fork_asset_remote', ['period' => $period, 'client' => $client_id, 'agent' => $agent_id, 'controls' => forkReportAssetControl($asset), 'print_meta' => $asset['asset_name'] ?? '']); ?>
    <?= reportStats([
        ['label' => 'Remote sessions', 'value' => reportCount($kinds['control'] ?? 0)],
        ['label' => 'Remote background', 'value' => reportCount($kinds['background'] ?? 0)],
        ['label' => 'Assets', 'value' => reportCount(count(array_unique(array_column($rows, 'remote_asset_id'))))],
    ]) ?>
    <?= reportSectionOpen('Every session', 'Newest first') ?>
        <?= reportTable($columns, $rows, ['limit' => 200, 'empty' => 'No remote sessions opened from here in this period.']) ?>
    </div>
</div>

<?php require_once "../../includes/footer.php"; ?>
<script src="<?= staticFileUrl('/js/reports.js') ?>"></script>
