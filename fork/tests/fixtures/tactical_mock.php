<?php

/*
 * A stand-in for Tactical RMM's API, for trying the ticket actions on the dev environment:
 *   php -S 0.0.0.0:9000 fork/tests/fixtures/tactical_mock.php
 * Key "test-key". Agent "bad" can't be contacted. Every request is appended to /tmp/tactical_mock.log.
 * Open alerts are whatever list /tmp/tactical_mock_alerts.json holds (none when it isn't there).
 */

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
file_put_contents('/tmp/tactical_mock.log', "$method $path $body\n", FILE_APPEND);

header('Content-Type: application/json');
$answer = function (int $code, $json) {
    http_response_code($code);
    echo json_encode($json);
    exit;
};

if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== 'test-key') {
    $answer(401, ['detail' => 'Invalid API key']);
}

if ($method === 'GET' && $path === '/scripts/') {
    $answer(200, [
        ['id' => 11, 'name' => 'Clear temp files', 'description' => 'Empties temp folders', 'category' => 'Help desk', 'args' => [], 'default_timeout' => 60, 'hidden' => false, 'supported_platforms' => ['windows']],
        ['id' => 12, 'name' => 'Restart print spooler', 'description' => '', 'category' => 'Help desk', 'args' => [], 'default_timeout' => 30, 'hidden' => false, 'supported_platforms' => []],
        ['id' => 13, 'name' => 'Wipe disk', 'description' => 'Not for help desk', 'category' => 'Danger', 'args' => [], 'default_timeout' => 30, 'hidden' => false, 'supported_platforms' => []],
    ]);
}

if (preg_match('#^/(agents|winupdate)/([^/]+)/(runscript|reboot|scan|install)/$#', $path, $m) && $method === 'POST') {
    [, , $agent, $what] = $m;
    if ($agent === 'bad') {
        $answer(400, 'Unable to contact the agent');
    }
    $data = json_decode($body, true);
    switch ($what) {
        case 'runscript':
            $answer(200, "Ran script {$data['script']} on $agent\nRemoved 1,204 files <ok>");
        case 'reboot':
            $answer(200, 'ok');
        case 'scan':
            $answer(200, "A Windows update scan will be performed on $agent");
        case 'install':
            $answer(200, "Approved patches will now be installed on $agent");
    }
}

// Patches, kept in /tmp/tactical_mock_patches.json so approving one lasts
$patches_file = '/tmp/tactical_mock_patches.json';
$patches = json_decode((string) @file_get_contents($patches_file), true) ?: [
    ['id' => 501, 'kb' => 'KB5048667', 'title' => '2026-12 Cumulative Update for Windows 11 24H2 (KB5048667)', 'severity' => 'Critical', 'installed' => false, 'action' => 'nothing', 'result' => 'n/a', 'date_installed' => null],
    ['id' => 502, 'kb' => 'KB5045935', 'title' => 'Cumulative Update for .NET Framework 3.5 and 4.8.1 (KB5045935)', 'severity' => 'Important', 'installed' => false, 'action' => 'inherit', 'result' => 'n/a', 'date_installed' => null],
    ['id' => 503, 'kb' => 'KB890830', 'title' => 'Windows Malicious Software Removal Tool (KB890830) <b>', 'severity' => '', 'installed' => false, 'action' => 'approve', 'result' => 'n/a', 'date_installed' => null],
    ['id' => 504, 'kb' => 'KB5046617', 'title' => '2026-11 Cumulative Update for Windows 11 24H2 (KB5046617)', 'severity' => 'Critical', 'installed' => true, 'action' => 'approve', 'result' => 'success', 'date_installed' => '11 18 2026 03:12'],
];
if ($method === 'GET' && preg_match('#^/winupdate/([^/]+)/$#', $path)) {
    $answer(200, $patches);
}
if ($method === 'PUT' && preg_match('#^/winupdate/(\d+)/$#', $path, $m)) {
    foreach ($patches as &$patch) {
        if ($patch['id'] === intval($m[1])) {
            $patch['action'] = json_decode($body, true)['action'];
            file_put_contents($patches_file, json_encode($patches));
            $answer(200, "Windows update {$patch['kb']} was changed to {$patch['action']}");
        }
    }
}
if ($method === 'GET' && $path === '/clients/') {
    $answer(200, []);
}
// Its agents - whatever list /tmp/tactical_mock_agents.json holds
if ($method === 'GET' && $path === '/agents/') {
    $answer(200, json_decode((string) @file_get_contents('/tmp/tactical_mock_agents.json'), true) ?: []);
}
if ($method === 'GET' && preg_match('#^/agents/([^/]+)/$#', $path, $m)) {
    $answer(200, ['agent_id' => $m[1], 'timezone' => 'Africa/Johannesburg', 'patches_last_installed' => '2026-12-16T01:00:04Z', 'effective_patch_policy' => ['critical' => 'manual', 'important' => 'approve',
        'moderate' => 'manual', 'low' => 'ignore', 'other' => 'manual', 'run_time_hour' => 3, 'run_time_frequency' => 'daily', 'run_time_days' => [2, 5], 'run_time_day' => 1, 'reboot_after_install' => 'required']]);
}

$alerts = json_decode((string) @file_get_contents('/tmp/tactical_mock_alerts.json'), true) ?: [];
if ($method === 'PATCH' && $path === '/alerts/') {
    $answer(200, array_values(array_filter($alerts, function ($alert) {
        return empty($alert['resolved']);
    })));
}
if ($method === 'GET' && preg_match('#^/alerts/(\d+)/$#', $path, $m)) {
    foreach ($alerts as $alert) {
        if ((string) $alert['id'] === $m[1]) {
            $answer(200, $alert);
        }
    }
}

$answer(404, ['detail' => 'Not found']);
