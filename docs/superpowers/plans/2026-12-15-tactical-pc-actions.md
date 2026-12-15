# Tactical PC Actions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** From a ticket, a tech sees each linked PC's Tactical status and can run an approved script, reboot it, scan for patches or install patches; every action is logged on the ticket as an internal note with its output.

**Architecture:** Pure logic (request building, script filtering, permission rule, note text) in `fork/functions/fork_rmm_actions.php`, unit-tested. HTTP goes through ITFlow's own `rmmTacticalRequest()` (key, timeouts, error hints). UI = a device panel rendered under each asset in the ticket sidebar (two one-line hooks in `agent/ticket.php`), a modal `agent/modals/fork/rmm_action.php`, and a POST handler `agent/post/fork_rmm_actions.php` (auto-loaded by ITFlow's `agent/post.php` glob - no hook).

**Tech Stack:** PHP 8.2+, ITFlow functions (`rmmTacticalRequest`, `rmmDevicesForAsset`, `rmmDeviceStatePill`, `rmmDeviceAttention`, `ticketForRequest`, `ticketForModal`, `logAudit`, `flashAlert`), PHPUnit, Docker dev env with a mock Tactical API.

**Spec:** Claude Doc "Help desk design..." https://claude.ai/artifact/MwZEQsCfAtw4eYTfXweZrP, section "Tactical RMM: alerts and actions on PCs". Tactical endpoints checked against amidaware/tacticalrmm `develop`: `agents/urls.py`, `agents/views.py` (`run_script`, `Reboot`), `winupdate/views.py`, `scripts/views.py`.

## Global Constraints

- Tactical calls (all via `rmmTacticalRequest`, trailing slash kept):
  - scripts list: `GET /scripts/?showCommunityScripts=true` → list of `{id, name, description, category, args, default_timeout, hidden, supported_platforms}`
  - run script: `POST /agents/<agent_id>/runscript/` body `{"script": id, "output": "wait", "args": [..], "run_as_user": false, "env_vars": [], "timeout": secs}` → output text
  - reboot now: `POST /agents/<agent_id>/reboot/` → `"ok"`
  - patch scan: `POST /winupdate/<agent_id>/scan/`
  - patch install: `POST /winupdate/<agent_id>/install/` (installs updates Tactical's patch policy approves)
- Only scripts whose Tactical category equals `FORK_RMM_SCRIPT_CATEGORY` (config.php, default `Help desk`, case-insensitive), not hidden, and supporting the PC's platform (empty `supported_platforms` = all) can be run. No raw commands.
- Script timeout: script's `default_timeout`, clamped to 10–120 seconds.
- Every action needs `module_support` level 2 and client access to the ticket's client; the device must be on an asset linked to that ticket and belong to the ticket's client; device not removed; provider kind `tactical`.
- Patch actions only for platform `windows`.
- Note text: plain, internal, by the tech (`ticket_reply_by` = `$session_user_id`); output cut to 20,000 characters with "(output cut)".

## Review Focus

- Script id posted that isn't in the allowed list (forged form): refused, nothing sent to Tactical. (Task 1 `testScriptNotAllowedIsRefused` + Task 4 handler check.)
- Device on a different client's asset, or asset not linked to this ticket: refused. (Task 4 verification.)
- Tactical unreachable / 4xx: note still written saying it failed, with the error; tech sees an error flash. (Task 1 `testNoteForFailure`, Task 4 verification.)
- Huge or HTML-laden script output: escaped and truncated in the note. (Task 1 `testNoteOutputCutAndPlain`.)
- Linux/macOS agent: patch actions hidden and refused. (Task 1 `testPatchActionsWindowsOnly`.)

---

### Task 1: Pure action logic

**Files:** Create `fork/functions/fork_rmm_actions.php`, `fork/tests/ForkRmmActionsTest.php`

**Interfaces (produces):**
- `forkRmmActions(): array` — `['script' => 'Run a script', 'reboot' => 'Reboot now', 'patch_scan' => 'Scan for patches', 'patch_install' => 'Install patches']`
- `forkRmmActionsFor(string $platform): array` — the above minus patch actions unless `windows`
- `forkRmmScriptCategory(): string` — `FORK_RMM_SCRIPT_CATEGORY` or `'Help desk'`
- `forkRmmScriptsAllowed(array $scripts, string $category, string $platform): array` — filtered list, each `['id' => int, 'name' => string, 'description' => string, 'args' => array, 'timeout' => int]`, sorted by name
- `forkRmmActionRequest(string $action, string $agent_id, array $opts = []): array` — `['method', 'path', 'body' => ?array, 'timeout' => int]`; `$opts` for script: `script_id` int, `args` string[], `timeout` int; throws `InvalidArgumentException` for an unknown action
- `forkRmmCanAct(int $support_level): bool` — `>= 2`
- `forkRmmNoteText(string $who, string $action_label, string $device, bool $ok, string $output, string $error): string`

- [ ] Tests (write first, watch fail): `testActionsForWindowsAndLinux`, `testPatchActionsWindowsOnly`, `testScriptsFilteredByCategoryHiddenPlatform` (category match case-insensitive; hidden dropped; `supported_platforms ['linux']` dropped for windows; `[]` kept), `testScriptTimeoutClamped` (5→10, 300→120, 60→60), `testRequestForEachAction` (exact paths and bodies from Global Constraints; agent id url-encoded), `testUnknownActionThrows`, `testScriptNotAllowedIsRefused` (`forkRmmScriptsAllowed` result has no id 99 → handler helper `forkRmmFindScript(array $allowed, int $id): ?array` returns null), `testCanAct`, `testNoteForSuccess`, `testNoteForFailure`, `testNoteOutputCutAndPlain` (25,000 chars → 20,000 + "(output cut)"; text stays plain - HTML escaping is the note writer's job).
- [ ] Implement; `vendor/bin/phpunit` → OK. Commit `fork: tactical action logic`.

### Task 2: Runner and note writer (ITFlow-side glue)

**Files:** Modify `fork/functions/fork_rmm_actions.php`; Create `fork/tests/fixtures/tactical_mock.php`

**Interfaces (produces):**
- `forkRmmScripts(array $device_row): array` — `forkRmmScriptsAllowed()` of the live list; `[]` on API error
- `forkRmmRun(array $device_row, string $action, array $opts = []): array` — `['ok' => bool, 'output' => string, 'error' => string]` via `rmmTacticalRequest($device_row, ...)`; output = JSON string body or pretty JSON
- `forkRmmTicketNote(int $ticket_id, int $user_id, string $text): void` — internal reply by `$user_id`, HTML-escaped like `rmmTicketNote`, bumps `ticket_updated_at`
- `forkRmmTicketDevices(int $ticket_id): array` — asset_id => device rows (Tactical, not removed) for the ticket's primary + additional assets, only assets of the ticket's client

- [ ] Mock: `tactical_mock.php` for PHP's built-in server answering the five calls (checks `X-API-KEY: test-key`, 401 otherwise; agent `bad` → 400 `"Unable to contact the agent"`).
- [ ] Verify in Docker: seed provider (api_url = mock), client, asset, device; `php -r` calls `forkRmmScripts`, `forkRmmRun` for each action → expected outputs; wrong key → `ok=false` with Tactical hint.
- [ ] Commit `fork: tactical action runner`.

### Task 3: Device panel on the ticket

**Files:** Create `fork/functions/fork_rmm_panel.php`; Modify `agent/ticket.php` (two one-line hooks after each asset row), `FORK_CHANGES.md`

**Interfaces:** `forkTicketDevicePanelHtml(int $ticket_id, int $asset_id, array $devices, bool $can_act): string` — for each device: `rmmDeviceStatePill`, logged-in user, `rmmDeviceAttention` chips, Take Control / Open links (`rmmDeviceUrls`), and when `$can_act` an Actions dropdown whose items open `modals/fork/rmm_action.php?ticket_id=&device_id=&action=` via ITFlow's `ajax-modal`. `''` when no devices.

- [ ] Verify in Docker (logged-in curl): ticket with linked asset shows pill + Actions; user with support level 1 sees no Actions; asset with no device shows nothing new.
- [ ] Commit `fork: device panel on tickets`.

### Task 4: Action modal and handler

**Files:** Create `agent/modals/fork/rmm_action.php`, `agent/post/fork_rmm_actions.php`; Modify `FORK_CHANGES.md` (list new agent files)

- Modal: `ticketForModal($ticket_id, 2, true)`; device must be in `forkRmmTicketDevices`; script action lists `forkRmmScripts` (select + optional args one per line); reboot/patch show a confirm sentence naming the PC; empty script list explains the `Help desk` category.
- Handler (`isset($_POST['fork_rmm_action'])`): `validateCSRFToken()`, `ticketForRequest($ticket_id, 2)`, device check as above, action in `forkRmmActionsFor`, script id via `forkRmmFindScript(forkRmmScripts(...))`, `forkRmmRun`, `forkRmmTicketNote`, `logAudit('Ticket', 'RMM Action', ...)`, `flashAlert` success or error, `redirect()`.

- [ ] Verify in Docker via logged-in curl: each action writes a note with output; forged script id → error flash, mock received no runscript; device of another client → refused; agent `bad` → failure note + error flash.
- [ ] Commit `fork: run tactical actions from a ticket`.
