<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_scout_viewer();

$displayName = ($_SESSION['full_name'] ?? '') !== ''
    ? h_upper($_SESSION['full_name'])
    : h($_SESSION['username'] ?? 'Staff');
$role = app_role();
$canWrite = access_can_manage();
$seesAll = access_sees_all_scouts();
// Badge Secretary works from the scout records; the dashboard is for district officials and leaders.
if (access_is_badge_secretary()) {
    header('Location: pages/Scout.php');
    exit();
}
if (!access_can_view_dashboard()) {
    if (access_can_view_scouts()) {
        header('Location: pages/Scout.php');
        exit();
    }
    access_deny();
}
// Leaders see their own scout group only (all sections of the group). District level sees everything.
$sc = access_scout_scope_sql('', false);
$scIn = $seesAll ? '1=1' : "sc_RegNo IN (SELECT sc_RegNo FROM scout WHERE {$sc})";
$scInA = $seesAll ? '1=1' : "a.sc_RegNo IN (SELECT sc_RegNo FROM scout WHERE {$sc})";
$scopeLabel = access_scope_description();
$year = (int) date('Y');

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
    'award_types' => 0,
    'prof_types' => 0,
];

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE {$sc}");
if ($r) { $stats['total'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND {$sc}");
if ($r) { $stats['active'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$stats['inactive'] = max(0, $stats['total'] - $stats['active']);

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND sc_Gender = 'Male' AND {$sc}");
if ($r) { $stats['male'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND sc_Gender = 'Female' AND {$sc}");
if ($r) { $stats['female'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scoutaward WHERE {$scIn}");
if ($r) { $stats['awards'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scoutprof WHERE {$scIn}");
if ($r) { $stats['profs'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query('SELECT COUNT(*) c FROM sc_award');
if ($r) { $stats['award_types'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query('SELECT COUNT(*) c FROM sc_profeciency');
if ($r) { $stats['prof_types'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE access_pin IS NOT NULL AND access_pin <> '' AND {$sc}");
if ($r) { $stats['with_pin'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND (access_pin IS NULL OR access_pin = '') AND {$sc}");
if ($r) { $stats['no_pin'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn->query("SELECT COUNT(*) c FROM scout WHERE YEAR(sc_JoinDate) = {$year} AND {$sc}");
if ($r) { $stats['joined_year'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$r = @$conn_wdb->query('SELECT COUNT(*) c FROM scout_groups WHERE is_active = 1');
if ($r) { $stats['groups'] = (int) $r->fetch_assoc()['c']; $r->free(); }

$activeShare = $stats['total'] > 0 ? (int) round(($stats['active'] / $stats['total']) * 100) : 0;

$bySection = [];
$r = @$conn->query("SELECT COALESCE(NULLIF(TRIM(sc_Section),''),'(unset)') s, COUNT(*) c
                    FROM scout
                    WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND {$sc}
                    GROUP BY s ORDER BY c DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $bySection[] = $row;
    }
    $r->free();
}

$byStatus = [];
$r = @$conn->query("SELECT COALESCE(membership_status,'active') s, COUNT(*) c FROM scout WHERE {$sc} GROUP BY s ORDER BY c DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $byStatus[] = $row;
    }
    $r->free();
}

$byGroup = [];
$r = @$conn->query("SELECT COALESCE(NULLIF(TRIM(sc_Group),''),'(unset)') g, COUNT(*) c
                    FROM scout
                    WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1 AND {$sc}
                    GROUP BY g ORDER BY c DESC LIMIT 8");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $byGroup[] = $row;
    }
    $r->free();
}

$joinsByMonth = [];
$r = @$conn->query("SELECT DATE_FORMAT(sc_JoinDate, '%Y-%m') ym, COUNT(*) c
                    FROM scout
                    WHERE sc_JoinDate IS NOT NULL
                      AND sc_JoinDate > '0000-00-00'
                      AND sc_JoinDate >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 11 MONTH), '%Y-%m-01')
                      AND {$sc}
                    GROUP BY ym
                    ORDER BY ym");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $joinsByMonth[] = $row;
    }
    $r->free();
}
$monthLabels = [];
$monthCounts = [];
for ($i = 11; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-{$i} months"));
    $monthLabels[] = date('M Y', strtotime($key . '-01'));
    $found = 0;
    foreach ($joinsByMonth as $row) {
        if (($row['ym'] ?? '') === $key) {
            $found = (int) $row['c'];
            break;
        }
    }
    $monthCounts[] = $found;
}

$topAwards = [];
$r = @$conn->query("SELECT sca_Name n, COUNT(*) c FROM scoutaward WHERE {$scIn} GROUP BY sca_Name ORDER BY c DESC LIMIT 6");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $topAwards[] = $row;
    }
    $r->free();
}

$topProfs = [];
$r = @$conn->query("SELECT scpr_Name n, COUNT(*) c FROM scoutprof WHERE {$scIn} GROUP BY scpr_Name ORDER BY c DESC LIMIT 6");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $topProfs[] = $row;
    }
    $r->free();
}

$recent = [];
$r = @$conn->query("SELECT sc_RegNo, sc_firstName, sc_lastName, sc_Section, sc_Group, sc_JoinDate
                    FROM scout
                    WHERE {$sc}
                    ORDER BY COALESCE(sc_JoinDate, '1900-01-01') DESC, sc_Id DESC
                    LIMIT 8");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $recent[] = $row;
    }
    $r->free();
}

ensure_examiner_schema($conn);

$recentLogins = [];
$seesAllSql = $seesAll ? '1=1' : '1=0'; // staff / scout sign-in history is district-level information
$r = @$conn->query("SELECT auth_type, actor_name, full_name, created_at
                    FROM portal_login_log
                    WHERE {$seesAllSql}
                    ORDER BY created_at DESC
                    LIMIT 8");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $recentLogins[] = $row;
    }
    $r->free();
}

$recentActivities = [];
$r = @$conn->query("SELECT sc_RegNo, actor_type, actor_name, action, summary, created_at
                    FROM scout_activity_log
                    WHERE {$scIn}
                    ORDER BY created_at DESC
                    LIMIT 10");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $recentActivities[] = $row;
    }
    $r->free();
}

$calendarDate = static function ($value): ?string {
    $s = substr(trim((string) $value), 0, 10);
    if ($s === '' || $s === '0000-00-00' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null;
    }
    return $s;
};

$calendarEvents = [];
$r = @$conn->query("SELECT sc_RegNo, sc_firstName, sc_lastName, sc_JoinDate, sc_Section, sc_Group
                    FROM scout
                    WHERE sc_JoinDate IS NOT NULL AND sc_JoinDate > '0000-00-00' AND {$sc}
                    ORDER BY sc_JoinDate DESC
                    LIMIT 2500");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $date = $calendarDate($row['sc_JoinDate'] ?? '');
        if ($date === null) {
            continue;
        }
        $calendarEvents[] = [
            'date' => $date,
            'type' => 'join',
            'label' => upper_text(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? '')),
            'meta' => trim(($row['sc_RegNo'] ?? '') . ' · ' . ($row['sc_Section'] ?? '') . ' · ' . ($row['sc_Group'] ?? ''), ' ·'),
        ];
    }
    $r->free();
}
$awardExamCol = column_exists($conn, 'scoutaward', 'examiner_name') ? ', a.examiner_name' : '';
$r = @$conn->query("SELECT a.sc_RegNo, a.sca_Name, a.CompleteDate{$awardExamCol},
                           s.sc_firstName, s.sc_lastName
                    FROM scoutaward a
                    LEFT JOIN scout s ON s.sc_RegNo = a.sc_RegNo
                    WHERE a.CompleteDate IS NOT NULL AND a.CompleteDate > '0000-00-00' AND {$scInA}
                    ORDER BY a.CompleteDate DESC
                    LIMIT 2500");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $date = $calendarDate($row['CompleteDate'] ?? '');
        if ($date === null) {
            continue;
        }
        $who = upper_text(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? ''));
        $calendarEvents[] = [
            'date' => $date,
            'type' => 'award',
            'label' => upper_text($row['sca_Name'] ?? 'Award'),
            'meta' => trim(($who !== '' ? $who . ' · ' : '') . ($row['sc_RegNo'] ?? '') . (!empty($row['examiner_name']) ? ' · ' . upper_text($row['examiner_name']) : ''), ' ·'),
        ];
    }
    $r->free();
}
$profExamCol = column_exists($conn, 'scoutprof', 'examiner_name') ? ', a.examiner_name' : '';
$r = @$conn->query("SELECT a.sc_RegNo, a.scpr_Name, a.CompleteDate{$profExamCol},
                           s.sc_firstName, s.sc_lastName
                    FROM scoutprof a
                    LEFT JOIN scout s ON s.sc_RegNo = a.sc_RegNo
                    WHERE a.CompleteDate IS NOT NULL AND a.CompleteDate > '0000-00-00' AND {$scInA}
                    ORDER BY a.CompleteDate DESC
                    LIMIT 2500");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $date = $calendarDate($row['CompleteDate'] ?? '');
        if ($date === null) {
            continue;
        }
        $who = upper_text(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? ''));
        $calendarEvents[] = [
            'date' => $date,
            'type' => 'prof',
            'label' => upper_text($row['scpr_Name'] ?? 'Badge'),
            'meta' => trim(($who !== '' ? $who . ' · ' : '') . ($row['sc_RegNo'] ?? '') . (!empty($row['examiner_name']) ? ' · ' . upper_text($row['examiner_name']) : ''), ' ·'),
        ];
    }
    $r->free();
}

$alerts = [];
if ($stats['no_pin'] > 0) {
    $alerts[] = [
        'tone' => 'warn',
        'title' => $stats['no_pin'] . ' active scout' . ($stats['no_pin'] === 1 ? '' : 's') . ' without access PIN',
        'href' => 'pages/Scout.php?status=active',
        'action' => 'Open records',
    ];
}
if ($stats['joined_year'] > 0) {
    $alerts[] = [
        'tone' => 'info',
        'title' => $stats['joined_year'] . ' registration' . ($stats['joined_year'] === 1 ? '' : 's') . ' in ' . $year,
        'href' => 'pages/Scout.php?status=all',
        'action' => 'Review',
    ];
}
if ($stats['inactive'] > 0) {
    $alerts[] = [
        'tone' => 'muted',
        'title' => $stats['inactive'] . ' inactive / archived record' . ($stats['inactive'] === 1 ? '' : 's'),
        'href' => 'pages/Scout.php?status=all',
        'action' => 'View',
    ];
}

$chartPayload = [
    'sections' => [
        'labels' => array_map(static fn($r) => (string) $r['s'], $bySection),
        'values' => array_map(static fn($r) => (int) $r['c'], $bySection),
    ],
    'status' => [
        'labels' => array_map(static fn($r) => ucfirst((string) $r['s']), $byStatus),
        'values' => array_map(static fn($r) => (int) $r['c'], $byStatus),
    ],
    'gender' => [
        'labels' => ['Male', 'Female'],
        'values' => [$stats['male'], $stats['female']],
    ],
    'groups' => [
        'labels' => array_map(static fn($r) => (string) $r['g'], $byGroup),
        'values' => array_map(static fn($r) => (int) $r['c'], $byGroup),
    ],
    'joins' => [
        'labels' => $monthLabels,
        'values' => $monthCounts,
    ],
    'programme' => [
        'labels' => ['Awards issued', 'Proficiencies issued'],
        'values' => [$stats['awards'], $stats['profs']],
    ],
];

$sectionKpis = [
    ['key' => 'supipi', 'label' => 'Supipi Section', 'tone' => 'supipi', 'names' => ['Supipi'], 'logo_dir' => 'Supipi'],
    ['key' => 'singithi', 'label' => 'Singithi Section', 'tone' => 'singithi', 'names' => ['Singithi'], 'logo_dir' => 'Singithi'],
    ['key' => 'cub', 'label' => 'Cub Section', 'tone' => 'cub', 'names' => ['Cub'], 'logo_dir' => 'Cub'],
    ['key' => 'scout', 'label' => 'Scout Section', 'tone' => 'scout', 'names' => ['Scout', 'Junior Scout', 'Senior Scout'], 'logo_dir' => 'Scout'],
    ['key' => 'rover', 'label' => 'Rover Section', 'tone' => 'rover', 'names' => ['Rover'], 'logo_dir' => 'Rover'],
];
// Roll counts up by section code so "Singithi Scout", "SI", etc. still land on the Singithi card.
$sectionCountMap = [];
foreach ($bySection as $row) {
    $label = trim((string) $row['s']);
    $kpiKey = scout_section_kpi_key($label);
    if ($kpiKey === '') {
        $kpiKey = strtolower($label);
    }
    $sectionCountMap[$kpiKey] = (int) ($sectionCountMap[$kpiKey] ?? 0) + (int) $row['c'];
}
foreach ($sectionKpis as &$kpi) {
    $kpi['count'] = (int) ($sectionCountMap[$kpi['key']] ?? 0);
    $kpi['share'] = $stats['active'] > 0 ? (int) round(($kpi['count'] / $stats['active']) * 100) : 0;
    $kpi['logo_url'] = portal_url('img/' . $kpi['logo_dir'] . '/android-chrome-192x192.png');
}
unset($kpi);

$nowLabel = date('l, d M Y · H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard · <?php echo h(brand_product_name()); ?></title>
    <?php portal_styles(''); ?>
</head>
<body class="is-staff">
<?php include 'components/HeaderNav.php'; ?>

<div class="dash-board">
    <header class="dc-banner">
        <div>
            <p class="dc-kicker">Kalutara District Scout Association</p>
            <h1><?php echo $seesAll ? 'District analytics' : 'Group analytics'; ?></h1>
            <p class="lede">Welcome, <?php echo $displayName; ?>. <?php echo $seesAll ? 'Live membership, programme progress, and operational signals for Kalutara.' : 'Live membership and programme progress for ' . h($scopeLabel) . '.'; ?></p>
        </div>
        <div class="dc-banner-side">
            <span class="dc-clock"><?php echo h($nowLabel); ?> · Asia/Colombo</span>
            <div class="dc-banner-actions">
                <?php if ($canWrite): ?>
                    <a class="btn btn-warning btn-sm" href="pages/CreateScout.php"><?php echo ks_icon('user-plus', 'ks-icon', 15); ?> Register scout</a>
                <?php endif; ?>
                <a class="btn btn-secondary btn-sm" href="pages/Scout.php"><?php echo ks_icon('users', 'ks-icon', 15); ?> Scout records</a>
                <a class="btn btn-secondary btn-sm" href="pages/ScoutReport.php"><?php echo ks_icon('file-text', 'ks-icon', 15); ?> Scout report</a>
            </div>
        </div>
    </header>

    <section class="dash-zone">
        <div class="dash-zone-head">
            <h2><?php echo ks_icon('layers', 'ks-icon', 18); ?> Section membership</h2>
            <p>Active youth by section · share of active register</p>
        </div>
        <div class="section-kpi-row" aria-label="Section membership">
            <?php foreach ($sectionKpis as $kpi):
                $filter = $kpi['key'] === 'scout' ? 'Scout' : $kpi['names'][0];
            ?>
                <article class="section-kpi is-<?php echo h($kpi['tone']); ?>">
                    <div class="section-kpi-top">
                        <div>
                            <strong class="section-kpi-count"><?php echo number_format($kpi['count']); ?></strong>
                            <span class="section-kpi-label"><?php echo h($kpi['label']); ?></span>
                        </div>
                        <img class="section-kpi-logo" src="<?php echo h($kpi['logo_url']); ?>" alt="<?php echo h($kpi['label']); ?>" width="40" height="40">
                    </div>
                    <div class="section-kpi-share">
                        <div class="section-kpi-share-meta">
                            <span>Share of total</span>
                            <strong><?php echo (int) $kpi['share']; ?>%</strong>
                        </div>
                        <div class="section-kpi-bar"><span style="width:<?php echo (int) $kpi['share']; ?>%;"></span></div>
                    </div>
                    <div class="section-kpi-actions">
                        <a class="section-kpi-btn is-primary" href="pages/Scout.php?status=active&amp;section=<?php echo urlencode($filter); ?>">Progress →</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="dash-zone">
        <div class="dash-zone-head">
            <h2><?php echo ks_icon('activity', 'ks-icon', 18); ?> District pulse</h2>
            <p>Operational indicators across membership and programme</p>
        </div>
        <div class="dash-kpi-row" aria-label="Key performance indicators">
            <article class="dash-kpi is-primary">
                <span class="dash-kpi-label"><?php echo ks_icon('users', 'ks-icon', 14); ?> Active membership</span>
                <strong class="dash-kpi-value"><?php echo $stats['active']; ?></strong>
                <span class="dash-kpi-meta"><?php echo $activeShare; ?>% of <?php echo $stats['total']; ?> total</span>
                <div class="dash-kpi-meter"><span style="width:<?php echo $activeShare; ?>%;"></span></div>
            </article>
            <?php if ($seesAll): ?>
            <article class="dash-kpi">
                <span class="dash-kpi-label"><?php echo ks_icon('map-pinned', 'ks-icon', 14); ?> Scout groups</span>
                <strong class="dash-kpi-value"><?php echo $stats['groups']; ?></strong>
                <span class="dash-kpi-meta">Active in Warrant DB</span>
            </article>
            <?php else: ?>
            <article class="dash-kpi">
                <span class="dash-kpi-label"><?php echo ks_icon('map-pinned', 'ks-icon', 14); ?> Your scout group</span>
                <strong class="dash-kpi-value" style="font-size:1.05rem;line-height:1.25;"><?php echo h_upper(implode(', ', staff_access()['group_names'] ?: ['—'])); ?></strong>
                <span class="dash-kpi-meta">Statistics for this group only</span>
            </article>
            <?php endif; ?>
            <article class="dash-kpi">
                <span class="dash-kpi-label"><?php echo ks_icon('user-plus', 'ks-icon', 14); ?> Joined <?php echo $year; ?></span>
                <strong class="dash-kpi-value"><?php echo $stats['joined_year']; ?></strong>
                <span class="dash-kpi-meta">New this calendar year</span>
            </article>
            <article class="dash-kpi">
                <span class="dash-kpi-label"><?php echo ks_icon('award', 'ks-icon', 14); ?> Programme depth</span>
                <strong class="dash-kpi-value"><?php echo $stats['awards'] + $stats['profs']; ?></strong>
                <span class="dash-kpi-meta"><?php echo $stats['awards']; ?> awards · <?php echo $stats['profs']; ?> badges</span>
            </article>
        </div>
    </section>

    <section class="dash-zone">
        <div class="dash-zone-head">
            <h2><?php echo ks_icon('chart-column', 'ks-icon', 18); ?> Analytics</h2>
            <p>Trends, distribution, and programme volume</p>
        </div>
        <div class="dash-grid">
            <section class="ks-sheet dash-panel dash-span-8">
                <div class="dash-panel-head">
                    <div>
                        <h3>Registrations trend</h3>
                        <p>Join dates · last 12 months</p>
                    </div>
                </div>
                <div class="dash-chart-wrap dash-chart-lg">
                    <canvas id="chartJoins" aria-label="Monthly registrations chart"></canvas>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-4">
                <div class="dash-panel-head">
                    <div>
                        <h3>Membership status</h3>
                        <p>Share of all records</p>
                    </div>
                </div>
                <?php if (!$byStatus): ?>
                    <p class="text-muted mb-0">No data.</p>
                <?php else: ?>
                    <div class="dash-chart-wrap dash-chart-donut">
                        <canvas id="chartStatus" aria-label="Membership status chart"></canvas>
                    </div>
                    <ul class="dash-status-figures">
                        <?php foreach ($byStatus as $row):
                            $c = (int) $row['c'];
                            $share = $stats['total'] > 0 ? (int) round(($c / $stats['total']) * 100) : 0;
                        ?>
                            <li>
                                <div class="dash-status-label">
                                    <span><?php echo h(ucfirst((string) $row['s'])); ?></span>
                                    <strong><?php echo $c; ?></strong>
                                </div>
                                <div class="dash-bar-track"><span style="width:<?php echo $share; ?>%;"></span></div>
                                <small><?php echo $share; ?>% of register</small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="ks-sheet dash-panel dash-span-4">
                <div class="dash-panel-head">
                    <div>
                        <h3>Active by section</h3>
                        <p>Current youth distribution</p>
                    </div>
                </div>
                <div class="dash-chart-wrap">
                    <canvas id="chartSections" aria-label="Section distribution chart"></canvas>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-4">
                <div class="dash-panel-head">
                    <div>
                        <h3>Gender mix</h3>
                        <p>Active members only</p>
                    </div>
                </div>
                <div class="dash-chart-wrap dash-chart-donut">
                    <canvas id="chartGender" aria-label="Gender mix chart"></canvas>
                </div>
                <div class="dash-figure-row">
                    <div class="dash-figure"><strong><?php echo $stats['male']; ?></strong><span>Male</span></div>
                    <div class="dash-figure"><strong><?php echo $stats['female']; ?></strong><span>Female</span></div>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-4">
                <div class="dash-panel-head">
                    <div>
                        <h3>Programme volume</h3>
                        <p>Awards vs proficiency badges</p>
                    </div>
                </div>
                <div class="dash-chart-wrap">
                    <canvas id="chartProgramme" aria-label="Programme volume chart"></canvas>
                </div>
                <div class="dash-figure-row">
                    <div class="dash-figure"><strong><?php echo $stats['award_types']; ?></strong><span>Award types</span></div>
                    <div class="dash-figure"><strong><?php echo $stats['prof_types']; ?></strong><span>Badge types</span></div>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-6">
                <div class="dash-panel-head">
                    <div>
                        <h3>Top groups</h3>
                        <p>Active scouts by group</p>
                    </div>
                    <a class="btn btn-secondary btn-sm" href="pages/Scout.php">Filter</a>
                </div>
                <div class="dash-chart-wrap">
                    <canvas id="chartGroups" aria-label="Top groups chart"></canvas>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-6">
                <div class="dash-panel-head">
                    <div>
                        <h3>Membership calendar</h3>
                        <p>Click month or year to jump · purple joins · gold awards · green badges</p>
                    </div>
                </div>
                <div id="membershipCalendar" class="ks-cal" aria-label="Membership calendar"></div>
            </section>
        </div>
    </section>

    <section class="dash-zone">
        <div class="dash-zone-head">
            <h2>Activity &amp; operations</h2>
            <p>Recent movement across the portal</p>
        </div>
        <div class="dash-grid">
            <section class="ks-sheet dash-panel dash-span-4 dash-panel-scroll">
                <div class="dash-panel-head">
                    <div>
                        <h3>Recent activity</h3>
                        <p>Audit trail</p>
                    </div>
                </div>
                <?php if (!$recentActivities): ?>
                    <p class="text-muted mb-0">No activity logged yet.</p>
                <?php else: ?>
                    <ul class="dash-feed">
                        <?php foreach ($recentActivities as $row): ?>
                            <li>
                                <div>
                                    <strong><?php echo h($row['summary']); ?></strong>
                                    <span><?php echo h(($row['actor_type'] ?? '') . ' · ' . ($row['actor_name'] ?? '')); ?><?php echo !empty($row['sc_RegNo']) ? ' · ' . h($row['sc_RegNo']) : ''; ?></span>
                                </div>
                                <time><?php echo h(fmt_date(substr((string) ($row['created_at'] ?? ''), 0, 10))); ?></time>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <?php if ($seesAll): ?>
            <section class="ks-sheet dash-panel dash-span-4 dash-panel-scroll">
                <div class="dash-panel-head">
                    <div>
                        <h3>Recent logins</h3>
                        <p>Staff and scout sign-ins</p>
                    </div>
                </div>
                <?php if (!$recentLogins): ?>
                    <p class="text-muted mb-0">No logins recorded yet.</p>
                <?php else: ?>
                    <ul class="dash-feed">
                        <?php foreach ($recentLogins as $row): ?>
                            <li>
                                <div>
                                    <strong><?php echo h_upper(($row['full_name'] ?: $row['actor_name']) ?? ''); ?></strong>
                                    <span><?php echo h(ucfirst((string) ($row['auth_type'] ?? ''))); ?> · <?php echo h($row['actor_name'] ?? ''); ?></span>
                                </div>
                                <time><?php echo h(substr((string) ($row['created_at'] ?? ''), 0, 16)); ?></time>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="ks-sheet dash-panel dash-span-4 dash-panel-scroll">
                <div class="dash-panel-head">
                    <div>
                        <h3>Recent registrations</h3>
                        <p>Latest join dates</p>
                    </div>
                    <a class="btn btn-secondary btn-sm" href="pages/Scout.php">View all</a>
                </div>
                <?php if (!$recent): ?>
                    <p class="text-muted mb-0">No scouts found.</p>
                <?php else: ?>
                    <ul class="dash-activity">
                        <?php foreach ($recent as $row): ?>
                            <li>
                                <div>
                                    <strong><?php echo h_upper(trim($row['sc_firstName'] . ' ' . $row['sc_lastName'])); ?></strong>
                                    <span><?php echo h($row['sc_RegNo']); ?> · <?php echo h($row['sc_Section'] ?? ''); ?></span>
                                </div>
                                <div class="dash-activity-side">
                                    <time><?php echo h(fmt_date($row['sc_JoinDate'] ?? '')); ?></time>
                                    <a class="btn btn-sm btn-secondary" href="pages/ScoutReport.php?reg=<?php echo urlencode($row['sc_RegNo']); ?>">Report</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="ks-sheet dash-panel dash-span-3">
                <div class="dash-panel-head">
                    <div>
                        <h3>Attention</h3>
                        <p>Signals</p>
                    </div>
                </div>
                <?php if (!$alerts): ?>
                    <p class="text-muted mb-0">No outstanding alerts.</p>
                <?php else: ?>
                    <ul class="dash-alerts">
                        <?php foreach ($alerts as $alert): ?>
                            <li class="is-<?php echo h($alert['tone']); ?>">
                                <div><strong><?php echo h($alert['title']); ?></strong></div>
                                <a href="<?php echo h($alert['href']); ?>"><?php echo h($alert['action']); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="ks-sheet dash-panel dash-span-3">
                <div class="dash-panel-head">
                    <div>
                        <h3>Top awards</h3>
                        <p>Most earned</p>
                    </div>
                </div>
                <?php if (!$topAwards): ?>
                    <p class="text-muted mb-0">No awards yet.</p>
                <?php else: ?>
                    <ol class="dash-list mb-0">
                        <?php foreach ($topAwards as $row): ?>
                            <li><span><?php echo h_upper($row['n']); ?></span><strong><?php echo (int) $row['c']; ?></strong></li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <section class="ks-sheet dash-panel dash-span-3">
                <div class="dash-panel-head">
                    <div>
                        <h3>Top proficiencies</h3>
                        <p>Most earned</p>
                    </div>
                </div>
                <?php if (!$topProfs): ?>
                    <p class="text-muted mb-0">No badges yet.</p>
                <?php else: ?>
                    <ol class="dash-list mb-0">
                        <?php foreach ($topProfs as $row): ?>
                            <li><span><?php echo h_upper($row['n']); ?></span><strong><?php echo (int) $row['c']; ?></strong></li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <section class="ks-sheet dash-panel dash-span-3 dash-quick">
                <div class="dash-panel-head">
                    <div>
                        <h3>Quick actions</h3>
                        <p>Shortcuts</p>
                    </div>
                </div>
                <div class="dash-quick-grid">
                    <?php if ($canWrite): ?>
                        <a href="pages/CreateScout.php">Register scout</a>
                        <a href="pages/AssignAward.php">Assign award</a>
                        <a href="pages/AssignProficiency.php">Assign badge</a>
                    <?php endif; ?>
                    <?php if (access_can_mark_attendance()): ?>
                        <a href="pages/Events.php"><?php echo $canWrite ? 'Events' : 'Mark attendance'; ?></a>
                    <?php endif; ?>
                    <a href="pages/Scout.php">Scout records</a>
                    <a href="pages/ScoutReport.php">Print report</a>
                    <?php if ($canWrite): ?>
                        <a href="pages/BadgeExaminers.php">Examiners</a>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </section>
</div>

<?php include 'components/Footer.php'; ?>
<?php portal_scripts(''); ?>
<script src="<?php echo h(portal_url('js/vendor/chart.umd.min.js') . '?v=' . rawurlencode(portal_asset_version('/js/vendor/chart.umd.min.js'))); ?>"></script>
<script src="<?php echo h(portal_url('js/portal-calendar.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-calendar.js'))); ?>"></script>
<script>
(function () {
  if (window.ksMembershipCalendar) {
    window.ksMembershipCalendar(document.getElementById('membershipCalendar'), <?php echo json_encode($calendarEvents, JSON_UNESCAPED_UNICODE); ?>);
  }
  var data = <?php echo json_encode($chartPayload, JSON_UNESCAPED_UNICODE); ?>;

  function paintCharts() {
    if (!window.Chart || !data) {
      document.querySelectorAll('.dash-chart-wrap').forEach(function (wrap) {
        wrap.style.display = 'none';
      });
      return;
    }

    var purple = '#5b2c8a';
    var purpleMid = '#7a3fb0';
    var gold = '#f5c518';
    var muted = '#6b6275';
    var palette = ['#5b2c8a', '#f5c518', '#7a3fb0', '#2f6f4e', '#c45c26', '#3d7ea6', '#8c4b8c', '#5c6b63'];
    // Match section KPI card accents (admin.css .section-kpi.is-*)
    var sectionAccent = {
      supipi: '#7a3fb0',
      singithi: '#4a90d9',
      cub: '#e0b000',
      scout: '#2f6f4e',
      'junior scout': '#2f6f4e',
      'senior scout': '#2f6f4e',
      rover: '#8b1e3f'
    };

    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    Chart.defaults.font.family = 'DM Sans, Segoe UI, sans-serif';
    Chart.defaults.color = isDark ? '#cbd5e1' : muted;
    Chart.defaults.borderColor = isDark ? 'rgba(148, 163, 184, 0.16)' : 'rgba(26, 18, 36, 0.08)';
    Chart.defaults.plugins.legend.labels.boxWidth = 12;
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        setTimeout(function () {
          var darkNow = document.documentElement.getAttribute('data-theme') === 'dark';
          var txtColor = darkNow ? '#cbd5e1' : muted;
          var gridColor = darkNow ? 'rgba(148, 163, 184, 0.16)' : 'rgba(26, 18, 36, 0.08)';
          Chart.defaults.color = txtColor;
          Chart.defaults.borderColor = gridColor;
          Object.values(Chart.instances || {}).forEach(function (ch) {
            if (ch.options && ch.options.scales) {
              Object.values(ch.options.scales).forEach(function (sc) {
                if (sc.ticks) sc.ticks.color = txtColor;
                if (sc.grid) sc.grid.color = gridColor;
              });
            }
            if (ch.options && ch.options.plugins && ch.options.plugins.legend && ch.options.plugins.legend.labels) {
              ch.options.plugins.legend.labels.color = txtColor;
            }
            ch.update('none');
          });
        }, 30);
      });
    });

    function el(id) {
      return document.getElementById(id);
    }

    function colorForSection(label) {
      var key = String(label || '').trim().toLowerCase();
      if (sectionAccent[key]) return sectionAccent[key];
      if (key.indexOf('supipi') !== -1) return sectionAccent.supipi;
      if (key.indexOf('singithi') !== -1) return sectionAccent.singithi;
      if (key.indexOf('cub') !== -1) return sectionAccent.cub;
      if (key.indexOf('rover') !== -1) return sectionAccent.rover;
      if (key.indexOf('scout') !== -1) return sectionAccent.scout;
      return purple;
    }

    if (el('chartJoins')) {
      new Chart(el('chartJoins'), {
        type: 'line',
        data: {
          labels: data.joins.labels,
          datasets: [{
            label: 'Registrations',
            data: data.joins.values,
            borderColor: purple,
            backgroundColor: 'rgba(91,44,138,0.14)',
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointBackgroundColor: gold,
            borderWidth: 2
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(42,31,54,0.06)' } }
          }
        }
      });
    }

    if (el('chartSections')) {
      var sectionBarColors = (data.sections.labels || []).map(colorForSection);
      new Chart(el('chartSections'), {
        type: 'bar',
        data: {
          labels: data.sections.labels,
          datasets: [{
            data: data.sections.values,
            backgroundColor: sectionBarColors,
            borderRadius: 8,
            maxBarThickness: 42
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(42,31,54,0.06)' } }
          }
        }
      });
    }

    if (el('chartGender')) {
      new Chart(el('chartGender'), {
        type: 'doughnut',
        data: {
          labels: data.gender.labels,
          datasets: [{
            data: data.gender.values,
            backgroundColor: [purple, gold],
            borderWidth: 0,
            hoverOffset: 4
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '62%',
          plugins: { legend: { position: 'bottom' } }
        }
      });
    }

    if (el('chartStatus')) {
      new Chart(el('chartStatus'), {
        type: 'doughnut',
        data: {
          labels: data.status.labels,
          datasets: [{
            data: data.status.values,
            backgroundColor: palette,
            borderWidth: 0,
            hoverOffset: 4
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '58%',
          plugins: { legend: { display: false } }
        }
      });
    }

    if (el('chartGroups')) {
      new Chart(el('chartGroups'), {
        type: 'bar',
        data: {
          labels: data.groups.labels,
          datasets: [{
            data: data.groups.values,
            backgroundColor: purpleMid,
            borderRadius: 8,
            maxBarThickness: 28
          }]
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(42,31,54,0.06)' } },
            y: { grid: { display: false } }
          }
        }
      });
    }

    if (el('chartProgramme')) {
      new Chart(el('chartProgramme'), {
        type: 'bar',
        data: {
          labels: data.programme.labels,
          datasets: [{
            data: data.programme.values,
            backgroundColor: [purple, gold],
            borderRadius: 10,
            maxBarThickness: 56
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(42,31,54,0.06)' } }
          }
        }
      });
    }

    // Re-measure after flex/grid row heights settle (avoids collapsed chart boxes)
    function resizeDashCharts() {
      document.querySelectorAll('.dash-chart-wrap canvas').forEach(function (canvas) {
        var chart = Chart.getChart(canvas);
        if (chart) chart.resize();
      });
    }
    requestAnimationFrame(function () {
      resizeDashCharts();
      requestAnimationFrame(resizeDashCharts);
    });
    window.addEventListener('resize', resizeDashCharts);
  }

  if (window.Chart) {
    paintCharts();
  } else {
    var s = document.createElement('script');
    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js';
    s.onload = paintCharts;
    s.onerror = paintCharts;
    document.head.appendChild(s);
  }
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
