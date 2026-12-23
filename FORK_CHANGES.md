# Changes to ITFlow's own files

Our code lives under `fork/`. These are the only ITFlow files we have edited, each with a one-line
hook marked `Fork:`. When an upstream merge conflicts in one of them, keep upstream's version and put
the hook back.

| File | Hook | Why |
| --- | --- | --- |
| `functions.php` | `require_once __DIR__ . '/fork/bootstrap.php';` at the end | Loads `fork/functions/*.php` on every page, cron job and API call |
| `admin/database_updates.php` | `require __DIR__ . '/../fork/database_updates.php';` after ITFlow's updates, when they succeeded | Runs our `fork/database/F####_*.php` migrations whenever ITFlow updates its database |
| `includes/footer.php` | `forkSourceLinkHtml()` in the admin and guest footers | AGPL: offers our source to everyone who uses the fork |
| `client/includes/footer.php` | `forkSourceLinkHtml()` after "Powered by ITFlow" | AGPL, client portal |
| `guest/kb.php` | `forkSourceLinkHtml()` after "Powered by ITFlow" | AGPL, public help center |
| `login.php` | `forkSourceLinkHtml()` after "Powered by ITFlow" | AGPL, sign-in page |
| `agent/ticket.php` | `forkTicketDevicePanelHtml()` under the primary asset and under each other asset in the ticket's Links card | Tactical status and the Actions menu for each linked PC |
| `functions/rmm.php` | `forkAlertRuleIgnores()` at the top of `rmmAlertTicket()`; `forkAlertRulePriority()` on the priority line and `forkAlertRuleApplied()` before the return in `rmmAlertTicketOpen()` | Per-client alert rules: no ticket, priority, assignee, who is told |
| `functions/settings.php` | `fork_alert_rules.php` and `fork_whatsapp.php` entries after RMM Providers in the Integrations group | Admin menu entries for Alert Rules and WhatsApp |
| `functions/agent_nav.php` | `fork_whatsapp.php` entry after Texts | WhatsApp messages waiting for a tech, with a count |
| `includes/cron_jobs.php` | `array_merge($jobs, forkCronJobs())` before the managed/demo filter | Our cron jobs (WhatsApp) in ITFlow's job list |
| `agent/post/ticket.php` | `forkWaAfterPublicReply()` after the reply's message is chosen | A public reply on a WhatsApp ticket goes back on WhatsApp |
| `agent/ticket.php` | `$reply_sms_line .= forkWaReplyStateHtml()` with each reply | Sent / delivered / read / failed on WhatsApp, or that it came in on WhatsApp |
| `functions/settings.php` | `forkTicketPrefixCheck()` in `settingsNumberingCheck()`; `FORK_TICKET_PREFIX_PATTERN` there and in `settingsNumberingFields()`, which is read-only while the prefix is monthly | A ticket prefix can have digits in it (2026-12-), and changes every month |
| `admin/settings_ticket.php` | `forkTicketNumberingFieldsHtml()` under the ticket numbering fields | The monthly prefix's switch and format |
| `admin/post/settings_ticket.php` | `forkTicketNumberingSave()` passed to `settingsSave()` | Saves them |
| `guest/guest_view_ticket.php` | `ticketReference($ticket)` in the reply-by-email subject | ITFlow used today's prefix, so a reply on an older ticket would not find it |
| `client/post.php` | `ticketReference()` in the bad feedback notification | The same: the prefix the ticket was given |
| `includes/inc_set_timezone.php` | `forkTicketPrefixRefresh()` at the end | The API loads functions.php before it connects to the database, too early for the refresh in `fork/bootstrap.php` |
| `agent/includes/side_nav.php` | `forkAssetsNavHtml()` under Support | The Assets entry in the main menu, with a count |
| `agent/assets.php` | `forkAssetMenuHtml()` at the top of each row's menu | Remote session, remote background and patches from a client's own asset list |
| `agent/asset.php` | `forkRemoteUrls()` after `$rmm_urls` | Remote links on an asset's page go through our log of who opened what |
| `functions/rmm.php` | `forkSigninRecord()` near the end of `rmmDeviceSave()` | Keeps who was signed in at each sync, for the sign-in report |
| `functions/rmm_tactical.php` | `'signed_in' => empty($agent['italic'])` on the device | Tactical keeps showing the last user; this says whether they are there now |
| `functions/reports.php` | `+ forkAssetReports()` on the clients group; `asset_id` in the filters `reportTabsHtml()` keeps | The Asset Time report and its three tabs |

Files we added outside `fork/` (not ITFlow's, so they never conflict): `docker-compose.yml`, `FORK_CHANGES.md`,
`.github/workflows/fork-tests.yml`, `docs/superpowers/`, `agent/post/fork_rmm_actions.php` (loaded by
`agent/post.php`'s glob), `agent/modals/fork/rmm_action.php`, `admin/fork_alert_rules.php`, `admin/modals/fork/alert_rule.php`,
`admin/post/fork_alert_rules.php` (loaded by `admin/post.php`'s glob), `api/whatsapp/meta.php`, `cron/fork_whatsapp.php`,
`admin/fork_whatsapp.php`, `admin/modals/fork/whatsapp_client.php`, `admin/post/fork_whatsapp.php`, `agent/fork_whatsapp.php`,
`agent/modals/fork/whatsapp_link.php`, `agent/post/fork_whatsapp.php`, `js/fork_ticket_numbering.js`, `agent/fork_assets.php`,
`agent/fork_patches.php`, `agent/post/fork_assets.php`, `agent/post/fork_patches.php`, `agent/reports/fork_asset_signins.php`,
`agent/reports/fork_asset_time.php`, `agent/reports/fork_asset_remote.php`.
