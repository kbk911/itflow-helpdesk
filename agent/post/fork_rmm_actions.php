<?php

/*
 * Fork - run a Tactical RMM action on a PC linked to a ticket, from agent/modals/fork/rmm_action.php,
 * and leave what happened on the ticket as an internal note (fork/functions/fork_rmm_actions.php).
 * Loaded by agent/post.php with every other handler.
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['fork_rmm_action'])) {

    validateCSRFToken();

    $row = ticketForRequest($_POST['ticket_id'] ?? 0, 2);
    $ticket_id = intval($row['ticket_id']);
    $ticket_client_id = intval($row['ticket_client_id']);

    if (!empty($row['ticket_closed_at'])) {
        flashAlert('That ticket is closed - reopen it to act on its PCs.', 'error');
        redirect();
    }

    // The device must be on one of this ticket's assets, the ticket's client's, still in Tactical
    $device = forkTicketRmmDevice($ticket_id, intval($_POST['device_id'] ?? 0));
    $action = (string) ($_POST['action'] ?? '');
    $actions = $device ? forkRmmActionsFor((string) $device['rmm_device_platform']) : [];
    if (!$device || !isset($actions[$action])) {
        flashAlert('That PC is not linked to this ticket in Tactical RMM, or it can\'t do that.', 'error');
        redirect();
    }

    $label = $actions[$action];
    $opts = [];
    if ($action === 'script') {
        // Only a script Tactical lists in the help desk category, asked again now - never one the form names alone
        $script = forkRmmFindScript(forkRmmScripts($device), intval($_POST['script_id'] ?? 0));
        if (!$script) {
            flashAlert('That script can\'t be run from a ticket.', 'error');
            redirect();
        }
        $args = trim((string) ($_POST['script_args'] ?? ''));
        $opts = [
            'script_id' => $script['id'],
            'args' => $args === '' ? $script['args'] : array_values(array_filter(array_map('trim', preg_split('/\R/', $args)), 'strlen')),
            'timeout' => $script['timeout'],
        ];
        $label .= ': ' . $script['name'];
    }

    $device_name = (string) $device['rmm_device_hostname'];
    $result = forkRmmRun($device, $action, $opts);

    forkRmmTicketNote($ticket_id, intval($session_user_id), forkRmmNoteText(stripslashes((string) $session_name), $label, $device_name, $result['ok'], $result['output'], $result['error']));

    logAudit("Ticket", "RMM Action", "$session_name ran " . escapeSql($label) . " on " . escapeSql($device_name) . ($result['ok'] ? '' : ' - it failed: ' . escapeSql($result['error'])), $ticket_client_id, $ticket_id);

    if ($result['ok']) {
        flashAlert(escapeHtml($label) . " on <strong>" . escapeHtml($device_name) . "</strong> - done. What it said is on the ticket.");
    } else {
        flashAlert(escapeHtml($label) . " on <strong>" . escapeHtml($device_name) . "</strong> failed: " . escapeHtml($result['error']), 'error');
    }

    redirect();

}
