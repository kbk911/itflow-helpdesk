<?php

/*
 * Fork info - where this fork's source code can be had.
 *
 * ITFlow is AGPL-3.0: anyone we let use our changed version over a network (clients on the
 * portal included) must be offered its source. Set FORK_SOURCE_URL in config.php to an
 * http(s) address that serves it; the agent and portal footers then link to it.
 */

/** FORK_SOURCE_URL when it is set to an http(s) address, else ''. */
function forkSourceUrl(): string
{
    if (!defined('FORK_SOURCE_URL')) {
        return '';
    }
    $url = trim((string) constant('FORK_SOURCE_URL'));
    return preg_match('#^https?://[^\s]+$#i', $url) ? $url : '';
}

/** The footer's "Source" link, escaped - '' when there is no source address. */
function forkSourceLinkHtml(): string
{
    $url = forkSourceUrl();
    if ($url === '') {
        return '';
    }
    return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">Source</a>';
}
