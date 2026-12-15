<?php

/*
 * Fork - run a Tactical RMM action on a PC linked to a ticket (fork/functions/fork_rmm_actions.php).
 * Opened from the Actions menu of the ticket's device panel; posts to agent/post/fork_rmm_actions.php.
 */

require_once '../../../includes/modal_header.php';

enforceUserPermission('module_support', 2);

$row = ticketForModal($_GET['ticket_id'] ?? 0, 2, true);
$ticket_id = intval($row['ticket_id']);
$ticket_reference = escapeHtml($row['ticket_prefix'] . $row['ticket_number']);

$device = forkTicketRmmDevice($ticket_id, intval($_GET['device_id'] ?? 0));
$action = (string) ($_GET['action'] ?? '');
$actions = $device ? forkRmmActionsFor((string) $device['rmm_device_platform']) : [];
if (!$device || !isset($actions[$action])) {
    echo json_encode(['error' => 'That PC is not linked to this ticket in Tactical RMM, or it can\'t do that.']);
    exit;
}
$device_name = escapeHtml($device['rmm_device_hostname']);
$scripts = $action === 'script' ? forkRmmScripts($device) : [];

$icons = ['script' => 'fa-scroll', 'reboot' => 'fa-redo-alt', 'patch_scan' => 'fa-search', 'patch_install' => 'fa-download'];
$confirm = [
    'reboot' => "<strong>$device_name</strong> restarts straight away. Anyone signed in to it loses unsaved work.",
    'patch_scan' => "<strong>$device_name</strong> checks Windows Update for missing patches. Tactical shows the result once the scan finishes.",
    'patch_install' => "<strong>$device_name</strong> installs the patches its Tactical patch policy approves. It may restart, depending on that policy.",
];

ob_start();

?>

<div class="modal-header bg-dark">
    <h5 class="modal-title">
        <i class="fas fa-fw <?= $icons[$action] ?> me-2"></i><?= escapeHtml($actions[$action]) ?> on <?= $device_name ?> <small class="ms-1 opacity-75"><?= $ticket_reference ?></small>
    </h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <input type="hidden" name="ticket_id" value="<?= $ticket_id ?>">
    <input type="hidden" name="device_id" value="<?= intval($device['rmm_device_id']) ?>">
    <input type="hidden" name="action" value="<?= escapeHtml($action) ?>">

    <div class="modal-body">
        <?php if ($action === 'script') { ?>
            <?php if (!$scripts) { ?>
                <div class="alert alert-warning small mb-0">
                    No scripts can be run from here yet. In Tactical RMM, put the scripts techs may run from a ticket in the category <strong><?= escapeHtml(forkRmmScriptCategory()) ?></strong>. If there are some, check that ITFlow can reach Tactical.
                </div>
            <?php } else { ?>
                <div class="mb-3">
                    <label class="form-label">Script <strong class="text-danger">*</strong></label>
                    <select class="form-select" name="script_id" required>
                        <?php foreach ($scripts as $script) { ?>
                            <option value="<?= $script['id'] ?>" title="<?= escapeHtml($script['description']) ?>"><?= escapeHtml($script['name']) ?><?= $script['description'] !== '' ? ' - ' . escapeHtml($script['description']) : '' ?></option>
                        <?php } ?>
                    </select>
                    <div class="form-text">Scripts in the Tactical category <?= escapeHtml(forkRmmScriptCategory()) ?>. The output goes on the ticket as an internal note.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label">Arguments</label>
                    <textarea class="form-control font-monospace" name="script_args" rows="2" placeholder="One per line - leave empty for the script's own"></textarea>
                </div>
            <?php } ?>
        <?php } else { ?>
            <p class="mb-0"><?= $confirm[$action] ?></p>
            <p class="text-body-secondary small mt-2 mb-0">What happened goes on the ticket as an internal note.</p>
        <?php } ?>
    </div>

    <div class="modal-footer">
        <?php if ($action !== 'script' || $scripts) { ?>
            <button type="submit" name="fork_rmm_action" class="btn btn-<?= $action === 'reboot' || $action === 'patch_install' ? 'danger' : 'primary' ?> fw-bold">
                <i class="fas <?= $icons[$action] ?> me-2"></i><?= escapeHtml($actions[$action]) ?>
            </button>
        <?php } ?>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">
            <i class="fas fa-times me-2"></i>Cancel
        </button>
    </div>
</form>

<?php require_once '../../../includes/modal_footer.php'; ?>
