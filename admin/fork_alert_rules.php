<?php

/*
 * Fork - Admin > Integrations > Alert Rules: what a Tactical RMM alert does, per client and alert
 * type (fork/functions/fork_alert_rules.php). New and edit in modals/fork/alert_rule.php; saved
 * and deleted by admin/post/fork_alert_rules.php.
 */

require_once "includes/inc_all_admin.php";

if (!forkAlertRulesReady()) { ?>
    <div class="alert alert-warning">Alert rules need the database update - <a href="update.php" class="alert-link">Maintenance &gt; Update</a>.</div>
    <?php require_once "../includes/footer.php";
    return;
}

$csrf = $_SESSION['csrf_token'];
$types = forkAlertRuleTypes();
$user_names = [];
$sql = mysqli_query($mysqli, "SELECT user_id, user_name FROM users WHERE user_type = 1");
while ($user = mysqli_fetch_assoc($sql)) {
    $user_names[intval($user['user_id'])] = (string) $user['user_name'];
}
$rules = [];
$sql = mysqli_query($mysqli, "SELECT fork_alert_rules.*, client_name FROM fork_alert_rules LEFT JOIN clients ON client_id = rule_client_id
    ORDER BY rule_client_id = 0 DESC, client_name, rule_alert_type");
while ($rule = mysqli_fetch_assoc($sql)) {
    $rules[] = $rule;
}
$alerts_on = array_filter(rmmFamilyProviders('rmm'), 'rmmAlertsOn');

?>
<?= adminNavGroupTabsHtml('integrations') ?>
<div class="card" data-fork-alert-rules>
    <div class="card-header bg-dark py-2">
        <h3 class="card-title mt-2"><i class="fas fa-fw fa-bell me-2"></i>Alert Rules</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-primary ajax-modal" data-modal-url="modals/fork/alert_rule.php"><i class="fas fa-plus me-2"></i>New Rule</button>
        </div>
    </div>
    <div class="card-body">
        <p class="text-body-secondary mb-2">What a Tactical RMM alert does for a client: open a ticket - at a priority you pick, assigned to a tech, telling other techs - or no ticket at all.
            The most specific rule wins: this client and this alert type, then this client and any alert, then every client and this type, then every client and any alert.
            With no rule, an alert opens a ticket as set on <a href="rmm_providers.php">RMM Providers</a>, with its priority from how serious it is.</p>
        <?php if (!$alerts_on) { ?>
            <div class="alert alert-warning small py-2 mb-0"><i class="fas fa-fw fa-exclamation-triangle me-1"></i>No RMM provider has alerts turned on yet, so these rules don't do anything - turn them on under <a href="rmm_providers.php" class="alert-link">RMM Providers</a>.</div>
        <?php } ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="text-nowrap">
            <tr><th class="ps-3">Client</th><th>Alert</th><th>Does</th><th>Used</th><th class="d-none d-lg-table-cell">Last</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$rules) { ?>
                <tr><td colspan="6" class="text-center text-body-secondary py-4">No rules yet - every alert opens a ticket the usual way.</td></tr>
            <?php }
            foreach ($rules as $rule) {
                $id = intval($rule['rule_id']);
                $client = intval($rule['rule_client_id']) === 0 ? '<span class="fw-bold">Every client</span>'
                    : ($rule['client_name'] !== null ? '<a href="/agent/client_overview.php?client_id=' . intval($rule['rule_client_id']) . '">' . escapeHtml($rule['client_name']) . '</a>' : '<span class="text-body-secondary">(client gone)</span>'); ?>
                <tr data-fork-alert-rule="<?= $id ?>">
                    <td class="ps-3"><?= $client ?><?php if ($rule['rule_note'] !== '') { ?><div class="small text-body-secondary"><?= escapeHtml($rule['rule_note']) ?></div><?php } ?></td>
                    <td><?= escapeHtml($types[$rule['rule_alert_type']] ?? $rule['rule_alert_type']) ?></td>
                    <td><?php if (intval($rule['rule_ignore'])) { ?><span class="badge text-bg-secondary">No ticket</span><?php } else { ?><?= escapeHtml(forkAlertRuleSummary($rule, $user_names)) ?><?php } ?></td>
                    <td><?= number_format(intval($rule['rule_matches'])) ?></td>
                    <td class="d-none d-lg-table-cell small text-nowrap text-body-secondary"><?= $rule['rule_matched_at'] ? escapeHtml(timeAgo($rule['rule_matched_at'])) : 'Never' ?></td>
                    <td class="text-end pe-3">
                        <div class="dropdown dropleft">
                            <button class="btn btn-secondary btn-sm" type="button" data-bs-toggle="dropdown"><i class="fas fa-ellipsis-h"></i></button>
                            <div class="dropdown-menu">
                                <a class="dropdown-item ajax-modal" href="#" data-modal-url="modals/fork/alert_rule.php?id=<?= $id ?>"><i class="fas fa-fw fa-edit text-secondary me-2"></i>Edit</a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item text-danger confirm-link" href="post.php?fork_delete_alert_rule=<?= $id ?>&csrf_token=<?= $csrf ?>"><i class="fas fa-fw fa-trash me-2"></i>Delete</a>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php

require_once "../includes/footer.php";
