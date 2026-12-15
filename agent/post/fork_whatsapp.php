<?php

/*
 * Fork - waiting WhatsApp messages (agent/fork_whatsapp.php): link one to a contact, or let it go.
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['fork_whatsapp_link'])) {

    validateCSRFToken();
    enforceUserPermission('module_support', 2);

    $contact_id = intval($_POST['contact_id'] ?? 0);
    $client_id = $contact_id ? intval(getFieldById('contacts', $contact_id, 'contact_client_id')) : 0;
    if (!$client_id || !hasClientAccess($client_id)) {
        flashAlert("That contact isn't one you can open tickets for.", 'error');
        redirect('fork_whatsapp.php');
    }
    $ticket_id = forkWaLink(intval($_POST['id'] ?? 0), $contact_id, intval($session_user_id));
    if (!$ticket_id) {
        flashAlert('That message has moved on - someone may have dealt with it already.', 'error');
        redirect('fork_whatsapp.php');
    }
    $ticket = ticketRow($ticket_id);
    flashAlert("Ticket <strong>" . escapeHtml(ticketReference($ticket)) . "</strong> opened from WhatsApp");
    redirect('ticket.php?ticket_id=' . $ticket_id);

}

if (isset($_GET['fork_whatsapp_discard'])) {

    validateCSRFToken();
    enforceUserPermission('module_support', 2);

    $id = intval($_GET['fork_whatsapp_discard']);
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT msg_client_id FROM fork_wa_messages WHERE msg_id = $id AND msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed')"));
    if ($row && (!intval($row['msg_client_id']) || hasClientAccess($row['msg_client_id']))) {
        mysqli_query($mysqli, "UPDATE fork_wa_messages SET msg_status = 'discarded' WHERE msg_id = $id");
        logAudit("WhatsApp", "Delete", "$session_name let a waiting WhatsApp message go");
        flashAlert("Message let go");
    }
    redirect('fork_whatsapp.php');

}
