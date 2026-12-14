# Fork Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn a plain ITFlow 26.12.10 checkout into a maintainable fork: a Docker dev environment, a test harness for our own code, our own database-change runner, and the bookkeeping that keeps upstream merges cheap.

**Architecture:** All fork code lives under `fork/`. ITFlow core files get one-line hooks only (`functions.php`, `admin/database_updates.php`, the two footers), each listed in `FORK_CHANGES.md`. Our schema changes are `fork/database/F####_name.php` files tracked in a `fork_migrations` table, never in ITFlow's `admin/database_updates/` (its highest file name sets ITFlow's database version).

**Tech Stack:** PHP 8.2+, MariaDB 11, Docker Compose, PHPUnit 11 (dev only, via Composer in `fork/`), GitHub Actions.

**Spec:** Claude Doc "Help desk design: ITFlow fork with Tactical RMM, WhatsApp and Android" — https://claude.ai/artifact/MwZEQsCfAtw4eYTfXweZrP (section "Fork strategy").

## Global Constraints

- Upstream: `https://github.com/itflow-org/itflow.git`, remote name `upstream`, branch `master`.
- Our remote: `origin` = `kbk911/itflow-helpdesk` (private), branch `main`.
- Edits to ITFlow-owned files: hooks only, each one listed in `FORK_CHANGES.md` with file and reason.
- Fork migration names match `^F\d{4}_[a-z0-9_]+$`; applied in name order; each runs once.
- Licence: AGPL-3.0. Portal and agent footers show a "Source" link when `FORK_SOURCE_URL` is set in `config.php`.
- Fork PHP code must not require Composer at runtime (Composer is dev-only, for PHPUnit).

## Review Focus

- A fork migration that throws: it must not be recorded as applied, and later ones must not run. (Task 3 test `testStopsAtFirstFailure`.)
- Files in `fork/database/` that don't match the name pattern (README, `.bak`): ignored, not run. (Task 3 test `testIgnoresFilesNotMatchingPattern`.)
- ITFlow update run twice: fork migrations already applied are skipped. (Task 3 test `testSkipsApplied`.)
- `FORK_SOURCE_URL` unset or not http(s): no link rendered, no PHP warning. (Task 4 tests.)
- Upstream merge conflicts in hooked files: the sync script stops and names the files. (Task 5 verification.)

---

### Task 1: Docker dev environment

**Files:**
- Create: `docker-compose.yml`, `fork/docker/Dockerfile`, `fork/docker/php.ini`, `fork/README.md`

- [ ] **Step 1:** `fork/docker/Dockerfile` from `php:8.2-apache` with extensions mysqli, intl, curl, mbstring, gd, xml, zip, fileinfo; `a2enmod rewrite headers`; DocumentRoot `/var/www/html`.
- [ ] **Step 2:** `docker-compose.yml`: service `app` (build above, port `8080:80`, repo mounted at `/var/www/html`), service `db` (`mariadb:11`, database/user/password `itflow`/`itflow`/`itflow`, volume `dbdata`).
- [ ] **Step 3: Verify** `docker compose up -d --build && curl -s -o /dev/null -w '%{http_code}' -L http://localhost:8080/setup/` → `200`.
- [ ] **Step 4: Verify** CLI setup completes: `docker compose exec app php scripts/setup_cli.php --help` lists options; run it against `db` and confirm `config.php` is written and `http://localhost:8080/login.php` returns 200.
- [ ] **Step 5:** `fork/README.md` "Dev environment" section with those commands. Add `config.php` stays git-ignored (check `.gitignore`).
- [ ] **Step 6: Commit** `git commit -m "fork: docker dev environment"`

### Task 2: Test harness and CI

**Files:**
- Create: `fork/composer.json`, `fork/phpunit.xml`, `fork/tests/bootstrap.php`, `fork/tests/SmokeTest.php`, `.github/workflows/fork-tests.yml`
- Modify: `.gitignore` (add `fork/vendor/`)

- [ ] **Step 1:** `fork/composer.json` requires-dev `phpunit/phpunit:^11`; `fork/phpunit.xml` test dir `fork/tests`, bootstrap `fork/tests/bootstrap.php` (requires `fork/functions/*.php` only, not ITFlow's `functions.php`).
- [ ] **Step 2: Write** `SmokeTest::testHarnessRuns` asserting `true`.
- [ ] **Step 3: Verify** `cd fork && composer install && vendor/bin/phpunit` → `OK (1 test`.
- [ ] **Step 4:** Workflow `fork-tests.yml` on push and pull_request: setup PHP 8.2, `composer install` in `fork/`, run phpunit.
- [ ] **Step 5: Commit** `git commit -m "fork: phpunit harness and CI"`

### Task 3: Fork migration runner

**Files:**
- Create: `fork/functions/fork_migrations.php`, `fork/database/F0001_fork_migrations_table.php`, `fork/database_updates.php`, `fork/scripts/migrate.php`, `fork/bootstrap.php`, `fork/tests/ForkMigrationsTest.php`
- Modify: `admin/database_updates.php` (one `require` at the end), `functions.php` (one `require_once` of `fork/bootstrap.php` at the end)

**Interfaces:**
- Produces: `forkMigrationFiles(string $dir): array` (name => path, name-sorted, pattern-filtered); `forkPendingMigrations(array $files, array $applied): array` (same shape, applied names removed); `forkApplyMigrations(array $pending, callable $run, callable $record): array` (runs each via `$run($name, $path)`, then `$record($name)`; stops at the first Throwable; returns `['applied' => string[], 'error' => ?string]`); `forkRunMigrations(mysqli $db): array` (same return; wires the above to the `fork_migrations` table). Later plans add migrations as `fork/database/F0002_...php`, each a script run with `$mysqli` in scope.

- [ ] **Step 1: Write failing tests** in `ForkMigrationsTest`:
  - `testListsMatchingFilesInOrder`: temp dir with `F0002_b.php`, `F0001_a.php` → keys `['F0001_a', 'F0002_b']`.
  - `testIgnoresFilesNotMatchingPattern`: plus `README.md`, `F1_x.php`, `F0003_a.php.bak` → only the two valid keys.
  - `testSkipsApplied`: pending of `[F0001_a, F0002_b]` with applied `['F0001_a']` → `['F0002_b']`.
  - `testStopsAtFirstFailure`: three pending, `$run` throws on the second → `applied == ['F0001_a']`, `error` contains `F0002_b`, `$record` called once.
- [ ] **Step 2: Verify fail** `vendor/bin/phpunit --filter ForkMigrationsTest` → errors, functions undefined.
- [ ] **Step 3: Implement** the four functions. `F0001` creates `fork_migrations (name varchar(64) PRIMARY KEY, applied_at datetime NOT NULL)`; `forkRunMigrations` creates that table itself if missing (`CREATE TABLE IF NOT EXISTS`) before reading applied names.
- [ ] **Step 4: Verify pass** → `OK`.
- [ ] **Step 5: Hooks.** `fork/database_updates.php` calls `forkRunMigrations($mysqli)` and logs an error via `error_log` (and `logApp` when present). `fork/scripts/migrate.php` (CLI only) loads `config.php` + `functions.php` and prints applied names. Add the two one-line requires.
- [ ] **Step 6: Verify in Docker** `docker compose exec app php fork/scripts/migrate.php` → prints `F0001_fork_migrations_table`; second run prints nothing applied; `SELECT name FROM fork_migrations` shows one row.
- [ ] **Step 7: Commit** `git commit -m "fork: own database migration runner"`

### Task 4: Source link (AGPL) and fork info

**Files:**
- Create: `fork/functions/fork_info.php`, `fork/tests/ForkInfoTest.php`
- Modify: `includes/footer.php`, `client/includes/footer.php` (one echo each)

**Interfaces:**
- Produces: `forkSourceUrl(): string` (`FORK_SOURCE_URL` when defined and http(s), else `''`); `forkSourceLinkHtml(): string` (`<a href="…" target="_blank" rel="noopener noreferrer">Source</a>` escaped, or `''`).

- [ ] **Step 1: Write failing tests:** `testEmptyWhenUndefined` (run in separate process), `testEmptyWhenNotHttp` (`javascript:alert(1)` → `''`), `testLinkEscaped` (URL with `"` and `<` → escaped in href).
- [ ] **Step 2: Verify fail**, **Step 3: implement**, **Step 4: verify pass.**
- [ ] **Step 5:** Footer hooks: agent footer appends ` · ` + link when non-empty; portal footer after "Powered by ITFlow".
- [ ] **Step 6: Verify in Docker** with `define('FORK_SOURCE_URL', 'https://example.com/src');` in `config.php`: login page/portal HTML contains `href="https://example.com/src"`; without it, no "Source" text.
- [ ] **Step 7: Commit** `git commit -m "fork: AGPL source link in footers"`

### Task 5: Fork bookkeeping and upstream sync

**Files:**
- Create: `FORK_CHANGES.md`, `fork/scripts/sync-upstream.sh`
- Modify: `fork/README.md`

- [ ] **Step 1:** `FORK_CHANGES.md`: table of every ITFlow-owned file we touched (Tasks 3–4: `functions.php`, `admin/database_updates.php`, `includes/footer.php`, `client/includes/footer.php`) with the reason.
- [ ] **Step 2:** `sync-upstream.sh`: `git fetch upstream`, `git merge --no-ff upstream/master`; on conflict print the conflicted files and those that appear in `FORK_CHANGES.md`, exit 1; on success run `fork` phpunit and `php -l` over changed PHP files.
- [ ] **Step 3: Verify** script on a clean tree prints "Already up to date" and exits 0.
- [ ] **Step 4: Commit** `git commit -m "fork: change log and upstream sync script"`
