<?php

/*
 * Fork - saves the WhatsApp settings and a client's WhatsApp setting (admin/fork_whatsapp.php).
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['fork_save_whatsapp'])) {

    validateCSRFToken();

    if (!forkWaReady()) {
        flashAlert("WhatsApp needs the database update", 'error');
        redirect('fork_whatsapp.php');
    }

    forkWaSaveSettings($_POST);
    logAudit("Settings", "Edit", "$session_name changed the WhatsApp settings");
    flashAlert(forkWaSends() ? "WhatsApp saved and turned on" : "WhatsApp saved" . (intval(forkWaSettings()['wa_enabled']) ? " - it needs a phone number ID and a token to send" : ' - turned off'), forkWaSends() || !intval(forkWaSettings()['wa_enabled']) ? 'success' : 'warning');
    redirect('fork_whatsapp.php');

}

if (isset($_POST['fork_save_whatsapp_client'])) {

    validateCSRFToken();

    $client_id = intval($_POST['client_id'] ?? 0);
    $client_name = $client_id ? (string) getFieldById('clients', $client_id, 'client_name') : '';
    if (!forkWaReady() || $client_name === '') {
        flashAlert("Pick a client", 'error');
        redirect('fork_whatsapp.php');
    }

    forkWaClientSave($client_id, !empty($_POST['enabled']), !empty($_POST['all_contacts']), (array) ($_POST['contacts'] ?? []));
    logAudit("Settings", "Edit", "$session_name changed WhatsApp for " . escapeSql($client_name), $client_id);
    flashAlert("WhatsApp for <strong>" . escapeHtml($client_name) . "</strong> saved");
    redirect('fork_whatsapp.php');

}
