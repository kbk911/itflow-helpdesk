<?php

/*
 * F0003 - the WhatsApp channel (fork/functions/fork_whatsapp*.php).
 */

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_wa_settings` (
    `wa_id` tinyint(1) NOT NULL DEFAULT 1,
    `wa_enabled` tinyint(1) NOT NULL DEFAULT 0,
    `wa_phone_number_id` varchar(64) NOT NULL DEFAULT '',
    `wa_display_number` varchar(32) NOT NULL DEFAULT '',
    `wa_token` text NULL,
    `wa_app_secret` text NULL,
    `wa_verify_token` varchar(64) NOT NULL DEFAULT '',
    `wa_graph_url` varchar(200) NOT NULL DEFAULT 'https://graph.facebook.com/v23.0',
    `wa_template_language` varchar(10) NOT NULL DEFAULT 'en',
    `wa_template_update` varchar(64) NOT NULL DEFAULT 'ticket_update',
    `wa_template_unknown` varchar(64) NOT NULL DEFAULT 'unknown_sender',
    `wa_last_inbound_at` datetime NULL DEFAULT NULL,
    PRIMARY KEY (`wa_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_wa_messages` (
    `msg_id` int(11) NOT NULL AUTO_INCREMENT,
    `msg_wamid` varchar(128) NULL DEFAULT NULL,
    `msg_direction` enum('in','out') NOT NULL,
    `msg_number` varchar(32) NOT NULL DEFAULT '',
    `msg_name` varchar(100) NOT NULL DEFAULT '',
    `msg_contact_id` int(11) NOT NULL DEFAULT 0,
    `msg_client_id` int(11) NOT NULL DEFAULT 0,
    `msg_ticket_id` int(11) NOT NULL DEFAULT 0,
    `msg_ticket_reply_id` int(11) NOT NULL DEFAULT 0,
    `msg_user_id` int(11) NOT NULL DEFAULT 0,
    `msg_kind` varchar(20) NOT NULL DEFAULT 'text',
    `msg_mode` varchar(20) NOT NULL DEFAULT '',
    `msg_body` text NULL,
    `msg_media_id` varchar(128) NOT NULL DEFAULT '',
    `msg_media_type` varchar(100) NOT NULL DEFAULT '',
    `msg_filename` varchar(200) NOT NULL DEFAULT '',
    `msg_status` varchar(20) NOT NULL DEFAULT 'pending',
    `msg_error` varchar(500) NOT NULL DEFAULT '',
    `msg_sent_at` datetime NULL DEFAULT NULL,
    `msg_created_at` datetime NOT NULL DEFAULT current_timestamp(),
    `msg_updated_at` datetime NULL DEFAULT NULL ON UPDATE current_timestamp(),
    PRIMARY KEY (`msg_id`),
    UNIQUE KEY `msg_wamid` (`msg_wamid`),
    KEY `msg_number` (`msg_number`, `msg_direction`),
    KEY `msg_ticket` (`msg_ticket_id`),
    KEY `msg_status` (`msg_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_wa_client_settings` (
    `client_id` int(11) NOT NULL,
    `enabled` tinyint(1) NOT NULL DEFAULT 0,
    `all_contacts` tinyint(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_wa_contact_allowed` (
    `contact_id` int(11) NOT NULL,
    PRIMARY KEY (`contact_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
