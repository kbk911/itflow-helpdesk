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

## Actions on PCs from a ticket

A ticket's linked assets that are PCs in Tactical RMM show their status, who is signed in, what needs
attention, a Remote in button and, for techs with Support edit access, an Actions menu: run a script,
reboot now, and on Windows scan for or install patches. Every action is written on the ticket as an
internal note by the tech, with what Tactical answered, and in the audit log.

Setting it up in Tactical RMM:
- The API key ITFlow uses (Admin > Integrations > RMM Providers) belongs to a Tactical user whose role may
  list scripts, run scripts, reboot agents and manage Windows updates - and nothing more.
- Put the scripts techs may run from a ticket in the script category **Help desk**. Another name can be
  set with `define('FORK_RMM_SCRIPT_CATEGORY', 'Name');` in `config.php`. Scripts outside it can't be run
  from ITFlow, whatever a form says.

Trying it on the dev environment, with a stand-in for Tactical's API:

```bash
docker compose exec -T -d app php -S 0.0.0.0:9000 fork/tests/fixtures/tactical_mock.php
docker compose exec -T app php fork/tests/fixtures/seed_rmm_demo.php   # prints the ticket ids
```

## Alert rules

Admin > Integrations > Alert Rules decides, per client and alert type, what a Tactical alert does:
no ticket, or a ticket at a set priority, assigned to a tech, with other techs told (a notification
and an email). The most specific rule wins: client + type, client + any, every client + type,
every client + any. With no rules ITFlow's own behaviour is unchanged. Alerts still need turning
on per provider under RMM Providers. Logic in `fork/functions/fork_alert_rules.php`, table from
`fork/database/F0002_alert_rules.php`. The mock Tactical serves open alerts from
`/tmp/tactical_mock_alerts.json` for trying it.

## WhatsApp

Admin > Integrations > WhatsApp holds the Meta Cloud API connection (phone number ID, token and app
secret, sealed), the webhook address and verify token to paste into Meta, this month's messages
against Meta's 1,000 free replies, and which clients take tickets on WhatsApp (off until turned on;
all contacts or only some). Meta posts to `api/whatsapp/meta.php`; every post must carry a valid
`X-Hub-Signature-256`. A known contact of a turned-on client gets a ticket (source WhatsApp), and
later messages are replies on it, with photos, files and voice notes attached. Anyone else waits
under WhatsApp in the agent menu, to be linked to a contact or let go. A public reply on a WhatsApp
ticket goes back on WhatsApp: as words within 24 hours of their last message, else as the
`ticket_update` template. The `fork_whatsapp` cron job works anything the webhook left.

Trying it locally: `docker compose exec -T -d app php -S 0.0.0.0:9001 fork/tests/fixtures/meta_mock.php`,
then set the Graph API address (under More) to `http://127.0.0.1:9001/v23.0` and the token to `test-token`.

## Monthly ticket prefix

Admin > Settings > Tickets > Numbering has "Change the prefix every month" (off until turned on) and
its format: `{YYYY}-{MM}-` makes 2026-12-1041, then 2027-01-1042 from midnight on the 1st in ITFlow's
timezone. The number carries on counting, and tickets keep the prefix they were given, so replies by
email still find them. There is no cron job for it: `forkTicketPrefixRefresh()` runs whenever ITFlow's
functions load and writes the new month's prefix to `config_ticket_prefix`, noted in the audit log.

## Assets, sign-in times and patches

**Assets** in the main menu lists every client's assets, or groups them by company or by Tactical
client and site. A PC's menu opens a remote session or remote background in Tactical in a new tab; the
tech's own Tactical sign-in decides what they may do there. Each one opened is kept (who, when, which PC,
which ticket). Tactical doesn't say when a session ends, so there is no length.

Reports > Asset Time has three tabs, each for one asset, one client or all, with CSV and PDF:
- **PC Sign-ins**: who was signed in and for how long. It is noted at each RMM sync, so it is right to
  about 15 minutes, starts when this is installed, and counts a locked PC as signed in. Kept 400 days.
  It is a record of people's working hours: `define('FORK_SIGNINS_OFF', true);` in `config.php` stops it.
- **Ticket Time**: time worked on the tickets linked to each asset. A ticket with two assets shows
  under both and counts once in the total.
- **Remote Sessions**: the sessions opened from here.

**Patches and schedule** on a Windows PC reads Tactical live: patches to approve, approved and waiting,
ignored and installed, with the PC's install schedule and automatic approval. Techs with Support edit
access can approve, ignore, scan and install. The schedule itself is changed in Tactical. A severity its
policy approves automatically is approved again even after being ignored by hand. The API key's Tactical
role needs **Manage Windows Updates**, for reading too.

Tables come from `fork/database/F0005_asset_signins.php`: run `php fork/scripts/migrate.php` once.
