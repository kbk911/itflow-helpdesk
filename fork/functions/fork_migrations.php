<?php

/*
 * Fork migrations - our own database changes, kept apart from ITFlow's.
 *
 * ITFlow's database version is the highest file name in admin/database_updates/, so our changes
 * can't go there. Ours are fork/database/F####_name.php, each run once, in name order, with
 * $mysqli in scope, and recorded in the fork_migrations table. They run at the end of every
 * ITFlow database update (fork/database_updates.php) and from the CLI (fork/scripts/migrate.php).
 *
 * A migration should be re-runnable where it can be (check before ALTER), as ITFlow's are:
 * one that fails part-way is not recorded and runs again next time.
 */

/** Our migrations in $dir - name => path, in name order. Files not named F####_lowercase.php are left out. */
function forkMigrationFiles(string $dir): array
{
    $files = [];
    foreach (glob(rtrim($dir, '/') . '/*.php') ?: [] as $path) {
        $name = basename($path, '.php');
        if (preg_match('/^F\d{4}_[a-z0-9_]+$/', $name)) {
            $files[$name] = $path;
        }
    }
    ksort($files, SORT_STRING);
    return $files;
}

/** $files without the ones already applied - same shape, same order. */
function forkPendingMigrations(array $files, array $applied): array
{
    return array_diff_key($files, array_flip($applied));
}

/**
 * Run each pending migration with $run($name, $path), then $record($name). Stops at the first one that
 * throws: it isn't recorded and nothing after it runs. Returns ['applied' => names, 'error' => ?string].
 */
function forkApplyMigrations(array $pending, callable $run, callable $record): array
{
    $applied = [];
    foreach ($pending as $name => $path) {
        try {
            $run($name, $path);
        } catch (Throwable $e) {
            return ['applied' => $applied, 'error' => "$name: " . $e->getMessage()];
        }
        $record($name);
        $applied[] = $name;
    }
    return ['applied' => $applied, 'error' => null];
}

/** Apply every pending migration in fork/database/ to this database - as forkApplyMigrations() answers. */
function forkRunMigrations(mysqli $mysqli): array
{
    mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS `fork_migrations` (
        `name` varchar(64) NOT NULL,
        `applied_at` datetime NOT NULL,
        PRIMARY KEY (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

    $applied = [];
    $result = mysqli_query($mysqli, "SELECT `name` FROM `fork_migrations`");
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $applied[] = $row['name'];
    }

    $pending = forkPendingMigrations(forkMigrationFiles(__DIR__ . '/../database'), $applied);

    return forkApplyMigrations(
        $pending,
        function (string $name, string $path) use ($mysqli) {
            (function () use ($mysqli, $path) {
                require $path;
            })();
        },
        function (string $name) use ($mysqli) {
            $statement = mysqli_prepare($mysqli, "INSERT INTO `fork_migrations` (`name`, `applied_at`) VALUES (?, NOW())");
            mysqli_stmt_bind_param($statement, 's', $name);
            mysqli_stmt_execute($statement);
        }
    );
}
