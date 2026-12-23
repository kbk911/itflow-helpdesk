<?php

/*
 * Fork - a ticket prefix that changes every month: 2026-12-1041, then 2027-01-1042.
 *
 * Admin > Settings > Tickets has a switch and a format ({YYYY}, {YY} and {MM}). While it is on,
 * forkTicketPrefixRefresh() runs wherever ITFlow's functions are loaded (fork/bootstrap.php) and where its
 * timezone is set (includes/inc_set_timezone.php) - every page, cron job and API call - and writes this month's prefix to ITFlow's own config_ticket_prefix
 * when it isn't there yet. So the first thing to run in a new month changes it, before any ticket is
 * made, and each of the places ITFlow makes a ticket needs no change. The number itself carries on
 * counting. Tickets keep the prefix they were given.
 */

const FORK_TICKET_FORMAT = '{YYYY}-{MM}-';

/**
 * What a ticket prefix can be, as a regular expression without anchors. ITFlow's own rule is letters
 * and hyphens; ours has digits too, but not last: the number follows straight after it.
 */
const FORK_TICKET_PREFIX_PATTERN = '[A-Za-z0-9\\-]*[A-Za-z\\-]';

/** The prefix $format gives at $when - {YYYY}-{MM}- as 2026-12-. */
function forkTicketPrefixFor(string $format, DateTimeInterface $when): string
{
    return strtr($format, ['{YYYY}' => $when->format('Y'), '{YY}' => $when->format('y'), '{MM}' => $when->format('m')]);
}

/** What is wrong with a monthly format - '' when nothing is. */
function forkTicketFormatProblem(string $format): string
{
    if (!str_contains($format, '{MM}')) {
        return 'It needs {MM}, the month, or it would never change.';
    }
    $prefix = forkTicketPrefixFor($format, new DateTimeImmutable('2026-12-01'));
    if (!preg_match('/^' . FORK_TICKET_PREFIX_PATTERN . '$/D', $prefix)) {
        return 'Only letters, digits, hyphens, {YYYY}, {YY} and {MM}, with a letter or hyphen last - the number comes straight after it.';
    }
    // A reply by email finds its ticket by up to 40 characters in brackets, 10 of them the number
    return strlen($prefix) > 30 ? 'Up to 30 characters.' : '';
}

/** Now, in ITFlow's timezone - the month turns at midnight there, whatever the server's clock is set to. */
function forkTicketNow(string $timezone): DateTimeImmutable
{
    try {
        return new DateTimeImmutable('now', new DateTimeZone($timezone));
    } catch (Exception $e) {
        return new DateTimeImmutable('now');
    }
}

/** ['monthly' => bool, 'format' => string, 'prefix' => the one in use, 'timezone' => string], or null before its database update. */
function forkTicketNumbering(): ?array
{
    global $mysqli;
    if (!($mysqli ?? null) instanceof mysqli) {
        return null;
    }
    try {
        $result = mysqli_query($mysqli, "SELECT numbering_monthly, numbering_format, config_ticket_prefix, config_timezone
            FROM fork_ticket_numbering JOIN settings ON company_id = 1 WHERE numbering_id = 1");
    } catch (mysqli_sql_exception $e) {
        return null;
    }
    $row = $result ? mysqli_fetch_assoc($result) : null;
    return $row ? [
        'monthly' => (bool) intval($row['numbering_monthly']),
        'format' => (string) $row['numbering_format'],
        'prefix' => (string) $row['config_ticket_prefix'],
        'timezone' => (string) $row['config_timezone'],
    ] : null;
}

/** Puts this month's prefix in ITFlow's settings when the monthly prefix is on and it isn't there yet. */
function forkTicketPrefixRefresh(): void
{
    global $mysqli;
    $numbering = forkTicketNumbering();
    if (!$numbering || !$numbering['monthly']) {
        return;
    }
    $prefix = forkTicketPrefixFor($numbering['format'], forkTicketNow($numbering['timezone']));
    if ($prefix === $numbering['prefix']) {
        return;
    }
    mysqli_query($mysqli, "UPDATE settings SET config_ticket_prefix = '" . escapeSql($prefix) . "' WHERE company_id = 1");
    // Two pages at midnight both get here - only the one that changed it says so
    if (mysqli_affected_rows($mysqli) > 0) {
        logAudit('Settings', 'Edit', escapeSql("The ticket prefix changed from {$numbering['prefix']} to $prefix for the month"));
    }
}

/**
 * The monthly switch and format in a numbering form that was sent, else as saved (Get started has
 * the prefix but not the switch) - ['monthly', 'format'], or null before the database update.
 */
function forkTicketNumberingPosted(array $post): ?array
{
    $saved = forkTicketNumbering();
    if (!$saved || !isset($post['fork_ticket_format'])) {
        return $saved;
    }
    $monthly = !empty($post['fork_ticket_monthly']);
    // Off, the format isn't in use, so one half typed doesn't stop the save - the saved one stays
    return ['monthly' => $monthly, 'format' => $monthly ? strtoupper(trim((string) $post['fork_ticket_format'])) : $saved['format']] + $saved;
}

/** For settingsNumberingCheck() - the prefix to save, this month's when the monthly prefix is on, and errors by field. */
function forkTicketPrefixCheck(string $prefix, array $post): array
{
    $numbering = forkTicketNumberingPosted($post);
    if (!$numbering || !$numbering['monthly']) {
        return [$prefix, []];
    }
    $problem = forkTicketFormatProblem($numbering['format']);
    if ($problem !== '') {
        // The prefix as it is, so the format is the only thing said to be wrong
        return [$numbering['prefix'], ['fork_ticket_format' => $problem]];
    }
    return [forkTicketPrefixFor($numbering['format'], forkTicketNow($numbering['timezone'])), []];
}

/** Saves the switch and format sent with Admin > Settings > Tickets, once checked - what changed, for the audit log. */
function forkTicketNumberingSave(array $post): array
{
    global $mysqli;
    $before = forkTicketNumbering();
    $after = forkTicketNumberingPosted($post);
    if (!$before || ($before['monthly'] === $after['monthly'] && $before['format'] === $after['format'])) {
        return [];
    }
    mysqli_query($mysqli, "UPDATE fork_ticket_numbering SET numbering_monthly = " . ($after['monthly'] ? 1 : 0) . ",
        numbering_format = '" . escapeSql($after['format']) . "' WHERE numbering_id = 1");
    return [$after['monthly'] ? 'Monthly ticket prefix on, as ' . $after['format'] : 'Monthly ticket prefix off'];
}

/** The switch and format under the ticket prefix in Admin > Settings > Tickets - '' before the database update. */
function forkTicketNumberingFieldsHtml(): string
{
    $numbering = forkTicketNumbering();
    if (!$numbering) {
        return '';
    }
    $now = forkTicketNow($numbering['timezone']);
    ob_start(); ?>
    <div class="mt-3" data-fork-ticket-monthly data-year="<?= $now->format('Y') ?>" data-month="<?= $now->format('m') ?>">
        <?= settingsSwitch('fork_ticket_monthly', $numbering['monthly'] ? 1 : 0, ['label' => 'Change the prefix every month',
            'help' => 'On the 1st, by itself. The number carries on counting, and tickets already made keep theirs.']) ?>
        <div class="mt-2" data-settings-depends-on="fork_ticket_monthly">
            <?= settingsInput('fork_ticket_format', $numbering['format'], ['icon' => 'fa-calendar-alt', 'maxlength' => 60, 'label' => 'Monthly prefix', 'placeholder' => FORK_TICKET_FORMAT,
                'help' => '<code>{YYYY}</code> or <code>{YY}</code> is the year and <code>{MM}</code> the month - <code>{YYYY}-{MM}-</code> is ' . escapeHtml(forkTicketPrefixFor(FORK_TICKET_FORMAT, $now)) . ' this month. Letters, digits and hyphens can go with them, as <code>TCK-{YY}{MM}-</code>.']) ?>
        </div>
    </div>
    <script src="<?= staticFileUrl('/js/fork_ticket_numbering.js') ?>" defer></script>
    <?php return ob_get_clean();
}
