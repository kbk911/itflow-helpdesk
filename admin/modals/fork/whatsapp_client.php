<?php

/*
 * Fork - a client's WhatsApp setting (admin/fork_whatsapp.php): on or off, and all its contacts or
 * only those ticked. Saved by fork_save_whatsapp_client (admin/post/fork_whatsapp.php).
 */

require_once '../../includes/modal_header.php';

if (!forkWaReady()) {
    echo json_encode(['error' => 'WhatsApp needs the database update.']);
    exit;
}

$client_id = intval($_GET['client_id'] ?? 0);
$setting = $client_id ? (forkWaClientSetting($client_id) ?? ['enabled' => 1, 'all_contacts' => 1]) : ['enabled' => 1, 'all_contacts' => 1];
$client_name = $client_id ? (string) getFieldById('clients', $client_id, 'client_name') : '';
$clients = $client_id ? null : mysqli_query($mysqli, "SELECT client_id, client_name FROM clients WHERE client_archived_at IS NULL
    AND client_id NOT IN (SELECT client_id FROM fork_wa_client_settings) ORDER BY client_name");
$contacts = [];
if ($client_id) {
    $sql = mysqli_query($mysqli, "SELECT contacts.contact_id, contact_name, contact_mobile, fork_wa_contact_allowed.contact_id AS listed FROM contacts
        LEFT JOIN fork_wa_contact_allowed ON fork_wa_contact_allowed.contact_id = contacts.contact_id
        WHERE contact_client_id = $client_id AND contact_archived_at IS NULL ORDER BY contact_name");
    while ($contact = mysqli_fetch_assoc($sql)) {
        $contacts[] = $contact;
    }
}

ob_start();

?>
<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fab fa-fw fa-whatsapp me-2"></i><?= $client_id ? 'WhatsApp - ' . escapeHtml($client_name) : 'WhatsApp for a Client' ?></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <div class="modal-body">
        <?php if ($client_id) { ?>
            <input type="hidden" name="client_id" value="<?= $client_id ?>">
        <?php } else { ?>
            <div class="mb-3">
                <label class="form-label" for="waClient">Client</label>
                <select class="form-select select2" id="waClient" name="client_id" required>
                    <option value="">Pick a client</option>
                    <?php while ($client = mysqli_fetch_assoc($clients)) { ?>
                        <option value="<?= intval($client['client_id']) ?>"><?= escapeHtml($client['client_name']) ?></option>
                    <?php } ?>
                </select>
            </div>
        <?php } ?>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" id="waClientOn" name="enabled" value="1" <?= intval($setting['enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="waClientOn">Their contacts can open tickets on WhatsApp</label>
        </div>
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="waClientAll" name="all_contacts" value="1" <?= intval($setting['all_contacts']) ? 'checked' : '' ?>
                onchange="var l = document.getElementById('waClientList'); if (l) { l.classList.toggle('d-none', this.checked); }">
            <label class="form-check-label" for="waClientAll">All their contacts</label>
        </div>
        <?php if ($client_id) { ?>
            <div id="waClientList" class="<?= intval($setting['all_contacts']) ? 'd-none' : '' ?>">
                <label class="form-label">Only these</label>
                <?php foreach ($contacts as $contact) { ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="contacts[]" value="<?= intval($contact['contact_id']) ?>" id="waContact<?= intval($contact['contact_id']) ?>" <?= $contact['listed'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="waContact<?= intval($contact['contact_id']) ?>"><?= escapeHtml($contact['contact_name']) ?>
                            <span class="small text-body-secondary"><?= escapeHtml($contact['contact_mobile'] ?: 'no mobile') ?></span></label>
                    </div>
                <?php } ?>
            </div>
        <?php } else { ?>
            <div class="form-text">To let only some of their contacts in, save, then edit the client.</div>
        <?php } ?>
    </div>
    <div class="modal-footer">
        <button type="submit" name="fork_save_whatsapp_client" class="btn btn-primary fw-bold"><i class="fas fa-check me-2"></i>Save</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php
require_once '../../../includes/modal_footer.php';
