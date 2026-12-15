<?php

/*
 * Fork - New Alert Rule, and Edit (admin/fork_alert_rules.php). Saved by fork_add_alert_rule and
 * fork_edit_alert_rule (admin/post/fork_alert_rules.php).
 */

require_once '../../includes/modal_header.php';

if (!forkAlertRulesReady()) {
    echo json_encode(['error' => 'Alert rules need the database update.']);
    exit;
}

$id = intval($_GET['id'] ?? 0);
$row = $id ? mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM fork_alert_rules WHERE rule_id = $id")) : null;
if ($id && !$row) {
    echo json_encode(['error' => "That rule isn't there any more."]);
    exit;
}
$row = $row ?: ['rule_client_id' => 0, 'rule_alert_type' => '', 'rule_ignore' => 0, 'rule_priority' => '', 'rule_assigned_to' => 0, 'rule_notify' => '', 'rule_note' => ''];
$notify = forkAlertRuleNotifyIds((string) $row['rule_notify']);

$clients = mysqli_query($mysqli, "SELECT client_id, client_name FROM clients WHERE client_archived_at IS NULL OR client_id = " . intval($row['rule_client_id']) . " ORDER BY client_name");
$agents = [];
$sql = mysqli_query($mysqli, "SELECT user_id, user_name FROM users WHERE user_type = 1 AND user_status = 1 AND user_archived_at IS NULL ORDER BY user_name");
while ($agent = mysqli_fetch_assoc($sql)) {
    $agents[] = $agent;
}

ob_start();

?>
<div class="modal-header bg-dark">
    <h5 class="modal-title"><i class="fas fa-fw fa-bell me-2"></i><?= $id ? 'Alert Rule' : 'New Alert Rule' ?></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form action="post.php" method="post" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
    <?php if ($id) { ?><input type="hidden" name="rule_id" value="<?= $id ?>"><?php } ?>
    <div class="modal-body">

        <div class="mb-3">
            <label class="form-label" for="forkRuleClient">Client</label>
            <select class="form-select select2" id="forkRuleClient" name="client_id">
                <option value="0">Every client</option>
                <?php while ($client = mysqli_fetch_assoc($clients)) { ?>
                    <option value="<?= intval($client['client_id']) ?>" <?= intval($client['client_id']) === intval($row['rule_client_id']) ? 'selected' : '' ?>><?= escapeHtml($client['client_name']) ?></option>
                <?php } ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label" for="forkRuleType">Alert</label>
            <select class="form-select" id="forkRuleType" name="alert_type">
                <?php foreach (forkAlertRuleTypes() as $type => $label) { ?>
                    <option value="<?= escapeHtml($type) ?>" <?= $type === (string) $row['rule_alert_type'] ? 'selected' : '' ?>><?= escapeHtml($label) ?></option>
                <?php } ?>
            </select>
            <div class="form-text">Patches waiting show up in Tactical as a failing check, if you have a Windows Update check set to alert.</div>
        </div>

        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="forkRuleIgnore" name="ignore" value="1" <?= intval($row['rule_ignore']) ? 'checked' : '' ?>
                onchange="document.getElementById('forkRuleTicket').classList.toggle('d-none', this.checked)">
            <label class="form-check-label" for="forkRuleIgnore">No ticket - ignore these alerts</label>
        </div>

        <div id="forkRuleTicket" class="<?= intval($row['rule_ignore']) ? 'd-none' : '' ?>">
            <div class="mb-3">
                <label class="form-label" for="forkRulePriority">Priority</label>
                <select class="form-select" id="forkRulePriority" name="priority">
                    <option value="">By how serious the alert is</option>
                    <?php foreach (FORK_ALERT_PRIORITIES as $priority) { ?>
                        <option <?= $priority === (string) $row['rule_priority'] ? 'selected' : '' ?>><?= $priority ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="forkRuleAssign">Assign to</label>
                <select class="form-select" id="forkRuleAssign" name="assigned_to">
                    <option value="0">Nobody</option>
                    <?php foreach ($agents as $agent) { ?>
                        <option value="<?= intval($agent['user_id']) ?>" <?= intval($agent['user_id']) === intval($row['rule_assigned_to']) ? 'selected' : '' ?>><?= escapeHtml($agent['user_name']) ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="forkRuleNotify">Also tell</label>
                <select class="form-select select2" id="forkRuleNotify" name="notify[]" multiple data-placeholder="Nobody else">
                    <?php foreach ($agents as $agent) { ?>
                        <option value="<?= intval($agent['user_id']) ?>" <?= in_array(intval($agent['user_id']), $notify, true) ? 'selected' : '' ?>><?= escapeHtml($agent['user_name']) ?></option>
                    <?php } ?>
                </select>
                <div class="form-text">They get a notification in ITFlow and an email when the ticket opens.</div>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label" for="forkRuleNote">Note</label>
            <input type="text" class="form-control" id="forkRuleNote" name="note" maxlength="255" value="<?= escapeHtml($row['rule_note']) ?>" placeholder="Why this rule is here">
        </div>

    </div>
    <div class="modal-footer">
        <button type="submit" name="<?= $id ? 'fork_edit_alert_rule' : 'fork_add_alert_rule' ?>" class="btn btn-primary fw-bold"><i class="fas fa-check me-2"></i>Save</button>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Cancel</button>
    </div>
</form>

<?php
require_once '../../../includes/modal_footer.php';
