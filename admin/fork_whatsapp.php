<?php

/*
 * Fork - Admin > Integrations > WhatsApp: the Cloud API connection, this month's messages against
 * Meta's free 1,000, and which clients take tickets on WhatsApp (fork/functions/fork_whatsapp_glue.php).
 * Saved by admin/post/fork_whatsapp.php; a client's setting in modals/fork/whatsapp_client.php.
 */

require_once "includes/inc_all_admin.php";

if (!forkWaReady()) { ?>
    <div class="alert alert-warning">WhatsApp needs the database update - <a href="update.php" class="alert-link">Maintenance &gt; Update</a>.</div>
    <?php require_once "../includes/footer.php";
    return;
}

$settings = forkWaSettings(true);
$csrf = $_SESSION['csrf_token'];
$month = date('Y-m');
$count = forkWaMonthCount($month);
$has_token = forkWaSecret('token') !== '';
$has_secret = forkWaSecret('app_secret') !== '';
$clients = mysqli_query($mysqli, "SELECT fork_wa_client_settings.*, client_name,
        (SELECT COUNT(*) FROM fork_wa_contact_allowed JOIN contacts ON contacts.contact_id = fork_wa_contact_allowed.contact_id WHERE contact_client_id = fork_wa_client_settings.client_id) AS listed
    FROM fork_wa_client_settings JOIN clients ON clients.client_id = fork_wa_client_settings.client_id ORDER BY client_name");

?>
<?= adminNavGroupTabsHtml('integrations') ?>
<div class="row">
    <div class="col-lg-7">
        <form class="card" action="post.php" method="post" autocomplete="off" data-fork-whatsapp-settings>
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="card-header bg-dark py-2">
                <h3 class="card-title mt-2"><i class="fab fa-fw fa-whatsapp me-2"></i>WhatsApp</h3>
            </div>
            <div class="card-body">
                <p class="text-body-secondary">Clients message your WhatsApp Business number; a contact you know gets a ticket, and your public replies on it go back on WhatsApp.
                    You need a verified Meta Business account, a WhatsApp Business app with your number, a permanent token, and two approved templates:
                    <code><?= escapeHtml($settings['wa_template_update']) ?></code> ("There's an update on ticket {{1}}. Reply here to see it.") and <code><?= escapeHtml($settings['wa_template_unknown']) ?></code>.</p>

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" id="waEnabled" name="enabled" value="1" <?= intval($settings['wa_enabled']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="waEnabled">Turned on</label>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="waPhoneId">Phone number ID</label>
                        <input type="text" class="form-control" id="waPhoneId" name="phone_number_id" value="<?= escapeHtml($settings['wa_phone_number_id']) ?>" placeholder="From WhatsApp > API Setup">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="waDisplay">The number, as clients see it</label>
                        <input type="text" class="form-control" id="waDisplay" name="display_number" value="<?= escapeHtml($settings['wa_display_number']) ?>" placeholder="+27 82 000 0000">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="waToken">Access token</label>
                    <input type="password" class="form-control" id="waToken" name="token" placeholder="<?= $has_token ? 'Kept - type a new one to change it' : 'A system user\'s permanent token' ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="waSecret">App secret</label>
                    <input type="password" class="form-control" id="waSecret" name="app_secret" placeholder="<?= $has_secret ? 'Kept - type a new one to change it' : 'App settings > Basic' ?>">
                    <div class="form-text">Every message Meta sends here is checked against it; without it nothing is taken.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Webhook</label>
                    <div class="input-group mb-1">
                        <span class="input-group-text">Callback URL</span>
                        <input type="text" class="form-control" readonly value="<?= escapeHtml(forkWaWebhookUrl()) ?>">
                    </div>
                    <div class="input-group">
                        <span class="input-group-text">Verify token</span>
                        <input type="text" class="form-control" name="verify_token" value="<?= escapeHtml($settings['wa_verify_token']) ?>" placeholder="Made for you when you save">
                    </div>
                    <div class="form-text">Paste both into your app's WhatsApp > Configuration, and subscribe to <code>messages</code>.
                        <?= $settings['wa_last_inbound_at'] ? 'Last message in ' . escapeHtml(timeAgo($settings['wa_last_inbound_at'])) . '.' : 'Nothing has come in yet.' ?></div>
                </div>
                <details class="mb-2">
                    <summary class="text-body-secondary">More</summary>
                    <div class="row mt-2">
                        <div class="col-md-6 mb-3"><label class="form-label">Update template</label><input type="text" class="form-control" name="template_update" value="<?= escapeHtml($settings['wa_template_update']) ?>"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Language</label><input type="text" class="form-control" name="template_language" value="<?= escapeHtml($settings['wa_template_language']) ?>"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Unknown sender template</label><input type="text" class="form-control" name="template_unknown" value="<?= escapeHtml($settings['wa_template_unknown']) ?>"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Graph API address</label><input type="text" class="form-control" name="graph_url" value="<?= escapeHtml($settings['wa_graph_url']) ?>"></div>
                    </div>
                </details>
            </div>
            <div class="card-footer">
                <button type="submit" name="fork_save_whatsapp" class="btn btn-primary fw-bold"><i class="fas fa-check me-2"></i>Save</button>
            </div>
        </form>
    </div>
    <div class="col-lg-5">
        <div class="card mb-3" data-fork-whatsapp-usage>
            <div class="card-header py-2"><h3 class="card-title mt-2"><i class="fas fa-fw fa-chart-bar me-2"></i><?= date('F Y') ?></h3></div>
            <div class="card-body">
                <div class="d-flex justify-content-between"><span>Replies within 24 hours</span><strong><?= number_format($count['service']) ?> of <?= number_format(FORK_WA_FREE_SERVICE_PER_MONTH) ?> free</strong></div>
                <div class="progress my-2" style="height: 6px"><div class="progress-bar <?= $count['service'] >= FORK_WA_FREE_SERVICE_PER_MONTH ? 'bg-danger' : 'bg-success' ?>" style="width: <?= min(100, round($count['service'] / FORK_WA_FREE_SERVICE_PER_MONTH * 100)) ?>%"></div></div>
                <div class="d-flex justify-content-between"><span>Update templates (paid by Meta's rates)</span><strong><?= number_format($count['template']) ?></strong></div>
            </div>
        </div>
        <div class="card" data-fork-whatsapp-clients>
            <div class="card-header py-2">
                <h3 class="card-title mt-2"><i class="fas fa-fw fa-users me-2"></i>Clients</h3>
                <div class="card-tools"><button type="button" class="btn btn-primary btn-sm ajax-modal" data-modal-url="modals/fork/whatsapp_client.php"><i class="fas fa-plus me-1"></i>Client</button></div>
            </div>
            <div class="card-body pb-0"><p class="small text-body-secondary">A client's contacts can open tickets on WhatsApp only once their client is here and on. Anyone else's messages wait under WhatsApp in the menu.</p></div>
            <table class="table table-sm mb-0">
                <tbody>
                <?php $any = false; while ($client = mysqli_fetch_assoc($clients)) { $any = true; ?>
                    <tr data-fork-whatsapp-client="<?= intval($client['client_id']) ?>">
                        <td class="ps-3"><?= escapeHtml($client['client_name']) ?></td>
                        <td><?= intval($client['enabled']) ? (intval($client['all_contacts']) ? 'All contacts' : number_format(intval($client['listed'])) . ' contact' . (intval($client['listed']) === 1 ? '' : 's')) : '<span class="badge text-bg-secondary">Off</span>' ?></td>
                        <td class="text-end pe-3"><a href="#" class="ajax-modal" data-modal-url="modals/fork/whatsapp_client.php?client_id=<?= intval($client['client_id']) ?>">Edit</a></td>
                    </tr>
                <?php } if (!$any) { ?>
                    <tr><td class="text-center text-body-secondary py-3">No clients yet</td></tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php

require_once "../includes/footer.php";
