<?php

/*
 * Fork - per-client alert rules: what a Tactical RMM alert does for a client, by alert type.
 * Ignore it (no ticket), or open its ticket at a set priority, assigned to a tech, telling other techs.
 *
 * ITFlow's own alert code (functions/rmm.php) calls in at three hooks: rmmAlertTicket asks
 * forkAlertRuleIgnores(), rmmAlertTicketOpen asks forkAlertRulePriority() and, once the ticket is
 * open, forkAlertRuleApplied(). With no rules ITFlow behaves as it always did.
 *
 * Rules live in fork_alert_rules (fork/database/F0002_alert_rules.php), kept on
 * Admin > Integrations > Alert Rules (admin/fork_alert_rules.php).
 */

const FORK_ALERT_PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

/** Alert types a rule can be for - '' is any type. */
function forkAlertRuleTypes(): array
{
    return ['' => 'Any alert', 'availability' => 'PC offline / online', 'check' => 'Failing check', 'task' => 'Failing task'];
}

/**
 * The rule for an alert of $type on $client_id's device - most specific first: this client and
 * type, this client any type, every client this type, every client any type. Ties: lowest id.
 */
function forkAlertRulePick(array $rules, int $client_id, string $type): ?array
{
    $best = null;
    $best_rank = 0;
    foreach ($rules as $rule) {
        $rule_client = intval($rule['rule_client_id']);
        $rule_type = (string) $rule['rule_alert_type'];
        if (($rule_client !== 0 && $rule_client !== $client_id) || ($rule_type !== '' && $rule_type !== $type)) {
            continue;
        }
        $rank = ($rule_client !== 0 ? 2 : 0) + ($rule_type !== '' ? 1 : 0) + 1;
        if ($rank > $best_rank || ($rank === $best_rank && intval($rule['rule_id']) < intval($best['rule_id']))) {
            $best = $rule;
            $best_rank = $rank;
        }
    }
    return $best;
}

/** The user ids in a rule's notify list - positive, once each, in order. */
function forkAlertRuleNotifyIds(string $list): array
{
    $ids = [];
    foreach (explode(',', $list) as $part) {
        $part = trim($part);
        if (ctype_digit($part) && intval($part) > 0 && !in_array(intval($part), $ids, true)) {
            $ids[] = intval($part);
        }
    }
    return $ids;
}

/**
 * A rule as the form sent it, checked - [errors, clean values]. $existing: the rules there are,
 * to refuse a second one for the same client and type; $rule_id: the one being edited.
 */
function forkAlertRuleValidate(array $input, array $existing, int $rule_id = 0): array
{
    $errors = [];
    $client_id = max(0, intval($input['client_id'] ?? 0));
    $type = (string) ($input['alert_type'] ?? '');
    $ignore = !empty($input['ignore']) ? 1 : 0;
    $priority = (string) ($input['priority'] ?? '');
    $notify = $input['notify'] ?? [];
    $notify = forkAlertRuleNotifyIds(is_array($notify) ? implode(',', $notify) : (string) $notify);

    if (!array_key_exists($type, forkAlertRuleTypes())) {
        $errors[] = 'Pick an alert type from the list.';
        $type = '';
    }
    if ($priority !== '' && !in_array($priority, FORK_ALERT_PRIORITIES, true)) {
        $errors[] = 'Pick a priority from the list.';
        $priority = '';
    }
    foreach ($existing as $rule) {
        if (intval($rule['rule_id']) !== $rule_id && intval($rule['rule_client_id']) === $client_id && (string) $rule['rule_alert_type'] === $type) {
            $errors[] = 'There is already a rule for that client and alert type - edit that one.';
            break;
        }
    }

    $clean = [
        'client_id' => $client_id,
        'alert_type' => $type,
        'ignore' => $ignore,
        'priority' => $ignore ? '' : $priority,
        'assigned_to' => $ignore ? 0 : max(0, intval($input['assigned_to'] ?? 0)),
        'notify' => $ignore ? '' : implode(',', $notify),
        'note' => mb_substr(trim((string) ($input['note'] ?? '')), 0, 255),
    ];
    return [$errors, $clean];
}

/** One line on what a rule does, for the list and the ticket history. Plain text. */
function forkAlertRuleSummary(array $rule, array $user_names = []): string
{
    if (intval($rule['rule_ignore'])) {
        return 'No ticket';
    }
    $parts = ['Ticket at ' . ($rule['rule_priority'] !== '' ? $rule['rule_priority'] : 'priority by severity')];
    $assignee = intval($rule['rule_assigned_to']);
    if ($assignee) {
        $parts[] = 'assigned to ' . ($user_names[$assignee] ?? "user #$assignee");
    }
    $told = forkAlertRuleNotifyIds((string) $rule['rule_notify']);
    if ($told) {
        $parts[] = 'tell ' . implode(', ', array_map(function ($id) use ($user_names) {
            return $user_names[$id] ?? "user #$id";
        }, $told));
    }
    return implode(', ', $parts);
}

/* ------------------------------------------------------------ Glue - needs ITFlow and the database */

/** Whether the rules table is there (fork migration F0002). */
function forkAlertRulesReady(): bool
{
    global $mysqli;
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) mysqli_num_rows(mysqli_query($mysqli, "SHOW TABLES LIKE 'fork_alert_rules'"));
    }
    return $ready;
}

/** Every rule - cached for the request; $fresh after a change. */
function forkAlertRules(bool $fresh = false): array
{
    global $mysqli;
    static $rules = null;
    if ($fresh || $rules === null) {
        $rules = [];
        if (forkAlertRulesReady()) {
            $sql = mysqli_query($mysqli, "SELECT * FROM fork_alert_rules ORDER BY rule_id");
            while ($row = mysqli_fetch_assoc($sql)) {
                $rules[] = $row;
            }
        }
    }
    return $rules;
}

/** The rule for an alert on a device (as rmm_devices has it), or null. */
function forkAlertRuleFor(array $device, array $alert): ?array
{
    return forkAlertRulePick(forkAlertRules(), intval($device['rmm_device_client_id'] ?? 0), (string) ($alert['type'] ?? ''));
}

/** Counts a rule as used. */
function forkAlertRuleMatched(array $rule): void
{
    global $mysqli;
    mysqli_query($mysqli, "UPDATE fork_alert_rules SET rule_matches = rule_matches + 1, rule_matched_at = NOW() WHERE rule_id = " . intval($rule['rule_id']));
}

/** Hook (rmmAlertTicket): whether a rule says this alert opens no ticket. */
function forkAlertRuleIgnores(array $device, array $alert): bool
{
    $rule = forkAlertRuleFor($device, $alert);
    if ($rule && intval($rule['rule_ignore'])) {
        forkAlertRuleMatched($rule);
        return true;
    }
    return false;
}

/** Hook (rmmAlertTicketOpen): the priority for an alert's new ticket - the rule's, else $default. */
function forkAlertRulePriority(array $device, array $alert, string $default): string
{
    $rule = forkAlertRuleFor($device, $alert);
    return $rule && in_array((string) $rule['rule_priority'], FORK_ALERT_PRIORITIES, true) ? (string) $rule['rule_priority'] : $default;
}

/** An active tech (agent) user's id, name and email - null for anyone else. */
function forkAlertRuleAgent(int $user_id): ?array
{
    global $mysqli;
    $row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT user_id, user_name, user_email FROM users
        WHERE user_id = $user_id AND user_type = 1 AND user_status = 1 AND user_archived_at IS NULL"));
    return $row ?: null;
}

/**
 * Hook (rmmAlertTicketOpen, once the ticket is open): the rule's assignee gets the ticket and
 * the usual "assigned to you" email; the techs it names to tell get a notification and an email.
 */
function forkAlertRuleApplied(int $ticket_id, array $device, array $alert): void
{
    global $mysqli;
    $rule = forkAlertRuleFor($device, $alert);
    if (!$rule || intval($rule['rule_ignore'])) {
        return;
    }
    forkAlertRuleMatched($rule);
    $client_id = intval($device['rmm_device_client_id']);
    $host = (string) $device['rmm_device_hostname'];

    $assignee = forkAlertRuleAgent(intval($rule['rule_assigned_to']));
    if ($assignee) {
        $assignee_id = intval($assignee['user_id']);
        mysqli_query($mysqli, "UPDATE tickets SET ticket_assigned_to = $assignee_id WHERE ticket_id = $ticket_id");
        logTicketHistory($ticket_id, escapeSql("Assigned to {$assignee['user_name']} by alert rule #" . intval($rule['rule_id'])));
        triggerCustomAction('ticket_assign', $ticket_id);
        ticketMailAssigned($assignee_id, [$ticket_id], 'An alert rule');
    }

    $ticket = ticketRow($ticket_id);
    if (!$ticket) {
        return;
    }
    $reference = ticketReference($ticket);
    $told = [];
    $recipients = [];
    foreach (forkAlertRuleNotifyIds((string) $rule['rule_notify']) as $user_id) {
        $agent = forkAlertRuleAgent($user_id);
        if ($agent && (!$assignee || intval($assignee['user_id']) !== $user_id)) {
            $told[] = $user_id;
            if (trim((string) $agent['user_email']) !== '') {
                $recipients[] = ['email' => $agent['user_email'], 'name' => $agent['user_name'],
                    'footnote' => 'You get this because an alert rule in ITFlow (Admin > Integrations > Alert Rules) names you.'];
            }
        }
    }
    if ($told) {
        appNotifyUsers($told, 'RMM Alert', escapeSql("$reference - alert on $host: " . $ticket['ticket_subject']), "/agent/ticket.php?ticket_id=$ticket_id", $client_id, $ticket_id);
    }
    if ($recipients && function_exists('emailReady') && emailReady()) {
        ticketMailAgents($recipients, "Alert on $host - ticket $reference - " . $ticket['ticket_subject'], ticketAgentEmailContent($ticket, 'new', ['how' => 'rmm']));
    }
}
