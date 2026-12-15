<?php

/*
 * Fork - saves and deletes alert rules (admin/fork_alert_rules.php, fork/functions/fork_alert_rules.php).
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_POST['fork_add_alert_rule']) || isset($_POST['fork_edit_alert_rule'])) {

    validateCSRFToken();

    if (!forkAlertRulesReady()) {
        flashAlert("Alert rules need the database update", 'error');
        redirect('fork_alert_rules.php');
    }

    $editing = isset($_POST['fork_edit_alert_rule']);
    $rule_id = $editing ? intval($_POST['rule_id'] ?? 0) : 0;
    if ($editing && !$rule_id) {
        redirect('fork_alert_rules.php');
    }
    if ($rule_id && !mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM fork_alert_rules WHERE rule_id = $rule_id"))) {
        flashAlert("That rule isn't there any more", 'error');
        redirect('fork_alert_rules.php');
    }
    [$errors, $clean] = forkAlertRuleValidate($_POST, forkAlertRules(true), $rule_id);
    if ($clean['client_id'] && !mysqli_num_rows(mysqli_query($mysqli, "SELECT 1 FROM clients WHERE client_id = {$clean['client_id']}"))) {
        $errors[] = "That client isn't there any more.";
    }
    if ($errors) {
        flashAlert(escapeHtml(implode(' ', $errors)), 'error');
        redirect('fork_alert_rules.php');
    }

    $set = "rule_client_id = {$clean['client_id']}, rule_alert_type = '" . escapeSql($clean['alert_type']) . "', rule_ignore = {$clean['ignore']},
        rule_priority = '" . escapeSql($clean['priority']) . "', rule_assigned_to = {$clean['assigned_to']}, rule_notify = '" . escapeSql($clean['notify']) . "',
        rule_note = '" . escapeSql($clean['note']) . "'";
    if ($rule_id) {
        mysqli_query($mysqli, "UPDATE fork_alert_rules SET $set WHERE rule_id = $rule_id");
    } else {
        mysqli_query($mysqli, "INSERT INTO fork_alert_rules SET $set, rule_created_by = " . intval($session_user_id));
        $rule_id = intval(mysqli_insert_id($mysqli));
    }

    logAudit("Settings", $editing ? "Edit" : "Create", "$session_name saved alert rule #$rule_id");
    flashAlert("Alert rule saved");
    redirect('fork_alert_rules.php');

}

if (isset($_GET['fork_delete_alert_rule'])) {

    validateCSRFToken();

    $rule_id = intval($_GET['fork_delete_alert_rule']);
    mysqli_query($mysqli, "DELETE FROM fork_alert_rules WHERE rule_id = $rule_id");
    logAudit("Settings", "Delete", "$session_name deleted alert rule #$rule_id");
    flashAlert("Alert rule deleted", 'error');
    redirect('fork_alert_rules.php');

}
