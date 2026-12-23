<?php

/*
 * Assets in the main menu (agent/fork_assets.php), the times on them, and remote sessions.
 *
 * Three kinds of time, each with a report (agent/reports/fork_asset_*.php):
 *   sign-ins         who was signed in to a PC and when. Tactical only says who is signed in now, so each
 *                    RMM sync (every 15 minutes) notes it: a user still there carries on, so a time is
 *                    right to within a sync. Kept FORK_SIGNIN_KEEP_DAYS.
 *   ticket time      ITFlow's own time worked, on the tickets an asset is linked to.
 *   remote sessions  who opened Take Control or Remote Background from ITFlow, and when. Tactical doesn't
 *                    say when one ended, so there is no length.
 *
 * The first half is pure and unit-tested (fork/tests/ForkAssetsTest.php).
 */

const FORK_SIGNIN_GAP_MINUTES = 45; // two syncs missed - longer than that and we don't know they stayed
const FORK_SIGNIN_KEEP_DAYS = 400;

/** Who is signed in on a device now, from the sync - '' when nobody is, it isn't online, or its RMM doesn't say. */
function forkSigninUser(array $device): string
{
    if (empty($device['signed_in']) || strtolower((string) ($device['status'] ?? '')) !== 'online') {
        return '';
    }
    return mb_substr(trim((string) ($device['logged_user'] ?? '')), 0, 255);
}

/** Is $user, seen at $now, the last sign-in carrying on? Not after another user, a gap, or a restart since. */
function forkSigninContinues(?array $last, string $user, string $now, ?string $boot_at): bool
{
    if (!$last || mb_strtolower((string) $last['signin_user']) !== mb_strtolower($user)) {
        return false;
    }
    $seen = strtotime((string) $last['signin_seen_at']);
    if (strtotime($now) - $seen > FORK_SIGNIN_GAP_MINUTES * 60) {
        return false;
    }
    return !$boot_at || strtotime($boot_at) <= $seen;
}

/** The seconds of a sign-in that fall in $start to $end (Y-m-d, both whole days). */
function forkSigninSeconds(array $row, string $start, string $end): int
{
    $from = max(strtotime((string) $row['signin_started_at']), strtotime("$start 00:00:00"));
    $to = min(strtotime((string) $row['signin_seen_at']), strtotime("$end 00:00:00 +1 day"));
    return max(0, $to - $from);
}

/** The remote sessions there are - rmmDeviceUrls() key => what we call it. */
function forkRemoteKinds(): array
{
    return ['control' => 'Remote session', 'background' => 'Remote background'];
}

/** A device's RMM addresses with the remote ones going through agent/post/fork_assets.php, which logs them. */
function forkRemoteUrls(?array $device, array $urls, int $ticket_id = 0): array
{
    foreach (array_intersect_key($urls, forkRemoteKinds()) as $kind => $url) {
        $urls[$kind] = "/agent/post.php?fork_remote=$kind&device_id=" . intval($device['rmm_device_id'] ?? 0)
            . ($ticket_id ? "&ticket_id=$ticket_id" : '') . '&csrf_token=' . rawurlencode((string) ($_SESSION['csrf_token'] ?? ''));
    }
    return $urls;
}

/** The grouping asked for - '' (none), company or tactical. */
function forkAssetGrouping($value): string
{
    return in_array($value, ['company', 'tactical'], true) ? $value : '';
}

/** The group an asset's row is in - [key, name]. A Tactical group is its client and site there. */
function forkAssetGroupOf(array $row, string $grouping): array
{
    if ($grouping === 'company') {
        $client_id = intval($row['client_id'] ?? 0);
        return [(string) $client_id, $client_id ? (string) $row['client_name'] : 'No client'];
    }
    if (empty($row['rmm_device_id'])) {
        return ['', 'Not in Tactical RMM'];
    }
    $site = (string) ($row['rmm_device_site'] ?? '');
    return [intval($row['rmm_client_id'] ?? 0) . '|' . $site, trim(($row['rmm_client_name'] ?? '') . ' / ' . $site, ' /')];
}

/*
 * ------------------------------------------------------------------ ITFlow glue (needs the database)
 */

/** Are our tables there (F0005)? */
function forkAssetsReady(): bool
{
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $ready = mysqli_num_rows(mysqli_query($mysqli, "SHOW TABLES LIKE 'fork_remote_sessions'")) > 0;
    }
    return $ready;
}

/**
 * Note who is signed in on a device, as the sync saves it (hook in rmmDeviceSave()). Never stops the
 * sync. define('FORK_SIGNINS_OFF', true) in config.php turns it off.
 */
function forkSigninRecord(int $provider_id, string $remote_id, int $asset_id, int $client_id, array $device): void
{
    global $mysqli;
    if (defined('FORK_SIGNINS_OFF') && constant('FORK_SIGNINS_OFF')) {
        return;
    }
    $user = forkSigninUser($device);
    if ($user === '' || !$asset_id) {
        return;
    }
    try {
        if (!forkAssetsReady()) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $remote = mysqli_real_escape_string($mysqli, $remote_id);
        $of_device = "signin_provider_id = $provider_id AND signin_remote_id = '$remote'";
        $last = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_asset_signins WHERE $of_device ORDER BY signin_id DESC LIMIT 1")) ?: null;
        // One at another client or asset is another sign-in, so each client only sees its own
        $same_place = $last && intval($last['signin_asset_id']) === $asset_id && intval($last['signin_client_id']) === $client_id;
        if ($same_place && forkSigninContinues($last, $user, $now, $device['boot_at'] ?? null)) {
            mysqli_query($mysqli, "UPDATE fork_asset_signins SET signin_seen_at = '$now' WHERE signin_id = " . intval($last['signin_id']));
            return;
        }
        $user_sql = mysqli_real_escape_string($mysqli, $user);
        $host_sql = mysqli_real_escape_string($mysqli, mb_substr((string) ($device['hostname'] ?? ''), 0, 255));
        mysqli_query($mysqli, "INSERT INTO fork_asset_signins SET signin_provider_id = $provider_id, signin_remote_id = '$remote', signin_asset_id = $asset_id,
            signin_client_id = $client_id, signin_hostname = '$host_sql', signin_user = '$user_sql', signin_started_at = '$now', signin_seen_at = '$now'");
        mysqli_query($mysqli, "DELETE FROM fork_asset_signins WHERE signin_seen_at < '$now' - INTERVAL " . FORK_SIGNIN_KEEP_DAYS . " DAY");
    } catch (Throwable $e) {
        logApp('RMM', 'warning', 'Noting who is signed in failed: ' . $e->getMessage());
    }
}

/** SQL: which assets each ticket is about - its own and its other linked ones - as (asset_id, ticket_id), each pair once. */
function forkAssetTicketsSql(): string
{
    return "(SELECT ticket_asset_id AS asset_id, ticket_id FROM tickets WHERE ticket_asset_id > 0 UNION SELECT asset_id, ticket_id FROM ticket_assets)";
}

/** Time over the last 30 days for some assets - asset_id => ['ticket' => seconds, 'signin' => seconds]. */
function forkAssetTimes(array $asset_ids): array
{
    global $mysqli;
    $ids = implode(', ', array_filter(array_map('intval', $asset_ids)));
    if ($ids === '') {
        return [];
    }
    $start = date('Y-m-d', strtotime('-29 days'));
    $end = date('Y-m-d');
    $times = array_fill_keys(array_map('intval', $asset_ids), ['ticket' => 0, 'signin' => 0]);
    $sql = mysqli_query($mysqli, "SELECT linked.asset_id, SUM(TIME_TO_SEC(ticket_reply_time_worked)) AS seconds
        FROM (SELECT ticket_asset_id AS asset_id, ticket_id FROM tickets WHERE ticket_asset_id IN ($ids)
            UNION SELECT asset_id, ticket_id FROM ticket_assets WHERE asset_id IN ($ids)) AS linked
        JOIN tickets ON tickets.ticket_id = linked.ticket_id AND ticket_archived_at IS NULL
        JOIN ticket_replies ON ticket_reply_ticket_id = linked.ticket_id AND ticket_reply_archived_at IS NULL
        WHERE ticket_reply_created_at >= '$start' GROUP BY linked.asset_id");
    while ($row = mysqli_fetch_assoc($sql)) {
        $times[intval($row['asset_id'])]['ticket'] = intval($row['seconds']);
    }
    if (forkAssetsReady()) {
        // Only an asset's sign-ins at the client it is at now - one that moved keeps the old client's to that client
        $sql = mysqli_query($mysqli, "SELECT fork_asset_signins.* FROM fork_asset_signins JOIN assets ON asset_id = signin_asset_id AND asset_client_id = signin_client_id
            WHERE signin_asset_id IN ($ids) AND signin_seen_at >= '$start'");
        while ($row = mysqli_fetch_assoc($sql)) {
            $times[intval($row['signin_asset_id'])]['signin'] += forkSigninSeconds($row, $start, $end);
        }
    }
    return $times;
}

/** The device of an asset's (rmmDevicesForAssets()) that a remote session opens on - its first still there and set up - or null. */
function forkAssetRemoteDevice(array $devices): ?array
{
    foreach ($devices as $device) {
        if ($device['rmm_device_removed_at'] === null && rmmProviderUsable($device) && array_intersect_key(rmmDeviceUrls($device), forkRemoteKinds())) {
            return $device;
        }
    }
    return null;
}

/** An asset menu's Tactical entries - remote sessions and patches - with a line under them, or '' when it has none. */
function forkAssetMenuHtml(array $devices): string
{
    $device = forkAssetRemoteDevice($devices);
    if (!$device) {
        return '';
    }
    $html = '';
    $icons = ['control' => 'fa-desktop', 'background' => 'fa-terminal', 'open' => 'fa-external-link-alt'];
    $labels = forkRemoteKinds() + ['open' => 'Open in ' . rmmProviderName($device)];
    $urls = forkRemoteUrls($device, rmmDeviceUrls($device));
    foreach ($labels as $key => $label) {
        if (isset($urls[$key])) {
            $html .= '<a class="dropdown-item" href="' . escapeHtml($urls[$key]) . '" target="_blank" rel="noopener noreferrer" data-fork-remote="' . $key . '">'
                . '<i class="fas fa-fw ' . $icons[$key] . ' text-secondary me-2"></i>' . escapeHtml($label) . '</a>';
        }
    }
    $patches = forkPatchDevice($devices);
    if ($patches) {
        $html .= '<a class="dropdown-item" href="/agent/fork_patches.php?asset_id=' . intval($patches['rmm_device_asset_id']) . '"><i class="fas fa-fw fa-shield-alt text-secondary me-2"></i>Patches and schedule</a>';
    }
    return $html . '<div class="dropdown-divider"></div>';
}

/** Assets in the main menu, with how many the agent can see (hook in agent/includes/side_nav.php) - '' when documentation is off. */
function forkAssetsNavHtml(): string
{
    global $mysqli, $config_module_enable_itdoc;
    if (empty($config_module_enable_itdoc) || lookupUserPermission('module_support') < 1) {
        return '';
    }
    $count = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COUNT(*) FROM assets LEFT JOIN clients ON client_id = asset_client_id
        WHERE asset_archived_at IS NULL AND client_archived_at IS NULL" . clientScopeSql('asset_client_id')))[0]);
    return '<li class="nav-item"><a href="/agent/fork_assets.php" class="nav-link ' . (basename($_SERVER['PHP_SELF']) === 'fork_assets.php' ? 'active' : '') . '">'
        . '<i class="nav-icon fas fa-desktop"></i><p>Assets' . ($count ? ' <span class="right badge rounded-pill text-light" title="Assets">' . number_format($count) . '</span>' : '') . '</p></a></li>';
}

/** Our reports, for reportCatalog() (hook in functions/reports.php). */
function forkAssetReports(): array
{
    return [
        'fork_asset_signins' => [
            'tab' => 'PC Sign-ins', 'tabs' => ['fork_asset_signins', 'fork_asset_time', 'fork_asset_remote'], 'title' => 'Asset Time', 'icon' => 'fa-user-clock', 'module' => 'module_support', 'feature' => ['itdoc'],
            'description' => 'Who was signed in to each PC and for how long, the time worked on each asset\'s tickets, and the remote sessions opened.',
        ],
        'fork_asset_time' => [
            'in' => 'fork_asset_signins', 'tab' => 'Ticket Time', 'title' => 'Ticket Time by Asset', 'icon' => 'fa-stopwatch', 'module' => 'module_support', 'feature' => ['itdoc', 'ticketing'],
            'description' => 'Time worked on the tickets each asset is linked to. A ticket with more than one asset counts in full on each, and once in the total.',
        ],
        'fork_asset_remote' => [
            'in' => 'fork_asset_signins', 'tab' => 'Remote Sessions', 'title' => 'Remote Sessions', 'icon' => 'fa-desktop', 'module' => 'module_support', 'feature' => ['itdoc'],
            'description' => 'Who opened a remote session or remote background on which PC from here, and when. Tactical doesn\'t say when one ended, and sessions opened in Tactical itself aren\'t here.',
        ],
    ];
}

/** The asset a report is narrowed to (?asset_id=) - its row, or null for all of them or one this user can't see. */
function forkReportAsset(): ?array
{
    global $mysqli;
    $asset_id = intval($_GET['asset_id'] ?? 0);
    $row = $asset_id ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT asset_id, asset_name, asset_client_id FROM assets WHERE asset_id = $asset_id" . clientScopeSql('asset_client_id'))) : null;
    return $row ?: null;
}

/** That asset as a filter in the report's form, with a way out of it. */
function forkReportAssetControl(?array $asset): string
{
    if (!$asset) {
        return '';
    }
    return '<div class="col-auto"><input type="hidden" name="asset_id" value="' . intval($asset['asset_id']) . '"><a class="btn btn-outline-secondary" href="'
        . escapeHtml(reportUrl(['asset_id' => null, 'export' => null])) . '" title="Show every asset"><i class="fas fa-fw fa-desktop me-1"></i>' . escapeHtml($asset['asset_name']) . '<i class="fas fa-times ms-2"></i></a></div>';
}

/** An asset's name in a report, opening it - plain once the asset is gone, or is at another client than the row's. */
function forkReportAssetLink(array $row, int $client_id): string
{
    $name = (string) $row['asset'];
    if (empty($row['asset_id']) || intval($row['asset_client_id'] ?? 0) !== $client_id) {
        return escapeHtml($name);
    }
    return '<a class="text-body fw-semibold" href="/agent/asset.php?client_id=' . $client_id . '&amp;asset_id=' . intval($row['asset_id']) . '">' . escapeHtml($name) . '</a>';
}
