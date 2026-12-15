<?php

/*
 * Demo data for trying the ticket actions on the dev environment (CLI only):
 *   php fork/tests/fixtures/seed_rmm_demo.php
 * A Tactical provider pointing at the mock (tactical_mock.php on port 9000), two clients, each with a
 * PC and a ticket linked to it. Prints the ids as JSON. Re-running adds another set.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
chdir(__DIR__ . '/../../..');
require_once 'config.php';
require_once 'functions.php';

$q = function (string $sql) use ($mysqli) {
    mysqli_query($mysqli, $sql);
    return mysqli_insert_id($mysqli);
};

$provider = $q("INSERT INTO rmm_providers SET rmm_provider_kind = 'tactical', rmm_provider_name = 'Tactical (mock)', rmm_provider_api_url = 'http://127.0.0.1:9000', rmm_provider_web_url = 'https://rmm.example.com', rmm_provider_api_key = 'test-key', rmm_provider_active = 1");
$out = ['provider_id' => $provider];
foreach ([['Acme Ltd', 'ACME-PC01', 'agentAcme1', 'windows'], ['Beta Bakery', 'BETA-LNX01', 'agentBeta1', 'linux']] as $i => [$name, $host, $agent, $plat]) {
    $client = $q("INSERT INTO clients SET client_name = '$name', client_currency_code = 'ZAR'");
    $rmm_client = $q("INSERT INTO rmm_clients SET rmm_client_provider_id = $provider, rmm_client_remote_id = 'c$client', rmm_client_name = '$name', rmm_client_client_id = $client");
    $asset = $q("INSERT INTO assets SET asset_type = 'Desktop', asset_name = '$host', asset_make = 'Dell', asset_client_id = $client");
    $q("INSERT INTO rmm_devices SET rmm_device_provider_id = $provider, rmm_device_remote_id = '$agent', rmm_device_asset_id = $asset, rmm_device_client_id = $client, rmm_device_rmm_client_id = $rmm_client, rmm_device_hostname = '$host', rmm_device_platform = '$plat', rmm_device_status = 'online', rmm_device_last_seen_at = NOW(), rmm_device_synced_at = NOW(), rmm_device_logged_user = 'jane', rmm_device_patches_pending = 1, rmm_device_checks_total = 4, rmm_device_checks_failing = 1");
    $device = intval(mysqli_insert_id($mysqli));
    $number = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT COALESCE(MAX(ticket_number), 0) + 1 FROM tickets"))[0]);
    $ticket = $q("INSERT INTO tickets SET ticket_prefix = 'TCK-', ticket_number = $number, ticket_subject = 'Printer not working', ticket_details = '<p>Help</p>', ticket_status = 1, ticket_priority = 'Low', ticket_created_by = 1, ticket_client_id = $client, ticket_asset_id = $asset");
    $out['sets'][] = ['client_id' => $client, 'asset_id' => $asset, 'device_id' => $device, 'ticket_id' => $ticket];
}
echo json_encode($out, JSON_PRETTY_PRINT), "\n";
