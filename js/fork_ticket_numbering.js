/*
 * Fork - Admin > Settings > Tickets: while "Change the prefix every month" is on, the prefix is the
 * one the monthly format gives now and can't be typed (fork/functions/fork_ticket_numbering.php).
 */
(function () {
    'use strict';

    function init(box) {
        var form = box.closest('form');
        var toggle = form.querySelector('[name="fork_ticket_monthly"]');
        var format = form.querySelector('[name="fork_ticket_format"]');
        var prefix = form.querySelector('[name="config_ticket_prefix"]');
        var typed = prefix.value;

        function sync() {
            if (toggle.checked) {
                if (!prefix.readOnly) {
                    typed = prefix.value;
                }
                prefix.value = format.value.trim().toUpperCase()
                    .replace(/\{YYYY\}/g, box.dataset.year)
                    .replace(/\{YY\}/g, box.dataset.year.slice(-2))
                    .replace(/\{MM\}/g, box.dataset.month);
            } else if (prefix.readOnly) {
                prefix.value = typed;
            }
            prefix.readOnly = toggle.checked;
            // The "next ticket is" line follows the prefix (js/settings.js)
            prefix.dispatchEvent(new Event('input', { bubbles: true }));
        }

        toggle.addEventListener('change', sync);
        format.addEventListener('input', sync);
        form.addEventListener('settings:reset', function () {
            prefix.readOnly = false;
            sync();
        });
        prefix.readOnly = toggle.checked;
    }

    document.querySelectorAll('[data-fork-ticket-monthly]').forEach(init);
})();
