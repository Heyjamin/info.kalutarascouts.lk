<?php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/portal_assets.php';

require_staff();

$displayName = h(($_SESSION['full_name'] ?? '') !== '' ? $_SESSION['full_name'] : ($_SESSION['username'] ?? 'Staff'));
$role = app_role();
$canWrite = role_can_write($role);

$stats = [
    'total' => 0,
    'active' => 0,
    'inactive' => 0,
    'male' => 0,
    'female' => 0,
    'awards' => 0,
    'profs' => 0,
    'with_pin' => 0,
    'no_pin' => 0,
    'joined_year' => 0,
    'groups' => 0,
];

$r = @$conn->query('SELECT COUNT(*) c FROM scout');
if ($r) { $stats['total'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1");
if ($r) { $stats['active'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$stats['inactive'] = max(0, $stats['total'] - $stats['active']);

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND sc_Gender = 'Male'");
if ($r) { $stats['male'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND sc_Gender = 'Female'");
if ($r) { $stats['female'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query('SELECT COUNT(*) c FROM scoutaward');
if ($r) { $stats['awards'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query('SELECT COUNT(*) c FROM scoutprof');
if ($r) { $stats['profs'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE access_pin IS NOT NULL AND access_pin <> ''");
if ($r) { $stats['with_pin'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND (access_pin IS NULL OR access_pin = '')");
if ($r) { $stats['no_pin'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$year = (int) date('Y');
$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE YEAR(sc_JoinDate) = {$year}");
if ($r) { $stats['joined_year'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn_wdb->query('SELECT COUNT(*) c FROM scout_groups WHERE is_active = 1');
if ($r) { $stats['groups'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$bySection = [];
$r = @$conn->query("SELECT COALESCE(NULLIF(TRIM(sc_Section),''),'(unset)') s, COUNT(*) c
                    FROM scout
                    WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1
                    GROUP BY s ORDER BY c DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $bySection[] = $row;
    }
    $r->free();
}
$sectionMax = 0;
foreach ($bySection as $row) {
    $sectionMax = max($sectionMax, (int) $row['c']);
}

$byStatus = [];
$r = @$conn->query("SELECT COALESCE(membership_status,'active') s, COUNT(*) c FROM scout GROUP BY s ORDER BY c DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $byStatus[] = $row;
    }
    $r->free();
}

$topAwards = [];
$r = @$conn->query("SELECT sca_Name n, COUNT(*) c FROM scoutaward GROUP BY sca_Name ORDER BY c DESC LIMIT 6");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $topAwards[] = $row;
    }
    $r->free();
}

$recent = [];
$r = @$conn->query("SELECT sc_RegNo, sc_firstName, sc_lastName, sc_Section, sc_Group, sc_JoinDate
                    FROM scout
                    ORDER BY COALESCE(sc_JoinDate, '1900-01-01') DESC, sc_Id DESC
                    LIMIT 8");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $recent[] = $row;
    }
    $r->free();
}

$nowLabel = date('l, d M Y · H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard · <?php echo h(brand_product_name()); ?></title>
    <?php portal_styles(''); ?>
</head>
<body class="is-staff">
<?php include 'components/HeaderNav.php'; ?>

<div class="dash-head">
    <div>
        <p class="ks-brand" style="margin:0 0 0.25rem;">District overview</p>
        <h1 style="margin:0;font-size:1.55rem;">Membership dashboard</h1>
        <p class="lede" style="margin:0.35rem 0 0;">Welcome, <?php echo $displayName; ?>. Live youth membership figures for Kalutara District.</p>
    </div>
    <div class="dash-head-meta">
        <span class="dash-clock"><?php echo h($nowLabel); ?> (Asia/Colombo)</span>
        <?php if ($canWrite): ?>
            <a class="btn btn-warning btn-sm" href="pages/CreateScout.php">Register scout</a>
        <?php endif; ?>
        <a class="btn btn-secondary btn-sm" href="pages/Scout.php">All records</a>
    </div>
</div>

<div class="ks-stats dash-stats">
    <div class="ks-stat"><strong><?php echo $stats['total']; ?></strong><span>Total scouts</span></div>
    <div class="ks-stat is-accent"><strong><?php echo $stats['active']; ?></strong><span>Active</span></div>
    <div class="ks-stat"><strong><?php echo $stats['inactive']; ?></strong><span>Inactive / archived</span></div>
    <div class="ks-stat"><strong><?php echo $stats['groups']; ?></strong><span>Active scout groups</span></div>
    <div class="ks-stat"><strong><?php echo $stats['male']; ?></strong><span>Active male</span></div>
    <div class="ks-stat"><strong><?php echo $stats['female']; ?></strong><span>Active female</span></div>
    <div class="ks-stat"><strong><?php echo $stats['awards']; ?></strong><span>Awards recorded</span></div>
    <div class="ks-stat"><strong><?php echo $stats['profs']; ?></strong><span>Proficiencies</span></div>
    <div class="ks-stat"><strong><?php echo $stats['with_pin']; ?></strong><span>PINs issued</span></div>
    <div class="ks-stat <?php echo $stats['no_pin'] > 0 ? 'is-warn' : ''; ?>"><strong><?php echo $stats['no_pin']; ?></strong><span>Active without PIN</span></div>
    <div class="ks-stat"><strong><?php echo $stats['joined_year']; ?></strong><span>Joined in <?php echo $year; ?></span></div>
</div>

<div class="dash-grid">
    <section class="ks-sheet">
        <div class="ks-page-head" style="margin-bottom:0.85rem;">
            <h2 style="font-size:1.05rem;margin:0;">Active by section</h2>
        </div>
        <?php if (!$bySection): ?>
            <p class="text-muted mb-0">No active scouts yet.</p>
        <?php else: ?>
            <ul class="dash-bars">
                <?php foreach ($bySection as $row):
                    $c = (int) $row['c'];
                    $pct = $sectionMax > 0 ? round(($c / $sectionMax) * 100) : 0;
                ?>
                    <li>
                        <div class="dash-bar-label">
                            <span><?php echo h($row['s']); ?></span>
                            <strong><?php echo $c; ?></strong>
                        </div>
                        <div class="dash-bar-track"><span style="width:<?php echo $pct; ?>%;"></span></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="ks-sheet">
        <div class="ks-page-head" style="margin-bottom:0.85rem;">
            <h2 style="font-size:1.05rem;margin:0;">Membership status</h2>
        </div>
        <?php if (!$byStatus): ?>
            <p class="text-muted mb-0">No data.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Status</th><th>Count</th><th>Share</th></tr></thead>
                    <tbody>
                    <?php foreach ($byStatus as $row):
                        $c = (int) $row['c'];
                        $share = $stats['total'] > 0 ? round(($c / $stats['total']) * 100) : 0;
                    ?>
                        <tr>
                            <td style="text-transform:capitalize;"><?php echo h($row['s']); ?></td>
                            <td><strong><?php echo $c; ?></strong></td>
                            <td><?php echo $share; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="ks-sheet">
        <div class="ks-page-head" style="margin-bottom:0.85rem;">
            <h2 style="font-size:1.05rem;margin:0;">Top awards</h2>
        </div>
        <?php if (!$topAwards): ?>
            <p class="text-muted mb-0">No awards recorded yet.</p>
        <?php else: ?>
            <ol class="dash-list mb-0">
                <?php foreach ($topAwards as $row): ?>
                    <li>
                        <span><?php echo h($row['n']); ?></span>
                        <strong><?php echo (int) $row['c']; ?></strong>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<section class="ks-sheet">
    <div class="ks-page-head">
        <div>
            <h2 style="font-size:1.05rem;margin:0;">Recent registrations</h2>
            <p class="lede" style="margin:0.2rem 0 0;">Latest join dates in the youth register.</p>
        </div>
        <a class="btn btn-secondary btn-sm" href="pages/Scout.php">View all</a>
    </div>
    <div class="table-responsive">
        <table class="table table-striped mb-0">
            <thead>
            <tr>
                <th>Reg. No</th>
                <th>Name</th>
                <th>Section</th>
                <th>Group</th>
                <th>Joined</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$recent): ?>
                <tr><td colspan="6" class="text-muted text-center py-3">No scouts found.</td></tr>
            <?php endif; ?>
            <?php foreach ($recent as $row): ?>
                <tr>
                    <td><?php echo h($row['sc_RegNo']); ?></td>
                    <td><?php echo h(trim($row['sc_firstName'] . ' ' . $row['sc_lastName'])); ?></td>
                    <td><?php echo h($row['sc_Section'] ?? ''); ?></td>
                    <td><?php echo h($row['sc_Group'] ?? ''); ?></td>
                    <td><?php echo h(fmt_date($row['sc_JoinDate'] ?? '')); ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="pages/ScoutReport.php?reg=<?php echo urlencode($row['sc_RegNo']); ?>">Report</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php include 'components/Footer.php'; ?>
<?php portal_scripts(''); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
