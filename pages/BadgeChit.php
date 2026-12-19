<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$isScout = ($_SESSION['auth_type'] ?? '') === 'scout';
if ($isScout) {
    require_scout();
} else {
    require_staff();
}

$kind = request_enum('kind', ['award', 'proficiency'], '', 'GET');
$id = request_int('id', 0, 'GET');
$chit = ($kind !== '' && $id > 0) ? badge_chit_load($conn, $kind, $id) : null;
if (!$chit || !badge_chit_can_open($conn, (string) $chit['reg'])) {
    if ($isScout) {
        header('Location: MyProfile.php');
    } else {
        access_deny();
    }
    exit();
}

$show = static function (string $value): string {
    $value = trim($value);
    return $value !== '' ? $value : '—';
};
$badgeSection = (string) $chit['badge_section'];
$scoutSection = (string) $chit['section'];
$sectionLine = $scoutSection !== '' ? $scoutSection : $badgeSection;
$noun = $chit['kind'] === 'award' ? 'progress award' : 'proficiency badge';
$secretaryName = (string) $chit['secretary_name'];
$certName = $secretaryName !== '' ? $secretaryName : 'the Badge Secretary';
$cert = 'I, ' . $certName . ', Badge Secretary of the ' . brand_org_name()
    . ', certify that the ' . $noun . ' “' . $chit['badge_name'] . '” is awarded to '
    . $chit['scout_name'] . ' (' . $chit['reg'] . ') of ' . $show((string) $chit['group'])
    . '. The date of the award is ' . ($show(fmt_date((string) $chit['awarded_on'])))
    . '. This chit is issued so the Scout may print it and paste it in the log book, and may use it as a proof document to buy this ' . $noun . ' from the Scout Shop.';
$back = $isScout ? 'MyProfile.php' : ('ScoutReport.php?reg=' . rawurlencode((string) $chit['reg']));
$pageTitle = 'Badge chit ' . $chit['badge_name'] . ' ' . $chit['reg'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($pageTitle); ?></title>
    <?php portal_styles('../'); ?>
    <style>
        body.chit-page { margin: 0; background: #efeaf4; }
        .chit-bar { max-width: 148mm; margin: 1rem auto 0; display: flex; gap: 0.5rem; }
        .chit-sheet {
            width: 148mm;
            min-height: 210mm;
            margin: 0.75rem auto 1.5rem;
            background: #fff;
            color: #1c1430;
            box-shadow: 0 10px 28px rgba(63, 28, 99, 0.12);
            padding: 7mm 8mm 6mm;
            box-sizing: border-box;
        }
        .chit-head, .chit-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .chit-brand { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .chit-brand img { width: 42px; height: 42px; object-fit: contain; }
        .chit-national, .chit-district, .chit-doc span, .chit-foot span { margin: 0; line-height: 1.25; }
        .chit-national { font-size: 8.5px; letter-spacing: 0.04em; text-transform: uppercase; color: #5b2c8a; font-weight: 700; }
        .chit-district { font-size: 12px; font-weight: 700; }
        .chit-doc { text-align: right; }
        .chit-doc strong { display: block; font-size: 13px; color: #5b2c8a; }
        .chit-doc span, .chit-foot span { font-size: 8.5px; color: #5c5470; }
        .chit-rule { height: 3px; margin: 6px 0 8px; background: linear-gradient(90deg, #5b2c8a, #f5c518); }
        .chit-hero { display: grid; grid-template-columns: 28mm 1fr; gap: 8px; align-items: center; margin-bottom: 8px; }
        .chit-badge {
            width: 28mm; height: 28mm; display: flex; align-items: center; justify-content: center;
            border: 1px solid #e4dced; border-radius: 8px; background: #faf8fc;
        }
        .chit-badge img { max-width: 24mm; max-height: 24mm; object-fit: contain; }
        .chit-kind { margin: 0; font-size: 9px; letter-spacing: 0.06em; text-transform: uppercase; color: #5b2c8a; font-weight: 700; }
        .chit-hero h1 { margin: 1px 0 2px; font-size: 16px; line-height: 1.15; }
        .chit-hero p { margin: 0; font-size: 10px; }
        .chit-facts { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 10px; margin: 0 0 8px; }
        .chit-facts div { min-width: 0; }
        .chit-span { grid-column: 1 / -1; }
        .chit-facts span { display: block; font-size: 8px; letter-spacing: 0.04em; text-transform: uppercase; color: #6b6478; }
        .chit-facts strong { display: block; font-size: 10.5px; font-weight: 700; }
        .chit-block { border: 1px solid #e4dced; border-radius: 8px; padding: 6px 8px; margin-bottom: 6px; }
        .chit-block h2 { margin: 0 0 3px; font-size: 10px; letter-spacing: 0.04em; text-transform: uppercase; color: #5b2c8a; }
        .chit-block p { margin: 0; font-size: 10px; line-height: 1.35; }
        .chit-sign-row { display: flex; justify-content: space-between; gap: 10px; margin-top: 6px; }
        .chit-sign { width: 46%; }
        .chit-sign img { display: block; max-width: 100%; max-height: 16mm; object-fit: contain; background: #fff; }
        .chit-line { height: 16mm; border-bottom: 1px solid #1c1430; }
        .chit-sign strong, .chit-sign em { display: block; font-size: 10px; font-style: normal; }
        .chit-sign em { color: #5c5470; font-size: 8.5px; }
        .chit-foot { margin-top: 4px; padding-top: 4px; border-top: 1px solid #e4dced; }
        @page { size: A5 portrait; margin: 6mm; }
        @media print {
            body.chit-page { background: #fff !important; }
            .chit-bar { display: none !important; }
            .chit-sheet { width: auto; min-height: 0; margin: 0; box-shadow: none; padding: 0; }
        }
    </style>
</head>
<body class="chit-page">
    <div class="chit-bar no-print">
        <button class="btn btn-primary" type="button" onclick="window.print()">Print / Save as PDF</button>
        <a class="btn btn-secondary" href="<?php echo h($back); ?>">Back</a>
    </div>
    <article class="chit-sheet">
        <header class="chit-head">
            <div class="chit-brand">
                <?php if ($chit['emblem'] !== ''): ?><img src="<?php echo h($chit['emblem']); ?>" alt=""><?php endif; ?>
                <div>
                    <p class="chit-national"><?php echo h(brand_national_line()); ?></p>
                    <p class="chit-district"><?php echo h(brand_org_name()); ?></p>
                </div>
            </div>
            <div class="chit-doc">
                <strong>Badge chit</strong>
                <span>For the Scout log book</span>
            </div>
        </header>
        <div class="chit-rule" aria-hidden="true"></div>
        <div class="chit-hero">
            <div class="chit-badge">
                <?php if ($chit['badge_image'] !== ''): ?>
                    <img src="<?php echo h($chit['badge_image']); ?>" alt="<?php echo h($chit['badge_name']); ?>">
                <?php else: ?>
                    <span>No image</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="chit-kind"><?php echo h($chit['kind_label']); ?></p>
                <h1><?php echo h($chit['badge_name']); ?></h1>
                <?php if ($chit['kind'] === 'proficiency'):
                    $profMeta = [];
                    if ((string) $chit['badge_no'] !== '') {
                        $profMeta[] = 'No.: ' . $chit['badge_no'];
                    }
                    if ((string) $chit['badge_group'] !== '') {
                        $profMeta[] = 'Group: ' . $chit['badge_group'];
                    }
                    $profSection = $badgeSection !== '' ? $badgeSection : $sectionLine;
                    if ($profSection !== '') {
                        $profMeta[] = 'Section: ' . $profSection;
                    }
                    ?>
                    <p><?php echo h($profMeta ? implode('  .  ', $profMeta) : 'Section ' . $show($sectionLine)); ?></p>
                <?php else: ?>
                    <p>Section <?php echo h($show($sectionLine)); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="chit-facts">
            <div><span>Scout reg. no.</span><strong><?php echo h($chit['reg']); ?></strong></div>
            <div><span>Name</span><strong><?php echo h($show((string) $chit['scout_name'])); ?></strong></div>
            <div><span>Group</span><strong><?php echo h($show((string) $chit['group'])); ?></strong></div>
            <div><span>Section</span><strong><?php echo h($show($sectionLine)); ?></strong></div>
            <div><span>Date of birth</span><strong><?php echo h($show(fmt_date((string) $chit['dob']))); ?></strong></div>
            <div><span>Date awarded</span><strong><?php echo h($show(fmt_date((string) $chit['awarded_on']))); ?></strong></div>
            <div><span>Age on awarded date</span><strong><?php echo h($show((string) $chit['age'])); ?></strong></div>
            <div><span>Latest award</span><strong><?php echo h($show((string) $chit['latest_award'])); ?></strong></div>
            <div class="chit-span"><span>Latest award date</span><strong><?php echo h($show(fmt_date((string) $chit['latest_award_date']))); ?></strong></div>
        </div>
        <section class="chit-block">
            <h2>Badge examiner</h2>
            <p><?php echo h($show((string) $chit['examiner_name'])); ?><?php if ($chit['examiner_position'] !== ''): ?> · <?php echo h($chit['examiner_position']); ?><?php endif; ?></p>
            <p><?php if ($chit['examiner_warrant'] !== ''): ?>Warrant <?php echo h($chit['examiner_warrant']); ?><?php endif; ?><?php if ($chit['examiner_group'] !== ''): ?><?php echo $chit['examiner_warrant'] !== '' ? ' · ' : ''; ?><?php echo h($chit['examiner_group']); ?><?php endif; ?></p>
            <div class="chit-sign">
                <?php if ($chit['examiner_signature'] !== ''): ?>
                    <img src="<?php echo h($chit['examiner_signature']); ?>" alt="Examiner signature">
                <?php else: ?>
                    <div class="chit-line"></div>
                <?php endif; ?>
                <strong><?php echo h($show((string) $chit['examiner_name'])); ?></strong>
                <em>Badge examiner</em>
            </div>
        </section>
        <section class="chit-block">
            <h2>Badge Secretary certification</h2>
            <p><?php echo h($cert); ?></p>
            <div class="chit-sign-row">
                <div class="chit-sign">
                    <?php if ($chit['secretary_signature'] !== ''): ?>
                        <img src="<?php echo h($chit['secretary_signature']); ?>" alt="Badge Secretary signature">
                    <?php else: ?>
                        <div class="chit-line"></div>
                    <?php endif; ?>
                    <strong><?php echo h($show($secretaryName)); ?></strong>
                    <em>Badge Secretary</em>
                </div>
            </div>
        </section>
        <footer class="chit-foot">
            <span><?php echo h(brand_org_name()); ?></span>
            <span>Paste this chit in the Scout log book</span>
        </footer>
    </article>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
    $conn_wdb->close();
}
