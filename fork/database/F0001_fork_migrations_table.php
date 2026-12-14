<?php

/*
 * F0001 - the table that records which fork migrations have run. forkRunMigrations() makes it
 * before anything else, so this one only records that the fork's migrations started here.
 */

mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_migrations` (
    `name` varchar(64) NOT NULL,
    `applied_at` datetime NOT NULL,
    PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
