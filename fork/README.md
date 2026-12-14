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
