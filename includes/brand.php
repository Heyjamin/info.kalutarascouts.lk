<?php
/**
 * District branding from /img (favicon set = Kalutara District emblem).
 */

function brand_asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    if (function_exists('portal_url')) {
        return portal_url($path);
    }
    return $path;
}

function brand_logo_url(string $size = '192'): string
{
    $map = [
        '32' => 'img/favicon/favicon-32x32.png',
        '16' => 'img/favicon/favicon-16x16.png',
        '180' => 'img/favicon/apple-touch-icon.png',
        '192' => 'img/favicon/android-chrome-192x192.png',
        '512' => 'img/favicon/android-chrome-512x512.png',
    ];
    return brand_asset($map[$size] ?? $map['192']);
}

function brand_favicon_tags(): void
{
    $ico = htmlspecialchars(brand_asset('img/favicon/favicon.ico'), ENT_QUOTES, 'UTF-8');
    $p32 = htmlspecialchars(brand_asset('img/favicon/favicon-32x32.png'), ENT_QUOTES, 'UTF-8');
    $p16 = htmlspecialchars(brand_asset('img/favicon/favicon-16x16.png'), ENT_QUOTES, 'UTF-8');
    $apple = htmlspecialchars(brand_asset('img/favicon/apple-touch-icon.png'), ENT_QUOTES, 'UTF-8');
    $manifest = htmlspecialchars(brand_asset('img/favicon/site.webmanifest'), ENT_QUOTES, 'UTF-8');
    ?>
<link rel="icon" href="<?php echo $ico; ?>" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="<?php echo $p32; ?>">
<link rel="icon" type="image/png" sizes="16x16" href="<?php echo $p16; ?>">
<link rel="apple-touch-icon" href="<?php echo $apple; ?>">
<link rel="manifest" href="<?php echo $manifest; ?>">
<meta name="theme-color" content="#5B2C8A">
    <?php
}

function brand_org_name(): string
{
    return 'Kalutara District Scout Association';
}

function brand_product_name(): string
{
    return 'Administration Data Centre';
}

/** Inline logo + title for mast / auth */
function brand_mark_html(string $size = '192', string $title = '', string $subtitle = ''): string
{
    $title = $title !== '' ? $title : brand_product_name();
    $subtitle = $subtitle !== '' ? $subtitle : brand_org_name();
    $src = brand_logo_url($size);
    return '<span class="brand-mark">'
        . '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="" width="44" height="44">'
        . '<span class="brand-mark-text">'
        . '<strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong>'
        . '<small>' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</small>'
        . '</span></span>';
}
