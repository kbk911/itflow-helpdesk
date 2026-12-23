<?php

/*
 * F0005 - who was signed in to each PC and when, and the remote sessions opened from ITFlow
 * (fork/functions/fork_assets.php).
 */

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_asset_signins` (
    `signin_id` int(11) NOT NULL AUTO_INCREMENT,
    `signin_provider_id` int(11) NOT NULL,
    `signin_remote_id` varchar(100) NOT NULL,
    `signin_asset_id` int(11) NOT NULL DEFAULT 0,
    `signin_client_id` int(11) NOT NULL DEFAULT 0,
    `signin_hostname` varchar(255) NOT NULL DEFAULT '',
    `signin_user` varchar(255) NOT NULL,
    `signin_started_at` datetime NOT NULL,
    `signin_seen_at` datetime NOT NULL,
    PRIMARY KEY (`signin_id`),
    KEY `signin_device` (`signin_provider_id`, `signin_remote_id`, `signin_id`),
    KEY `signin_asset` (`signin_asset_id`, `signin_seen_at`),
    KEY `signin_seen_at` (`signin_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_remote_sessions` (
    `remote_id` int(11) NOT NULL AUTO_INCREMENT,
    `remote_kind` varchar(20) NOT NULL,
    `remote_asset_id` int(11) NOT NULL DEFAULT 0,
    `remote_client_id` int(11) NOT NULL DEFAULT 0,
    `remote_hostname` varchar(255) NOT NULL DEFAULT '',
    `remote_ticket_id` int(11) NOT NULL DEFAULT 0,
    `remote_user_id` int(11) NOT NULL DEFAULT 0,
    `remote_opened_at` datetime NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`remote_id`),
    KEY `remote_asset` (`remote_asset_id`, `remote_opened_at`),
    KEY `remote_opened_at` (`remote_opened_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
