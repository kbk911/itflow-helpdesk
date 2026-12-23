<?php

/*
 * Fork - Asset Time, Ticket Time: time worked on the tickets each asset is linked to, by the date it was
 * logged. A ticket with two assets counts in full on each, and once in the figures along the top.
 */

require_once "includes/inc_report.php";
reportEnforce('fork_asset_time');

$period = reportPeriod('last_30');
$client_id = reportClientId();
$agent_id = reportAgentId();
$asset = forkReportAsset();

// A ticket's assets are its client's; one that has since moved to another client isn't this ticket's to show
$sql = mysqli_query($mysqli, "SELECT assets.asset_id, asset_client_id, asset_name AS asset, client_name, client_abbreviation, user_name,
        ticket_reply_id, ticket_reply_created_at, TIME_TO_SEC(ticket_reply_time_worked) AS seconds,
        tickets.ticket_id, ticket_prefix, ticket_number, ticket_subject, ticket_client_id, ticket_billable
    FROM " . forkAssetTicketsSql() . " AS linked
    JOIN tickets ON tickets.ticket_id = linked.ticket_id
    JOIN assets ON assets.asset_id = linked.asset_id AND asset_client_id = ticket_client_id
    JOIN ticket_replies ON ticket_reply_ticket_id = tickets.ticket_id
    LEFT JOIN clients ON client_id = ticket_client_id
    LEFT JOIN users ON user_id = ticket_reply_by
    WHERE ticket_archived_at IS NULL AND ticket_reply_archived_at IS NULL AND TIME_TO_SEC(ticket_reply_time_worked) > 0
    AND " . reportRangeSql('ticket_reply_created_at', $period) . reportClientSql('ticket_client_id', $client_id)
    . ($agent_id ? " AND ticket_reply_by = $agent_id" : '') . ($asset ? ' AND assets.asset_id = ' . intval($asset['asset_id']) : '') . "
    ORDER BY ticket_reply_created_at DESC, ticket_reply_id DESC, asset_name");
$rows = [];
$assets = [];
$once = []; // each piece of time, whichever assets it is on
while ($row = mysqli_fetch_assoc($sql)) {
    $row['seconds'] = intval($row['seconds']);
    $row['billable'] = intval($row['ticket_billable']) ? $row['seconds'] : 0;
    $rows[] = $row;
    $once[intval($row['ticket_reply_id'])] = $row;
    $id = intval($row['asset_id']);
    $assets[$id] = $assets[$id] ?? ['seconds' => 0, 'billable' => 0, 'ticket_ids' => []] + $row;
    $assets[$id]['seconds'] += $row['seconds'];
    $assets[$id]['billable'] += $row['billable'];
    $assets[$id]['ticket_ids'][$row['ticket_id']] = true;
}
foreach ($assets as &$each) {
    $each['tickets'] = count($each['ticket_ids']);
}
unset($each);
usort($assets, function ($a, $b) { return $b['seconds'] <=> $a['seconds']; });

$total = array_sum(array_column($once, 'seconds'));
$billable = array_sum(array_column($once, 'billable'));
$tickets = count(array_unique(array_column($once, 'ticket_id')));

$asset_column = ['label' => 'Asset', 'html' => function ($row) { return forkReportAssetLink($row, intval($row['ticket_client_id'])); }];
$client_column = ['label' => 'Company', 'html' => function ($row) { return reportClientCell($row['ticket_client_id'], $row['client_name'], $row['client_abbreviation'] ?? ''); }];
$asset_columns = [
    'asset' => $asset_column,
    'client_name' => $client_column,
    'tickets' => ['label' => 'Tickets', 'type' => 'count'],
    'billable' => ['label' => 'Billable', 'type' => 'hours', 'title' => 'Time on billable tickets'],
    'seconds' => ['label' => 'Hours logged', 'type' => 'hours', 'class' => 'fw-semibold'],
];
$columns = [
    'ticket_reply_created_at' => ['label' => 'Logged', 'type' => 'date', 'csv' => function ($row) { return date('Y-m-d H:i', strtotime($row['ticket_reply_created_at'])); },
        'html' => function ($row) { return escapeHtml(formatDateTime($row['ticket_reply_created_at'])); }],
    'asset' => $asset_column,
    'client_name' => $client_column,
    'ticket' => ['label' => 'Ticket', 'csv' => function ($row) { return ticketReference($row) . ' ' . $row['ticket_subject']; }, 'html' => function ($row) { return reportTicketLink($row); }],
    'user_name' => ['label' => 'Agent'],
    'seconds' => ['label' => 'Hours', 'type' => 'hours'],
];
$totals = ['tickets' => $tickets, 'billable' => $billable, 'seconds' => $total];

if (reportExporting('assets')) {
    reportCsv("Ticket Time by asset {$period['start']} to {$period['end']}", $asset_columns, $assets, ['asset' => 'Total, each ticket once'] + $totals);
}
if (reportExporting()) {
    reportCsv("Ticket Time by asset detail {$period['start']} to {$period['end']}", $columns, $rows, ['ticket_reply_created_at' => null, 'asset' => 'Total, each ticket once', 'seconds' => $total]);
}

require_once "includes/inc_report_layout.php";
?>

<div class="itflow-report">
    <?php reportHeader('fork_asset_time', ['period' => $period, 'client' => $client_id, 'agent' => $agent_id, 'controls' => forkReportAssetControl($asset), 'print_meta' => $asset['asset_name'] ?? '',
        'export' => ['detail' => 'Every entry', 'assets' => 'By asset']]); ?>
    <?= reportStats([
        ['label' => 'Hours logged', 'value' => reportHours($total) . ' h'],
        ['label' => 'Billable', 'value' => reportHours($billable) . ' h'],
        ['label' => 'Tickets', 'value' => reportCount($tickets)],
        ['label' => 'Assets', 'value' => reportCount(count($assets))],
    ]) ?>
    <?php if (!$asset) { ?>
        <?= reportSectionOpen('By asset', 'Most hours first') ?>
            <?= reportTable($asset_columns, $assets, ['limit' => 100, 'export_table' => 'assets', 'empty' => 'No time logged on tickets with an asset in this period.', 'totals' => ['asset' => 'Total, each ticket once'] + $totals]) ?>
        </div>
    <?php } ?>
    <?= reportSectionOpen('Every entry', 'Newest first') ?>
        <?= reportTable($columns, $rows, ['limit' => 200, 'export_table' => 'detail', 'empty' => 'No time logged on tickets with an asset in this period.', 'totals' => ['ticket_reply_created_at' => 'Total, each ticket once', 'seconds' => $total]]) ?>
    </div>
</div>

<?php require_once "../../includes/footer.php"; ?>
<script src="<?= staticFileUrl('/js/reports.js') ?>"></script>
