<?php

/*
 * F0002 - per-client alert rules (fork/functions/fork_alert_rules.php).
 */

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_alert_rules` (
    `rule_id` int(11) NOT NULL AUTO_INCREMENT,
    `rule_client_id` int(11) NOT NULL DEFAULT 0,
    `rule_alert_type` varchar(20) NOT NULL DEFAULT '',
    `rule_ignore` tinyint(1) NOT NULL DEFAULT 0,
    `rule_priority` varchar(20) NOT NULL DEFAULT '',
    `rule_assigned_to` int(11) NOT NULL DEFAULT 0,
    `rule_notify` varchar(255) NOT NULL DEFAULT '',
    `rule_note` varchar(255) NOT NULL DEFAULT '',
    `rule_matches` int(11) NOT NULL DEFAULT 0,
    `rule_matched_at` datetime NULL DEFAULT NULL,
    `rule_created_at` datetime NOT NULL DEFAULT current_timestamp(),
    `rule_created_by` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`rule_id`),
    UNIQUE KEY `rule_client_type` (`rule_client_id`, `rule_alert_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
