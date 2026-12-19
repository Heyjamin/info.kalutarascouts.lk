<?php
/**
 * Lucide icon helper for the portal UI.
 * Renders <i data-lucide="...">; portal_scripts() calls lucide.createIcons().
 */
function ks_icon(string $name, string $class = 'ks-icon', int $size = 18): string
{
    $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name)) ?? '';
    if ($name === '') {
        return '';
    }
    // Lucide 0.469 still ships this glyph as "filter". "funnel" was added later.
    if ($name === 'funnel') {
        $name = 'filter';
    }
    $class = trim($class) !== '' ? $class : 'ks-icon';
    $size = max(12, min(48, $size));
    return '<i data-lucide="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"'
        . ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"'
        . ' width="' . $size . '" height="' . $size . '"'
        . ' aria-hidden="true"></i>';
}

/** Nav icon (sidebar). */
function ks_nav_icon(string $name): string
{
    $map = [
        'dashboard' => 'layout-dashboard',
        'scouts' => 'users',
        'register' => 'user-plus',
        'award' => 'award',
        'badge' => 'sparkles',
        'assign' => 'badge-check',
        'examiner' => 'user-cog',
        'events' => 'calendar-days',
        'report' => 'file-text',
        'integrity' => 'shield-check',
        'external' => 'external-link',
        'finance' => 'wallet',
        'bell' => 'bell',
        'menu' => 'menu',
        'close' => 'x',
    ];
    return ks_icon($map[$name] ?? $name, 'nav-ico ks-icon', 18);
}

/** Finance hub / KPI icons. */
function ks_fin_icon(string $name): string
{
    $map = [
        'cash' => 'banknote',
        'bank' => 'landmark',
        'nhq' => 'building-2',
        'headroom' => 'shield',
        'invoice' => 'receipt',
        'csv' => 'file-spreadsheet',
        'deposit' => 'arrow-down-to-line',
        'unpaid' => 'circle-alert',
        'withdraw' => 'arrow-up-from-line',
        'recon' => 'list-checks',
        'status' => 'chart-column',
        'annual' => 'file-bar-chart',
        'fees' => 'circle-dollar-sign',
        'collection' => 'calendar-check',
        'officers' => 'users-round',
        'settings' => 'settings',
        'warn' => 'triangle-alert',
        'credit' => 'hand-coins',
    ];
    return ks_icon($map[$name] ?? $name, 'ks-icon ks-fin-icon', 20);
}
