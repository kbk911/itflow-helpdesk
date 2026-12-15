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
