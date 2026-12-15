# Per-client alert rules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Let the MSP decide, per client and per alert type, what a Tactical RMM alert does: open a ticket or be ignored, at which priority, assigned to whom, and which techs are told.

**Architecture:** ITFlow already turns Tactical alerts into tickets (functions/rmm.php, rmmAlertTicket / rmmAlertTicketOpen). We add a rules table and pure rule-picking logic under fork/, three one-line hooks in rmm.php, and an Admin > Integrations > Alert Rules page with a modal and handler.

**Tech Stack:** PHP 8.3, MariaDB, ITFlow 26.12.10, PHPUnit 11 (fork/).

**Spec:** Design doc phase 3 "per-client alert rules" (https://claude.ai/artifact/MwZEQsCfAtw4eYTfXweZrP) and Kevin's ask: "get alerts from devices ... up/down, patches required".

## Global Constraints
- All new code under fork/ (plus agent/admin entry files named fork_*); core edits are one-line hooks listed in FORK_CHANGES.md.
- Migrations as fork/database/F####_*.php.
- Priorities are ITFlow's TICKET_PRIORITIES: Low, Medium, High, Urgent.
- Alert types Tactical gives: availability, check, task (anything else matches "any type" rules only).
- Without any rule, behaviour is exactly upstream ITFlow's.

## Rule model (table fork_alert_rules)
rule_id, rule_client_id (0 = every client), rule_alert_type ('' = any), rule_ignore (0/1), rule_priority ('' = by severity),
rule_assigned_to (user id, 0 none), rule_notify (comma list of user ids), rule_note, rule_matches, rule_matched_at, rule_created_at, rule_created_by.
Picking: most specific wins - client+type, then client+any, then every-client+type, then every-client+any; ties by lowest id.

## Review Focus
1. A rule for an archived/removed user as assignee or notify - skip that user, still open the ticket.
2. A client deleted after its rule was made - rule simply never matches; page lists it as "(client gone)".
3. An "ignore" rule for an alert that already has an open ticket - the alert is stored as known, the ticket isn't touched.
4. Two rules of equal specificity - lowest id wins, and the form refuses a duplicate client+type.
5. A rule priority not in TICKET_PRIORITIES - refused by validation, falls back to severity.

### Task 1: Rule logic (fork/functions/fork_alert_rules.php, fork/tests/ForkAlertRulesTest.php)
Pure: forkAlertRuleTypes(): array, forkAlertRulePick(array $rules, int $client_id, string $type): ?array,
forkAlertRuleValidate(array $input, array $existing): array [errors[], clean[]], forkAlertRuleNotifyIds(string): int[].
Tests: specificity order, ties, unknown type, validation (bad priority, bad type, duplicate, client 0 ok).

### Task 2: Migration F0002 + glue + rmm.php hooks
Glue: forkAlertRules() (cached), forkAlertRuleFor(array $device, array $alert): ?array, forkAlertRuleIgnores(...): bool (counts the match),
forkAlertRulePriority(array $device, array $alert, string $default): string, forkAlertRuleApplied(int $ticket_id, array $device, array $alert): void (assign + in-app + email).
Hooks: top of rmmAlertTicket (ignore -> rmmAlertInsert with ticket 0, counts known), priority line in rmmAlertTicketOpen, before its return.
Verify against mock Tactical alerts endpoint.

### Task 3: Admin page, modal, handler, nav hook; README, FORK_CHANGES.
