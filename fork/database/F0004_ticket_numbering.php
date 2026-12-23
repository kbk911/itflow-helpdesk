<?php

/*
 * F0004 - a ticket prefix that changes every month (fork/functions/fork_ticket_numbering.php).
 * Off until turned on in Admin > Settings > Tickets.
 */

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_ticket_numbering` (
    `numbering_id` tinyint(1) NOT NULL DEFAULT 1,
    `numbering_monthly` tinyint(1) NOT NULL DEFAULT 0,
    `numbering_format` varchar(60) NOT NULL DEFAULT '{YYYY}-{MM}-',
    PRIMARY KEY (`numbering_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($mysqli, "INSERT IGNORE INTO `fork_ticket_numbering` SET `numbering_id` = 1");
