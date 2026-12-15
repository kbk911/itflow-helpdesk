<?php

/*
 * A stand-in for Meta's WhatsApp Cloud API, for trying the WhatsApp channel on the dev environment:
 *   php -S 0.0.0.0:9001 fork/tests/fixtures/meta_mock.php
 * Token "test-token". Sending to 27000000000 fails as Meta does outside the 24 hours.
 * Media ids answer with an address here, which answers with a small picture.
 * Every request is appended to /tmp/meta_mock.log.
 */

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
file_put_contents('/tmp/meta_mock.log', "$method $path $body\n", FILE_APPEND);

$answer = function (int $code, $json) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($json);
    exit;
};

if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer test-token') {
    $answer(401, ['error' => ['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'code' => 190]]);
}

if ($method === 'POST' && preg_match('#^/v23\.0/(\d+)/messages$#', $path)) {
    $data = json_decode($body, true);
    if (($data['to'] ?? '') === '27000000000') {
        $answer(400, ['error' => ['message' => 'Message failed to send', 'code' => 131047, 'error_data' => ['details' => 'More than 24 hours have passed since the recipient last replied']]]);
    }
    $answer(200, ['messaging_product' => 'whatsapp', 'contacts' => [['input' => $data['to'], 'wa_id' => $data['to']]], 'messages' => [['id' => 'wamid.out.' . bin2hex(random_bytes(6))]]]);
}

if ($method === 'GET' && preg_match('#^/v23\.0/([A-Za-z0-9_.-]+)$#', $path, $m)) {
    $answer(200, ['url' => 'http://127.0.0.1:9001/v23.0/file/' . $m[1], 'mime_type' => 'image/png', 'id' => $m[1]]);
}

if ($method === 'GET' && preg_match('#^/v23\.0/file/#', $path)) {
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    exit;
}

$answer(404, ['error' => ['message' => 'Unknown path', 'code' => 100]]);
