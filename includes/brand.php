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

function brand_national_line(): string
{
    return 'Sri Lanka Scout Association';
}

function brand_district_line(): string
{
    return brand_org_name();
}

/**
 * Official Scout Profile Report letterhead (screen + print/PDF).
 * @param array{issued?:string,doc_title?:string,doc_code?:string} $opts
 */
function render_scout_report_brand_header(array $opts = []): void
{
    $issued = trim((string) ($opts['issued'] ?? date('d M Y')));
    $docTitle = trim((string) ($opts['doc_title'] ?? 'Scout Profile Report'));
    $docCode = trim((string) ($opts['doc_code'] ?? ''));
    ?>
    <header class="report-official-header">
        <div class="report-official-top">
            <div class="report-official-brand">
                <img class="report-official-emblem" src="<?php echo h(brand_logo_url('192')); ?>" alt="<?php echo h(brand_org_name()); ?>">
                <div class="report-official-titles">
                    <p class="report-official-national"><?php echo h(brand_national_line()); ?></p>
                    <p class="report-official-district"><?php echo h(brand_district_line()); ?></p>
                    <p class="report-official-product"><?php echo h(brand_product_name()); ?></p>
                </div>
            </div>
            <div class="report-official-meta">
                <strong><?php echo h($docTitle); ?></strong>
                <span>Issued <?php echo h($issued); ?></span>
                <?php if ($docCode !== ''): ?><span><?php echo h($docCode); ?></span><?php endif; ?>
            </div>
        </div>
        <div class="report-official-rule" aria-hidden="true"></div>
    </header>
    <?php
}

/**
 * Scout group logo + scarf strip from Warrant DB scout_groups.
 * @param array{name?:string,school?:string,reg?:string,logo_path?:string,scarf_path?:string}|null $group
 */
function render_scout_group_brand_strip(?array $group): void
{
    if (!$group) {
        return;
    }
    $name = trim((string) ($group['name'] ?? ''));
    $school = trim((string) ($group['school'] ?? ''));
    $reg = trim((string) ($group['reg'] ?? ''));
    $logoPath = trim((string) ($group['logo_path'] ?? ''));
    $scarfPath = trim((string) ($group['scarf_path'] ?? ''));
    $logoUrl = ($logoPath !== '' && function_exists('wdb_group_media_url')) ? wdb_group_media_url($logoPath) : '';
    $scarfUrl = ($scarfPath !== '' && function_exists('wdb_group_media_url')) ? wdb_group_media_url($scarfPath) : '';
    if ($name === '' && $logoUrl === '' && $scarfUrl === '') {
        return;
    }
    ?>
    <section class="report-group-strip">
        <div class="report-group-media">
            <?php if ($logoUrl !== ''): ?>
                <figure class="report-group-thumb">
                    <img src="<?php echo h($logoUrl); ?>" alt="<?php echo h($name !== '' ? $name . ' logo' : 'Group logo'); ?>">
                    <figcaption>Group logo</figcaption>
                </figure>
            <?php endif; ?>
            <?php if ($scarfUrl !== ''): ?>
                <figure class="report-group-thumb">
                    <img src="<?php echo h($scarfUrl); ?>" alt="<?php echo h($name !== '' ? $name . ' scarf' : 'Group scarf'); ?>">
                    <figcaption>Group scarf</figcaption>
                </figure>
            <?php endif; ?>
        </div>
        <div class="report-group-copy">
            <span class="report-group-label">Scout group</span>
            <strong><?php echo h($name !== '' ? $name : '—'); ?></strong>
            <?php if ($school !== ''): ?><span><?php echo h($school); ?></span><?php endif; ?>
            <?php if ($reg !== ''): ?><span>Group reg. <?php echo h($reg); ?></span><?php endif; ?>
        </div>
    </section>
    <?php
}

/** Official footer for Scout Profile Report print/PDF. */
function render_scout_report_brand_footer(string $note = ''): void
{
    $note = trim($note);
    if ($note === '') {
        $note = 'Official youth membership record · For authorised Scout use only';
    }
    ?>
    <footer class="report-official-footer">
        <div class="report-official-rule" aria-hidden="true"></div>
        <div class="report-official-foot-grid">
            <div>
                <strong><?php echo h(brand_district_line()); ?></strong>
                <span><?php echo h(brand_national_line()); ?></span>
            </div>
            <div class="report-official-foot-center">
                <span><?php echo h($note); ?></span>
            </div>
            <div class="report-official-foot-end">
                <span><?php echo h(brand_product_name()); ?></span>
                <span>Scout Data Portal</span>
            </div>
        </div>
    </footer>
    <?php
}
