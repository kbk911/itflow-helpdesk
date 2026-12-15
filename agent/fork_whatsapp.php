<?php

/*
 * Fork - WhatsApp messages waiting for a tech: from numbers we don't know, numbers on contacts at
 * more than one client, or contacts whose client doesn't take WhatsApp (fork/functions/fork_whatsapp_glue.php).
 * Link one to a contact - it becomes their ticket, with the number's other waiting messages - or let it go.
 * Handled by agent/post/fork_whatsapp.php; linking in modals/fork/whatsapp_link.php.
 */

require_once "includes/inc_all.php";
enforceUserPermission('module_support');
$page_title = 'WhatsApp';

if (!forkWaReady()) { ?>
    <div class="alert alert-warning">WhatsApp needs the database update.</div>
    <?php require_once "../includes/footer.php";
    return;
}

$csrf = $_SESSION['csrf_token'];
$rows = [];
$sql = mysqli_query($mysqli, "SELECT fork_wa_messages.*, contact_name, client_name FROM fork_wa_messages
    LEFT JOIN contacts ON contact_id = msg_contact_id LEFT JOIN clients ON client_id = msg_client_id
    WHERE msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed') ORDER BY msg_id DESC LIMIT 500");
while ($row = mysqli_fetch_assoc($sql)) {
    if (!intval($row['msg_client_id']) || hasClientAccess($row['msg_client_id'])) {
        $rows[] = $row;
    }
}

?>
<div class="card" data-fork-whatsapp-waiting>
    <div class="card-header bg-dark py-2">
        <h3 class="card-title mt-2"><i class="fab fa-fw fa-whatsapp me-2"></i>WhatsApp - waiting for someone</h3>
    </div>
    <div class="card-body pb-0">
        <p class="text-body-secondary">Messages that couldn't go on a ticket by themselves. Link one to a contact to open their ticket, with any others from the same number.</p>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th class="ps-3">From</th><th>Message</th><th>Why it waits</th><th>When</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows) { ?>
                <tr><td colspan="5" class="text-center text-body-secondary py-4">Nothing waiting</td></tr>
            <?php }
            foreach ($rows as $row) {
                $id = intval($row['msg_id']); ?>
                <tr data-fork-whatsapp-message="<?= $id ?>">
                    <td class="ps-3 text-nowrap"><?= escapeHtml($row['msg_name'] !== '' ? $row['msg_name'] : '') ?><div class="small text-body-secondary"><?= escapeHtml(forkWaNumberText((string) $row['msg_number'])) ?></div></td>
                    <td><?= forkWaMessageHtml($row) ?></td>
                    <td class="small"><?= $row['msg_status'] === 'not_allowed'
                        ? escapeHtml($row['contact_name'] . ' at ' . $row['client_name']) . " - that client doesn't take WhatsApp"
                        : 'Not one of your contacts, or on contacts at more than one client' ?></td>
                    <td class="small text-nowrap text-body-secondary"><?= escapeHtml(timeAgo($row['msg_created_at'])) ?></td>
                    <td class="text-end pe-3 text-nowrap">
                        <button type="button" class="btn btn-sm btn-primary ajax-modal" data-modal-url="modals/fork/whatsapp_link.php?id=<?= $id ?>"><i class="fas fa-link me-1"></i>Link</button>
                        <a class="btn btn-sm btn-light confirm-link" href="post.php?fork_whatsapp_discard=<?= $id ?>&csrf_token=<?= $csrf ?>"><i class="fas fa-times me-1"></i>Let go</a>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php

require_once "../includes/footer.php";
