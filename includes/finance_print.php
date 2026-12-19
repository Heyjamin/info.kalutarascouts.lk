<?php
/**
 * Branded finance print / PDF document shell (invoices, vouchers, reports).
 */

require_once __DIR__ . '/brand.php';

/**
 * @param array{
 *   title?:string,
 *   doc_title?:string,
 *   doc_code?:string,
 *   issued?:string,
 *   subtitle?:string,
 *   badge?:string,
 *   void?:bool,
 *   footer_note?:string,
 *   close_href?:string
 * } $opts
 */
function finance_print_start(array $opts = []): void
{
    $title = trim((string) ($opts['title'] ?? 'Finance document'));
    $docTitle = trim((string) ($opts['doc_title'] ?? $title));
    $docCode = trim((string) ($opts['doc_code'] ?? ''));
    $issued = trim((string) ($opts['issued'] ?? date('d M Y')));
    $subtitle = trim((string) ($opts['subtitle'] ?? ''));
    $badge = trim((string) ($opts['badge'] ?? ''));
    $isVoid = !empty($opts['void']);
    $closeHref = trim((string) ($opts['close_href'] ?? 'Finance.php'));
    $cssHref = portal_url('css/finance-print.css') . '?v=' . rawurlencode(portal_asset_version('/css/finance-print.css'));
    $cssFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'finance-print.css';
    $cssInline = is_readable($cssFile) ? (string) file_get_contents($cssFile) : '';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists('portal_analytics_tags')) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($title); ?></title>
    <?php brand_favicon_tags(); ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap">
    <link rel="stylesheet" href="<?php echo h($cssHref); ?>">
    <link rel="stylesheet" href="../css/finance-print.css?v=<?php echo h(portal_asset_version('/css/finance-print.css')); ?>">
    <?php if ($cssInline !== ''): ?>
    <style id="finance-print-inline"><?php echo $cssInline; ?></style>
    <?php endif; ?>
</head>
<body>
<div class="fp-toolbar no-print">
    <div class="fp-toolbar-copy">
        <strong><?php echo h($docTitle); ?></strong>
        <span><?php echo h($docCode !== '' ? $docCode . ' · ' : ''); ?>Print or save as PDF</span>
    </div>
    <div class="fp-toolbar-actions">
        <button type="button" class="fp-btn fp-btn-primary" onclick="window.print()">Print / Save as PDF</button>
        <?php if ($closeHref !== ''): ?>
            <a class="fp-btn" href="<?php echo h($closeHref); ?>">Close</a>
        <?php endif; ?>
    </div>
</div>
<div class="fp-sheet">
<article class="finance-doc">
    <?php
    render_scout_report_brand_header([
        'issued' => $issued,
        'doc_title' => $docTitle,
        'doc_code' => $docCode !== '' ? $docCode : $subtitle,
    ]);
    if ($badge !== '' || $isVoid):
        $badgeText = $isVoid ? ($badge !== '' ? $badge . ' · VOID' : 'VOID') : $badge;
        ?>
        <div class="fp-doc-badge<?php echo $isVoid ? ' is-void' : ''; ?>"><?php echo h($badgeText); ?></div>
    <?php endif; ?>
    <div class="finance-doc-body">
    <?php
}

function finance_print_end(string $footerNote = ''): void
{
    $note = trim($footerNote);
    if ($note === '') {
        $note = 'Official district finance record · For authorised Scout use only';
    }
    ?>
    </div>
    <?php render_scout_report_brand_footer($note); ?>
</article>
</div>
</body>
</html>
    <?php
}

/** District bank details strip for receipts / vouchers. */
function finance_print_bank_strip(mysqli $conn, string $intro = ''): void
{
    if (function_exists('finance_bank_accounts')) {
        $stripAccounts = array_merge(finance_bank_accounts($conn, 'district', true), finance_bank_accounts($conn, 'shop', true));
        if ($stripAccounts) {
            $intro = trim($intro);
            ?>
            <div class="fp-bank">
                <?php if ($intro !== ''): ?><div><?php echo h($intro); ?></div><?php endif; ?>
                <?php foreach ($stripAccounts as $strip): ?>
                    <div><strong><?php echo h((($strip['scope'] ?? '') === 'shop' ? 'Shop · ' : '') . finance_bank_label($strip)); ?></strong>
                    <?php if ((int) ($strip['is_primary'] ?? 0) === 1): ?> · primary<?php endif; ?>
                    <?php if (trim((string) ($strip['branch_name'] ?? '')) !== ''): ?> · <?php echo h((string) $strip['branch_name']); ?><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
            return;
        }
    }
    $name = finance_setting($conn, 'finance_bank_account_name', brand_org_name());
    $bank = finance_setting($conn, 'finance_bank_name', '');
    $branch = finance_setting($conn, 'finance_bank_branch', '');
    $acc = finance_setting($conn, 'finance_bank_account_no', '');
    $intro = trim($intro);
    $bits = array_filter([$bank, $branch !== '' ? 'Branch: ' . $branch : '', $acc !== '' ? 'A/C ' . $acc : '']);
    if ($intro === '' && !$bits && ($name === '' || $name === brand_org_name())) {
        return;
    }
    ?>
    <div class="fp-bank">
        <?php if ($intro !== ''): ?><div><?php echo h($intro); ?></div><?php endif; ?>
        <?php if ($name !== ''): ?>
            <strong><?php echo h($name); ?></strong>
        <?php endif; ?>
        <?php if ($bits): ?>
            <div><?php echo h(implode(' · ', $bits)); ?></div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * @param list<array{label:string,name?:string,detail?:string,wide?:bool}> $boxes
 */
function finance_print_signatures(array $boxes): void
{
    if (!$boxes) {
        return;
    }
    echo '<div class="fp-sign">';
    foreach ($boxes as $box) {
        $label = trim((string) ($box['label'] ?? ''));
        $name = trim((string) ($box['name'] ?? ''));
        $detail = trim((string) ($box['detail'] ?? ''));
        $wide = !empty($box['wide']);
        echo '<div class="fp-sign-box' . ($wide ? ' is-wide' : '') . '">';
        echo '<strong>' . h($label !== '' ? $label : 'Signature') . '</strong>';
        echo '<div class="fp-sign-space" aria-hidden="true"></div>';
        echo '<span>' . h($name !== '' ? $name : '________________') . '</span>';
        if ($detail !== '') {
            echo '<span>' . h($detail) . '</span>';
        }
        echo '</div>';
    }
    echo '</div>';
}

function finance_print_fmt_date(string $ymd, bool $withTime = false): string
{
    $ymd = trim($ymd);
    if ($ymd === '' || $ymd === '0000-00-00' || str_starts_with($ymd, '0000-00-00')) {
        return '—';
    }
    $ts = strtotime($ymd);
    if (!$ts) {
        return $ymd;
    }
    if ($withTime && preg_match('/\d{1,2}:\d{2}/', $ymd)) {
        return date('d M Y H:i', $ts);
    }
    return date('d M Y', $ts);
}
