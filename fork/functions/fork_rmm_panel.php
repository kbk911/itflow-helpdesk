<?php

/*
 * The device panel on a ticket - under each linked asset that is a PC in Tactical RMM: whether it is
 * online, who is signed in, what needs attention, Take Control, and an Actions menu that opens
 * agent/modals/fork/rmm_action.php. Rendered by two one-line hooks in agent/ticket.php (FORK_CHANGES.md).
 */

/** The ticket's Tactical devices, asked once per page - as forkTicketRmmDevices() answers. */
function forkTicketRmmDevicesCached(int $ticket_id): array
{
    static $cache = [];
    if (!array_key_exists($ticket_id, $cache)) {
        $cache[$ticket_id] = forkTicketRmmDevices($ticket_id);
    }
    return $cache[$ticket_id];
}

/** The panel for one asset on the ticket - '' when it isn't a PC in Tactical. $can_act shows the Actions menu. */
function forkTicketDevicePanelHtml(int $ticket_id, int $asset_id, bool $can_act): string
{
    $devices = forkTicketRmmDevicesCached($ticket_id)[$asset_id] ?? [];
    $html = '';
    foreach ($devices as $device) {
        $device_id = intval($device['rmm_device_id']);
        $urls = forkRemoteUrls($device, rmmDeviceUrls($device), $ticket_id);
        $user = trim((string) $device['rmm_device_logged_user']);

        $html .= '<div class="ms-4 mt-1 mb-2 small" data-fork-rmm-device="' . $device_id . '">';
        $html .= '<div class="d-flex flex-wrap align-items-center gap-1">' . rmmDeviceStatePill($device);
        if ($user !== '') {
            $html .= '<span class="text-body-secondary ms-1" title="Signed in now"><i class="fas fa-fw fa-user"></i>' . escapeHtml($user) . '</span>';
        }
        $html .= '</div>';

        foreach (rmmDeviceAttention($device) as $item) {
            $html .= '<div class="text-' . escapeHtml($item['tone']) . '"><i class="fas fa-fw ' . escapeHtml($item['icon']) . ' me-1"></i>' . escapeHtml($item['text']) . '</div>';
        }

        $buttons = '';
        if (isset($urls['control'])) {
            $buttons .= '<a class="btn btn-sm btn-outline-primary py-0" href="' . escapeHtml($urls['control']) . '" target="_blank" rel="noopener noreferrer" title="Take Control in Tactical RMM"><i class="fas fa-fw fa-desktop me-1"></i>Remote in</a>';
        }
        if ($can_act) {
            $items = '';
            foreach (forkRmmActionsFor((string) $device['rmm_device_platform']) as $action => $label) {
                $icon = ['script' => 'fa-scroll', 'reboot' => 'fa-redo-alt', 'patch_scan' => 'fa-search', 'patch_install' => 'fa-download'][$action];
                $items .= '<a class="dropdown-item ajax-modal" href="#" data-modal-url="modals/fork/rmm_action.php?ticket_id=' . $ticket_id . '&amp;device_id=' . $device_id . '&amp;action=' . $action . '">'
                    . '<i class="fas fa-fw ' . $icon . ' text-secondary me-2"></i>' . escapeHtml($label) . '</a>';
            }
            if (isset($urls['background'])) {
                $items .= '<div class="dropdown-divider"></div><a class="dropdown-item" href="' . escapeHtml($urls['background']) . '" target="_blank" rel="noopener noreferrer"><i class="fas fa-fw fa-terminal text-secondary me-2"></i>Remote Background</a>';
            }
            $buttons .= '<div class="dropdown d-inline-block"><button type="button" class="btn btn-sm btn-outline-secondary py-0 dropdown-toggle" data-bs-toggle="dropdown"><i class="fas fa-fw fa-bolt me-1"></i>Actions</button>'
                . '<div class="dropdown-menu">' . $items . '</div></div>';
        }
        if ($buttons !== '') {
            $html .= '<div class="d-flex flex-wrap gap-1 mt-1">' . $buttons . '</div>';
        }
        $html .= '</div>';
    }
    return $html;
}
