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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Scout Profile</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-scout">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head no-print">
        <h2>My profile</h2>
        <button class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
    <div class="scout-report">
        <div class="brand-mark" style="color:var(--ink);">
            <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="44" height="44">
            <span class="brand-mark-text">
                <strong>Your scout record</strong>
                <small><?php echo h(brand_org_name()); ?></small>
            </span>
        </div>
        <h1><?php echo h($scout['sc_firstName'] . ' ' . $scout['sc_lastName']); ?></h1>
        <p><strong><?php echo h($scout['sc_RegNo']); ?></strong> · <?php echo h($scout['sc_Section'] ?? ''); ?> · <?php echo h($scout['sc_Group'] ?? ''); ?></p>
        <div class="report-meta">
            <div><strong>Date of birth:</strong> <?php echo h(fmt_date($scout['sc_DOB'] ?? '')); ?></div>
            <div><strong>Joined:</strong> <?php echo h(fmt_date($scout['sc_JoinDate'] ?? '')); ?></div>
            <div><strong>Highest award:</strong> <?php echo h($scout['sc_highestAwd'] ?? ''); ?></div>
            <div><strong>Camping nights:</strong> <?php echo (int) $totalNights; ?></div>
        </div>
        <?php render_scout_events_section($scoutEvents, (int) $totalNights, false); ?>
        <?php
        render_programme_section('Awards', $awards, (string) ($scout['sc_DOB'] ?? ''), 'No awards yet.');
        render_programme_section('Proficiency badges', $profs, (string) ($scout['sc_DOB'] ?? ''), 'No proficiency badges yet.');
        ?>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
