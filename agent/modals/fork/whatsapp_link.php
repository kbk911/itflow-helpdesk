<?php

/*
 * Fork - link a waiting WhatsApp message to a contact (agent/fork_whatsapp.php). Saved by
 * fork_whatsapp_link (agent/post/fork_whatsapp.php).
 */

require_once '../../../includes/modal_header.php';

enforceUserPermission('module_support', 2);
$id = intval($_GET['id'] ?? 0);
$row = forkWaReady() ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_wa_messages WHERE msg_id = $id AND msg_direction = 'in' AND msg_status IN ('unmatched', 'not_allowed')")) : null;
if (!$row) {
    echo json_encode(['error' => 'That message has moved on - someone may have dealt with it already.']);
    exit;
}
$contacts = mysqli_query($mysqli, "SELECT contact_id, contact_name, contact_client_id, client_name FROM contacts JOIN clients ON client_id = contact_client_id
    WHERE contact_archived_at IS NULL AND client_archived_at IS NULL ORDER BY client_name, contact_name LIMIT 5000");

ob_start();

?>
<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fab fa-fw fa-whatsapp me-2"></i>Link to a contact</h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="modal-body">
        <p class="mb-2"><strong><?= escapeHtml(forkWaNumberText((string) $row['msg_number'])) ?></strong><?= $row['msg_name'] !== '' ? ' (' . escapeHtml($row['msg_name']) . ' on WhatsApp)' : '' ?> wrote:</p>
        <blockquote class="border-start ps-2 text-body-secondary"><?= forkWaMessageHtml($row) ?></blockquote>
        <label class="form-label" for="waLinkContact">Who it is</label>
        <select class="form-select select2" id="waLinkContact" name="contact_id" required>
            <option value="">Pick a contact</option>
            <?php while ($contact = mysqli_fetch_assoc($contacts)) {
                if (!hasClientAccess($contact['contact_client_id'])) { continue; } ?>
                <option value="<?= intval($contact['contact_id']) ?>" <?= intval($contact['contact_id']) === intval($row['msg_contact_id']) ? 'selected' : '' ?>><?= escapeHtml($contact['client_name'] . ' - ' . $contact['contact_name']) ?></option>
            <?php } ?>
        </select>
        <div class="form-text">A ticket opens for them with this message and the number's others waiting. A contact with no mobile gets this number as theirs, so their next message finds them.</div>
    </div>
    <div class="modal-footer">
        <button type="submit" name="fork_whatsapp_link" class="btn btn-primary fw-bold"><i class="fas fa-check me-2"></i>Open their ticket</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php
require_once '../../../includes/modal_footer.php';
