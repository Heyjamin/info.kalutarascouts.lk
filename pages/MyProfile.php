<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_scout();
$reg = (string) $_SESSION['scout_reg_no'];

$stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
$stmt->bind_param('s', $reg);
$stmt->execute();
$scout = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$scout) {
    scout_sign_out();
    header('Location: ScoutLogin.php');
    exit();
}

$awards = fetch_scout_award_records($conn, $reg);
$profs = fetch_scout_proficiency_records($conn, $reg);
$scoutEvents = fetch_scout_events($conn, $reg);
$totalNights = scout_total_camping_nights($conn, $reg);
$scoutPhotoPath = fetch_scout_photo_path($conn, $reg);
$groupId = (int) ($scout['wdb_group_id'] ?? 0);
$wdbGroup = $groupId > 0 ? fetch_wdb_group($conn_wdb, $groupId) : null;
$censusYear = function_exists('census_current_year') ? census_current_year($conn) : (int) date('Y');
$censusPaid = function_exists('census_is_scout_paid') && census_is_scout_paid($conn, (int) $scout['sc_Id'], $censusYear);
$censusHistory = function_exists('census_scout_payment_history') ? census_scout_payment_history($conn, (int) $scout['sc_Id']) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Scout Profile</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-scout">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head no-print">
        <div>
            <h2><?php echo ks_icon('user-round', 'ks-icon', 20); ?> My profile</h2>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-primary" href="ScoutAwardRequest.php"><?php echo ks_icon('badge-check', 'ks-icon', 16); ?> Request a badge</a>
            <a class="btn btn-secondary" href="MyDetails.php"><?php echo ks_icon('pen-line', 'ks-icon', 16); ?> Update my details</a>
            <button class="btn btn-secondary" onclick="window.print()"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print</button>
        </div>
    </div>
    <?php $flash = flash_pull(); render_flash($flash); ?>
    <article class="scout-report" id="scout-profile-report">
        <?php
        render_scout_report_brand_header([
            'issued' => date('d M Y'),
            'doc_title' => 'Scout Profile Report',
            'doc_code' => (string) ($scout['sc_RegNo'] ?? ''),
        ]);
        render_scout_group_brand_strip($wdbGroup);
        ?>

        <section class="report-section report-identity">
            <div class="report-identity-top">
                <div class="report-portrait">
                    <?php echo portrait_img_html($scoutPhotoPath, upper_text(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? '')), 'portrait-bust'); ?>
                </div>
                <div class="report-identity-main">
                    <h1><?php echo h_upper(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? '')); ?></h1>
                    <p class="report-identity-line">
                        <span class="report-pill"><?php echo h($scout['sc_RegNo']); ?></span>
                        <?php if (!empty($scout['sc_Section'])): ?><span class="report-pill"><?php echo h($scout['sc_Section']); ?></span><?php endif; ?>
                        <?php if (!empty($scout['sc_Group'])): ?><span class="report-pill"><?php echo h($scout['sc_Group']); ?></span><?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="report-meta">
                <?php
                $metaBits = [
                    'Date of birth' => fmt_date($scout['sc_DOB'] ?? ''),
                    'Joined' => fmt_date($scout['sc_JoinDate'] ?? ''),
                    'Highest award' => upper_text($scout['sc_highestAwd'] ?? ''),
                    'Camping nights' => (string) (int) $totalNights,
                    'Census ' . $censusYear => $censusPaid ? 'Paid' : 'Not paid',
                    'Membership year' => (string) ((int) ($scout['membership_year'] ?? 0) ?: '—'),
                ];
                foreach ($metaBits as $label => $value):
                    $show = trim((string) $value) !== '' ? (string) $value : '—';
                    $fit = in_array($label, ['Email', 'Highest award'], true) ? ' report-meta-fit' : '';
                ?>
                    <div class="<?php echo trim($fit); ?>"><span><?php echo h($label); ?></span><strong><?php echo h($show); ?></strong></div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php
        render_programme_section('Awards', $awards, (string) ($scout['sc_DOB'] ?? ''), 'No awards yet.');
        render_programme_section('Proficiency badges', $profs, (string) ($scout['sc_DOB'] ?? ''), 'No proficiency badges yet.');
        render_scout_events_section($scoutEvents, (int) $totalNights, false);
        ?>

        <?php if ($censusHistory): ?>
        <section class="report-section">
            <h2>Census payments</h2>
            <table class="table table-sm">
                <thead><tr><th>Year</th><th>Paid on</th><th class="finance-amount">Amount (LKR)</th></tr></thead>
                <tbody>
                <?php foreach ($censusHistory as $cp): ?>
                    <tr>
                        <td><?php echo (int) $cp['census_year']; ?></td>
                        <td><?php echo h($cp['paid_date']); ?></td>
                        <td class="finance-amount"><?php echo h(function_exists('finance_lkr') ? finance_lkr($cp['fee_amount']) : ('LKR ' . number_format((float) $cp['fee_amount'], 2))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php endif; ?>

        <?php render_scout_report_brand_footer('Your personal membership record · For authorised Scout use only'); ?>
    </article>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  function fitReportMetaText() {
    document.querySelectorAll('.report-meta-fit strong').forEach(function (el) {
      el.style.fontSize = '';
      var style = window.getComputedStyle(el);
      var max = parseFloat(style.fontSize) || 14;
      var min = 7;
      var size = max;
      el.style.whiteSpace = 'nowrap';
      while (size > min && el.scrollWidth > el.clientWidth + 1) {
        size -= 0.4;
        el.style.fontSize = size + 'px';
      }
    });
  }
  fitReportMetaText();
  window.addEventListener('resize', fitReportMetaText);
  window.addEventListener('beforeprint', fitReportMetaText);
  if (window.matchMedia) {
    try {
      window.matchMedia('print').addListener(fitReportMetaText);
    } catch (e) {}
  }
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
