# Our fork of ITFlow

This repository is ITFlow (https://github.com/itflow-org/itflow) plus our own help desk features:
Tactical RMM actions on PCs, a WhatsApp channel, a modern theme and the API the Android app uses.
Everything of ours lives under `fork/`. ITFlow's own files only get one-line hooks, listed in
`FORK_CHANGES.md` at the repository root.

## Dev environment

Needs Docker with Compose.

```bash
docker compose up -d --build          # ITFlow on http://localhost:8080, MariaDB in "db"
docker compose exec -T app php scripts/setup_cli.php --non-interactive --skip-get-started \
  --database itflow --host db --username itflow --password itflow \
  --base-url localhost:8080 --user-name "Dev Admin" --user-email admin@example.com \
  --user-password 'devpassword1' --company-name "Dev MSP" --country "South Africa" \
  --locale en_US --currency ZAR --timezone Africa/Johannesburg
```

Then sign in at http://localhost:8080/login.php as admin@example.com / devpassword1.
`config.php` is written into the repository folder and is git-ignored. To start again from
scratch: `docker compose down -v && rm config.php`.

## Tests

```bash
cd fork && composer install && vendor/bin/phpunit
```

Our tests cover only our own code (`fork/functions/`) and need no database. CI runs them on
every push (`.github/workflows/fork-tests.yml`).

## Database changes

Add `fork/database/F####_short_name.php` (next number, lowercase name). It runs once, with
`$mysqli` in scope, at the end of every ITFlow database update, or by hand:
`php fork/scripts/migrate.php`. Never add files to `admin/database_updates/` - that folder sets
ITFlow's own database version.

## Taking ITFlow's updates

`fork/scripts/sync-upstream.sh` merges the latest ITFlow into the current branch, then checks
PHP syntax and runs our tests. On a conflict it lists the files and marks the ones we hook.

## Running it for real

ITFlow's built-in updater (Admin > Update, `scripts/update_cli.php`) does a `git pull` of whatever
the install's git remote is and discards local changes. On our server the install must be a clone
of **our** repository on branch `main`, never ITFlow's, or an update would wipe our changes.

Set `define('FORK_SOURCE_URL', 'https://...');` in `config.php` to an address that serves this
fork's source code: ITFlow is AGPL-3.0, so clients using our portal must be offered it.

On Apache, `fork/.htaccess` keeps everything under `fork/` off the web. On nginx add
`location ^~ /fork/ { deny all; }` to the site. Never run `composer install` on the server:
`fork/vendor/` is for development only.
