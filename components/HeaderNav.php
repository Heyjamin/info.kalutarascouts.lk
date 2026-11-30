<?php
if (!function_exists('brand_logo_url')) {
    require_once __DIR__ . '/../includes/brand.php';
}
$role = normalize_user_role($_SESSION['user_role'] ?? '');
$isStaff = ($_SESSION['auth_type'] ?? '') === 'staff';
$canWrite = role_can_write($role);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$active = static function (string $href) use ($path): bool {
    if ($href === '/') {
        return $path === '/' || $path === '/index.php';
    }
    return str_starts_with($path, $href);
};
$userLabel = trim((string) (($_SESSION['full_name'] ?? '') !== '' ? $_SESSION['full_name'] : ($_SESSION['username'] ?? 'Staff')));
$userInitial = strtoupper(substr($userLabel !== '' ? $userLabel : 'S', 0, 1));

$pageTitles = [
    '/' => 'Dashboard',
    '/index.php' => 'Dashboard',
    '/pages/Scout.php' => 'Scout records',
    '/pages/CreateScout.php' => 'Register scout',
    '/pages/UpdateScout.php' => 'Update scout',
    '/pages/IssuePin.php' => 'Issue access PIN',
    '/pages/Awards.php' => 'Award catalogue',
    '/pages/Proficiencies.php' => 'Proficiencies',
    '/pages/AssignAward.php' => 'Assign award',
    '/pages/AssignProficiency.php' => 'Assign proficiency',
    '/pages/ScoutReport.php' => 'Scout report',
    '/pages/MyProfile.php' => 'My profile',
];
$mastPageTitle = $pageTitles[$path] ?? brand_product_name();

/** Lightweight notifications for mast (youth data only) */
$mastNotices = [];
if ($isStaff && isset($conn) && $conn instanceof mysqli) {
    // Use $noticeRes — never $q (pages like Scout.php keep search text in $q)
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active')='active' AND sc_status=1 AND (access_pin IS NULL OR access_pin='')");
    if ($noticeRes) {
        $n = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($n > 0) {
            $mastNotices[] = [
                'title' => $n . ' active scout' . ($n === 1 ? '' : 's') . ' without access PIN',
                'href' => '/pages/Scout.php?status=active',
                'tone' => 'warn',
            ];
        }
    }
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE membership_status IN ('left','aged_out','inactive') OR sc_status=0");
    if ($noticeRes) {
        $n = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($n > 0) {
            $mastNotices[] = [
                'title' => $n . ' archived / inactive record' . ($n === 1 ? '' : 's'),
                'href' => '/pages/Scout.php?status=all',
                'tone' => 'info',
            ];
        }
    }
    // Near section age limits (optional soft alert)
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE COALESCE(membership_status,'active')='active' AND sc_status=1 AND sc_DOB IS NOT NULL AND sc_DOB > '0000-00-00' AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 17 AND sc_Section IN ('Scout','Cub','Singithi','Supipi')");
    if ($noticeRes) {
        $n = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($n > 0) {
            $mastNotices[] = [
                'title' => $n . ' scout' . ($n === 1 ? '' : 's') . ' aged 17+ still below Rover',
                'href' => '/pages/Scout.php?status=active',
                'tone' => 'info',
            ];
        }
    }
    unset($noticeRes, $n);
}
$noticeCount = count($mastNotices);
?>
<?php if ($isStaff): ?>
<div class="shell">
    <aside class="sidebar" aria-label="Main navigation">
        <a class="sidebar-brand" href="/">
            <img src="<?php echo htmlspecialchars(brand_logo_url('192'), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="40" height="40">
            <span>
                <strong><?php echo htmlspecialchars(brand_product_name(), ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Kalutara District</small>
            </span>
        </a>
        <nav class="sidebar-nav">
            <div class="sidebar-label">Overview</div>
            <a class="<?php echo $active('/') ? 'is-active' : ''; ?>" href="/">Dashboard</a>
            <a class="<?php echo $active('/pages/Scout.php') || $active('/pages/UpdateScout.php') || $active('/pages/IssuePin.php') ? 'is-active' : ''; ?>" href="/pages/Scout.php">Scout records</a>
            <?php if ($canWrite): ?>
                <div class="sidebar-label">Membership</div>
                <a class="<?php echo $active('/pages/CreateScout.php') ? 'is-active' : ''; ?>" href="/pages/CreateScout.php">Register scout</a>
                <div class="sidebar-label">Programme</div>
                <a class="<?php echo $active('/pages/Awards.php') ? 'is-active' : ''; ?>" href="/pages/Awards.php">Award catalogue</a>
                <a class="<?php echo $active('/pages/Proficiencies.php') ? 'is-active' : ''; ?>" href="/pages/Proficiencies.php">Proficiencies</a>
                <a class="<?php echo $active('/pages/AssignAward.php') || $active('/pages/AssignProficiency.php') ? 'is-active' : ''; ?>" href="/pages/AssignAward.php">Assign award / badge</a>
            <?php endif; ?>
            <div class="sidebar-label">Reports</div>
            <a class="<?php echo $active('/pages/ScoutReport.php') ? 'is-active' : ''; ?>" href="/pages/ScoutReport.php">Scout report</a>
            <div class="sidebar-label">District</div>
            <a href="<?php echo htmlspecialchars(WDB_LEADERS_URL, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Leaders &amp; warrants ↗</a>
        </nav>
    </aside>

    <header class="mast">
        <div class="mast-left">
            <button type="button" class="nav-toggle" data-nav-toggle aria-label="Open navigation">☰</button>
            <div class="mast-title-block">
                <span class="mast-kicker"><?php echo htmlspecialchars(brand_org_name(), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="mast-page"><?php echo htmlspecialchars($mastPageTitle, ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        </div>
        <div class="mast-actions">
            <div class="mast-menu" data-menu>
                <button type="button" class="mast-icon-btn" data-menu-toggle aria-expanded="false" aria-label="Notifications" title="Notifications">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6.5 16.5h11"/><path d="M7.5 16.5V11a4.5 4.5 0 0 1 9 0v5.5"/><path d="M10 16.7a2 2 0 0 0 4 0"/></svg>
                    <?php if ($noticeCount > 0): ?><span class="mast-badge"><?php echo (int) min($noticeCount, 9); ?></span><?php endif; ?>
                </button>
                <div class="mast-dropdown" hidden>
                    <div class="mast-dropdown-head">Notifications</div>
                    <?php if (!$mastNotices): ?>
                        <div class="mast-dropdown-empty">No alerts right now.</div>
                    <?php else: ?>
                        <?php foreach ($mastNotices as $note): ?>
                            <a class="mast-dropdown-item" href="<?php echo htmlspecialchars($note['href'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($note['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mast-menu" data-menu>
                <button type="button" class="mast-profile-btn" data-menu-toggle aria-expanded="false" aria-label="Profile menu">
                    <span class="mast-avatar"><?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="mast-profile-meta">
                        <strong><?php echo htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <small><?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?></small>
                    </span>
                </button>
                <div class="mast-dropdown mast-dropdown-right" hidden>
                    <div class="mast-dropdown-head">Signed in</div>
                    <div class="mast-dropdown-meta">
                        <strong><?php echo htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span><?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <a class="mast-dropdown-item" href="<?php echo htmlspecialchars(WDB_LEADERS_URL, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Manage staff account ↗</a>
                    <a class="mast-dropdown-item is-danger" href="/pages/Logout.php">Sign out</a>
                </div>
            </div>
        </div>
    </header>

    <main class="content">
        <div class="page-wrap">
<?php elseif (($_SESSION['auth_type'] ?? '') === 'scout'): ?>
<div class="shell is-scout-shell">
    <header class="mast">
        <div class="mast-left">
            <a class="brand-mark" href="/pages/MyProfile.php">
                <img src="<?php echo htmlspecialchars(brand_logo_url('192'), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="36" height="36">
                <span class="brand-mark-text">
                    <strong>My scout profile</strong>
                    <small><?php echo htmlspecialchars(brand_org_name(), ENT_QUOTES, 'UTF-8'); ?></small>
                </span>
            </a>
        </div>
        <div class="mast-actions">
            <div class="mast-menu" data-menu>
                <button type="button" class="mast-profile-btn" data-menu-toggle aria-expanded="false">
                    <span class="mast-avatar">S</span>
                    <span class="mast-profile-meta">
                        <strong>Scout</strong>
                        <small><?php echo htmlspecialchars((string) ($_SESSION['scout_reg_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></small>
                    </span>
                </button>
                <div class="mast-dropdown mast-dropdown-right" hidden>
                    <a class="mast-dropdown-item" href="/pages/MyProfile.php">My profile</a>
                    <a class="mast-dropdown-item is-danger" href="/pages/Logout.php">Sign out</a>
                </div>
            </div>
        </div>
    </header>
    <main class="content">
        <div class="page-wrap">
<?php else: ?>
<header class="auth-top">
    <a class="brand-mark" href="/pages/Login.php" style="color:var(--ink);">
        <img src="<?php echo htmlspecialchars(brand_logo_url('192'), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="40" height="40">
        <span class="brand-mark-text">
            <strong><?php echo htmlspecialchars(brand_product_name(), ENT_QUOTES, 'UTF-8'); ?></strong>
            <small><?php echo htmlspecialchars(brand_org_name(), ENT_QUOTES, 'UTF-8'); ?></small>
        </span>
    </a>
</header>
<?php endif; ?>
<?php unset($role, $isStaff, $canWrite, $path, $active, $userLabel, $userInitial, $pageTitles, $mastPageTitle, $mastNotices, $noticeCount); ?>
