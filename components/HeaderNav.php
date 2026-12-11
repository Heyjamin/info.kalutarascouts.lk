<?php
if (!function_exists('brand_logo_url')) {
    require_once __DIR__ . '/../includes/brand.php';
}
$role = normalize_user_role($_SESSION['user_role'] ?? '');
$isStaff = ($_SESSION['auth_type'] ?? '') === 'staff';
$canWrite = $isStaff && access_can_manage();
$canCatalogue = $isStaff && access_can_manage_catalogue();
$canExaminers = $isStaff && access_can_manage_examiners();
$canEventsManage = $isStaff && access_can_manage_events();
$accessLevel = $isStaff ? (access_is_portal_admin() ? 'district' : access_level()) : '';
$canEditProgress = $isStaff && access_can_edit_progress();
$canMarkAttendance = $isStaff && access_can_mark_attendance();
$canProgressLog = $isStaff && access_can_view_progress_log();
$canDashboard = $isStaff && access_can_view_dashboard();
$canViewScouts = $isStaff && access_can_view_scouts();
$isPortalAdmin = $isStaff && access_is_portal_admin();
$accessShort = [
    'district' => $isPortalAdmin ? 'Administrator' : 'District Official',
    'badge_secretary' => 'Badge Secretary',
    'leader' => 'Scout leader',
    'none' => 'No scout access',
][$accessLevel] ?? '';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$active = static function (string $href) use ($path): bool {
    if ($href === '/') {
        return $path === '/' || $path === '/index.php';
    }
    return str_starts_with($path, $href);
};
$userLabel = trim((string) ($_SESSION['full_name'] ?? ''));
$userLabel = $userLabel !== '' ? upper_text($userLabel) : trim((string) ($_SESSION['username'] ?? 'Staff'));
$userInitial = strtoupper(substr($userLabel !== '' ? $userLabel : 'S', 0, 1));
$staffPhotoUrl = '';
if ($isStaff && function_exists('wdb_profile_media_url')) {
    if (($_SESSION['staff_photo_folder'] ?? '') !== 'profiles' && isset($conn_wdb) && $conn_wdb instanceof mysqli && function_exists('fetch_staff_photo_path')) {
        $_SESSION['staff_photo'] = fetch_staff_photo_path($conn_wdb, (int) ($_SESSION['user_id'] ?? 0));
        $_SESSION['staff_photo_folder'] = 'profiles';
    }
    $staffPhotoUrl = wdb_profile_media_url((string) ($_SESSION['staff_photo'] ?? ''));
    if ($staffPhotoUrl === '' && ($_SESSION['login_via'] ?? '') === 'nic' && function_exists('wdb_leader_photo_url')) {
        $staffPhotoUrl = wdb_leader_photo_url((string) ($_SESSION['staff_leader_photo'] ?? ''));
    }
}
$viaNic = ($_SESSION['login_via'] ?? '') === 'nic';
// Microsoft 365 picture by staff email (Graph, app certificate). Checked once per session.
if ($isStaff && function_exists('graph_enabled') && graph_enabled()) {
    if (!isset($_SESSION['staff_email']) && isset($conn_wdb) && $conn_wdb instanceof mysqli && function_exists('fetch_staff_email')) {
        $_SESSION['staff_email'] = fetch_staff_email($conn_wdb, (int) ($_SESSION['user_id'] ?? 0));
    }
    $staffEmail = trim((string) ($_SESSION['staff_email'] ?? ''));
    if ($staffEmail !== '') {
        if (($_SESSION['staff_graph_photo'] ?? '') !== '1' && time() - (int) ($_SESSION['staff_graph_checked'] ?? 0) > 600) {
            $_SESSION['staff_graph_photo'] = graph_cached_photo($staffEmail) !== null ? '1' : '0';
            $_SESSION['staff_graph_checked'] = time();
        }
        if ($_SESSION['staff_graph_photo'] === '1') {
            $staffPhotoUrl = portal_url('pages/AdminPhoto.php');
        }
    }
    unset($staffEmail);
}

$pageTitles = [
    '/' => 'Dashboard',
    '/index.php' => 'Dashboard',
    '/pages/Scout.php' => 'Scout records',
    '/pages/CreateScout.php' => 'Register scout',
    '/pages/BulkRegisterScouts.php' => 'Bulk register scouts',
    '/pages/UpdateScout.php' => 'Update scout',
    '/pages/IssuePin.php' => 'Issue access PIN',
    '/pages/Awards.php' => 'Award catalogue',
    '/pages/Proficiencies.php' => 'Proficiencies',
    '/pages/AssignAward.php' => 'Assign award',
    '/pages/AssignProficiency.php' => 'Assign proficiency',
    '/pages/BadgeExaminers.php' => 'Badge examiners',
    '/pages/Events.php' => 'Events',
    '/pages/EventAttendance.php' => 'Event attendance',
    '/pages/ScoutReport.php' => 'Scout report',
    '/pages/EditProgress.php' => 'Edit award / badge record',
    '/pages/ProgressLog.php' => 'Progress log',
    '/pages/StaffAccess.php' => 'Staff access',
    '/pages/Integrity.php' => 'System integrity',
    '/pages/Finance.php' => 'Finance Hub',
    '/pages/FinanceSettings.php' => 'Finance settings',
    '/pages/FinanceBankAccount.php' => 'Bank account & officers',
    '/pages/CensusFees.php' => 'Census fees',
    '/pages/CensusCollection.php' => 'Census collection',
    '/pages/CensusUnpaid.php' => 'Census unpaid',
    '/pages/InvoiceCreate.php' => 'New invoice',
    '/pages/CensusBulkCollect.php' => 'Bulk census collect',
    '/pages/FinanceCashBank.php' => 'Bank Account',
    '/pages/FinanceCreditNotes.php' => 'Staff credit notes',
    '/pages/CreditNoteView.php' => 'Credit note',
    '/pages/FinanceWithdrawals.php' => 'Payments',
    '/pages/FinanceBankRecon.php' => 'Bank reconciliation',
    '/pages/FinanceReportStatus.php' => 'Finance status',
    '/pages/FinanceReportAnnual.php' => 'Annual finance report',
    '/pages/FinanceReportBalanceSheet.php' => 'Annual Balance Sheet',
    '/pages/FinanceReportCashBook.php' => 'Cash Book Report',
    '/pages/FinanceReportBankTransactions.php' => 'Bank Transactions Report',
    '/pages/FinanceAdminTransactions.php' => 'Manage Finance Transactions',
    '/pages/FinanceIntegrity.php' => 'Financial Integrity',
    '/pages/InvoiceView.php' => 'Invoice',
    '/pages/PaymentVoucherView.php' => 'Payment voucher',
    '/pages/MyProfile.php' => 'My profile',
    '/pages/MyDetails.php' => 'My details',
];
$mastPageTitle = $pageTitles[$path] ?? brand_product_name();
$isFinanceRoute = str_starts_with($path, '/pages/Finance')
    || str_starts_with($path, '/pages/Census')
    || str_starts_with($path, '/pages/Invoice')
    || str_starts_with($path, '/pages/CreditNote')
    || str_starts_with($path, '/pages/PaymentVoucher');

/** Lightweight notifications for mast (youth data only) */
$mastNotices = [];
if ($isStaff && isset($conn) && $conn instanceof mysqli && $accessLevel !== 'none') {
    // Counts only cover the scouts this person may see (leaders: own group).
    $noticeScope = access_scout_scope_sql('', false);
    // Use local names only — never $q / $n / $row (pages keep search text, credit notes, etc. in those).
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE {$noticeScope} AND COALESCE(membership_status,'active')='active' AND sc_status=1 AND (access_pin IS NULL OR access_pin='')");
    if ($noticeRes) {
        $noticeN = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($noticeN > 0) {
            $mastNotices[] = [
                'title' => $noticeN . ' active scout' . ($noticeN === 1 ? '' : 's') . ' without access PIN',
                'href' => '/pages/Scout.php?status=active',
                'tone' => 'warn',
            ];
        }
    }
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE {$noticeScope} AND (membership_status IN ('left','aged_out','inactive') OR sc_status=0)");
    if ($noticeRes) {
        $noticeN = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($noticeN > 0) {
            $mastNotices[] = [
                'title' => $noticeN . ' archived / inactive record' . ($noticeN === 1 ? '' : 's'),
                'href' => '/pages/Scout.php?status=all',
                'tone' => 'info',
            ];
        }
    }
    // Near section age limits (optional soft alert)
    $noticeRes = @$conn->query("SELECT COUNT(*) c FROM scout WHERE {$noticeScope} AND COALESCE(membership_status,'active')='active' AND sc_status=1 AND sc_DOB IS NOT NULL AND sc_DOB > '0000-00-00' AND TIMESTAMPDIFF(YEAR, sc_DOB, CURDATE()) >= 17 AND sc_Section IN ('Scout','Cub','Singithi','Supipi')");
    if ($noticeRes) {
        $noticeN = (int) $noticeRes->fetch_assoc()['c'];
        $noticeRes->free();
        if ($noticeN > 0) {
            $mastNotices[] = [
                'title' => $noticeN . ' scout' . ($noticeN === 1 ? '' : 's') . ' aged 17+ still below Rover',
                'href' => '/pages/Scout.php?status=active',
                'tone' => 'info',
            ];
        }
    }
    unset($noticeRes, $noticeN, $noticeScope);
}
$noticeCount = count($mastNotices);
?>
<?php if (!empty($isFinanceRoute)): ?><script>document.body.classList.add('is-finance');</script><?php endif; ?>
<?php if ($isStaff): ?>
<div class="shell">
    <aside class="sidebar" aria-label="Main navigation">
        <a class="sidebar-brand" href="/">
            <img src="<?php echo htmlspecialchars(brand_logo_url('192'), ENT_QUOTES, 'UTF-8'); ?>" alt="" width="40" height="40">
            <span>
                <strong>Data Centre</strong>
                <small>Kalutara District Scouts</small>
            </span>
        </a>
        <nav class="sidebar-nav">
            <?php
            if (!function_exists('ks_nav_icon')) {
                require_once __DIR__ . '/../includes/icons.php';
            }
            $navIco = static function (string $name): string {
                return ks_nav_icon($name);
            };
            ?>
            <div class="sidebar-label">Overview</div>
            <?php if ($canDashboard): ?>
            <a class="<?php echo $active('/') ? 'is-active' : ''; ?>" href="/"><?php echo $navIco('dashboard'); ?> Dashboard</a>
            <?php endif; ?>
            <?php if ($canViewScouts): ?>
            <a class="<?php echo $active('/pages/Scout.php') || $active('/pages/UpdateScout.php') || $active('/pages/IssuePin.php') || $active('/pages/BulkRegisterScouts.php') ? 'is-active' : ''; ?>" href="/pages/Scout.php"><?php echo $navIco('scouts'); ?> Scout records</a>
            <?php endif; ?>
            <?php if ($canWrite): ?>
                <div class="sidebar-label">Membership</div>
                <a class="<?php echo $active('/pages/CreateScout.php') || $active('/pages/BulkRegisterScouts.php') ? 'is-active' : ''; ?>" href="/pages/CreateScout.php"><?php echo $navIco('register'); ?> Register scout</a>
            <?php endif; ?>
            <?php if ($canCatalogue || $canEditProgress || $canExaminers || $canEventsManage || (!$canWrite && $canMarkAttendance)): ?>
                <div class="sidebar-label">Programme</div>
                <?php if ($canCatalogue): ?>
                <a class="<?php echo $active('/pages/Awards.php') ? 'is-active' : ''; ?>" href="/pages/Awards.php"><?php echo $navIco('award'); ?> Award catalogue</a>
                <a class="<?php echo $active('/pages/Proficiencies.php') ? 'is-active' : ''; ?>" href="/pages/Proficiencies.php"><?php echo $navIco('badge'); ?> Proficiencies</a>
                <?php endif; ?>
                <?php if ($canEditProgress): ?>
                <a class="<?php echo $active('/pages/AssignAward.php') || $active('/pages/AssignProficiency.php') || $active('/pages/EditProgress.php') ? 'is-active' : ''; ?>" href="/pages/AssignAward.php"><?php echo $navIco('assign'); ?> Assign award / badge</a>
                <?php endif; ?>
                <?php if ($canExaminers): ?>
                <a class="<?php echo $active('/pages/BadgeExaminers.php') ? 'is-active' : ''; ?>" href="/pages/BadgeExaminers.php"><?php echo $navIco('examiner'); ?> Badge examiners</a>
                <?php endif; ?>
                <?php if ($canEventsManage || $canMarkAttendance): ?>
                <a class="<?php echo $active('/pages/Events.php') || $active('/pages/EventAttendance.php') ? 'is-active' : ''; ?>" href="/pages/Events.php"><?php echo $navIco('events'); ?> <?php echo $canEventsManage ? 'Events' : 'Event attendance'; ?></a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canProgressLog): ?>
                <div class="sidebar-label">Audit</div>
                <a class="<?php echo $active('/pages/ProgressLog.php') ? 'is-active' : ''; ?>" href="/pages/ProgressLog.php"><?php echo $navIco('report'); ?> Progress log</a>
            <?php endif; ?>
            <?php if ($canViewScouts): ?>
            <div class="sidebar-label">Reports</div>
            <a class="<?php echo $active('/pages/ScoutReport.php') ? 'is-active' : ''; ?>" href="/pages/ScoutReport.php"><?php echo $navIco('report'); ?> Scout report</a>
            <?php endif; ?>
            <?php
            $showFinance = false;
            if (isset($conn) && $conn instanceof mysqli && function_exists('finance_can_view')) {
                try {
                    // District staff only, with a finance capability (admins always qualify).
                    $showFinance = finance_can_view($conn);
                } catch (Throwable $e) {
                    $showFinance = role_is_admin($role);
                }
            } elseif (role_is_admin($role)) {
                $showFinance = true;
            }
            ?>
            <?php if ($showFinance): ?>
                <div class="sidebar-label">Finance Hub</div>
                <a class="<?php echo $active('/pages/Finance.php') || str_starts_with($path, '/pages/Finance') || str_starts_with($path, '/pages/Census') || str_starts_with($path, '/pages/Invoice') || str_starts_with($path, '/pages/CreditNote') || str_starts_with($path, '/pages/Payment') ? 'is-active' : ''; ?>" href="/pages/Finance.php"><?php echo $navIco('finance'); ?> Finance Hub</a>
                <?php if (!role_is_admin($role)): ?>
                    <a class="<?php echo $active('/pages/CensusUnpaid.php') ? 'is-active' : ''; ?>" href="/pages/CensusUnpaid.php"><?php echo $navIco('scouts'); ?> Census unpaid</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($isPortalAdmin): ?>
                <div class="sidebar-label">Administration</div>
                <a class="<?php echo $active('/pages/StaffAccess.php') ? 'is-active' : ''; ?>" href="/pages/StaffAccess.php"><?php echo $navIco('examiner'); ?> Staff access</a>
                <a class="<?php echo $active('/pages/Integrity.php') ? 'is-active' : ''; ?>" href="/pages/Integrity.php"><?php echo $navIco('integrity'); ?> System integrity</a>
            <?php endif; ?>
            <?php if ($isPortalAdmin || ($accessLevel === 'district' && $canDashboard)): ?>
            <div class="sidebar-label">District</div>
            <a href="<?php echo htmlspecialchars(rtrim(WDB_LEADERS_URL, '/') . '/sign-in', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo $navIco('external'); ?> Leaders &amp; warrants</a>
            <?php endif; ?>
        </nav>
    </aside>

    <header class="mast">
        <div class="mast-left">
            <button type="button" class="nav-toggle" data-nav-toggle aria-label="Open navigation"><?php echo ks_nav_icon('menu'); ?></button>
            <div class="mast-title-block">
                <span class="mast-kicker"><?php echo htmlspecialchars(brand_org_name(), ENT_QUOTES, 'UTF-8'); ?></span>
                <strong class="mast-page"><?php echo htmlspecialchars($mastPageTitle, ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        </div>
        <div class="mast-actions">
            <button type="button" class="mast-icon-btn ks-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch to dark mode" title="Switch to dark mode">
                <svg class="ks-ico-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                <svg class="ks-ico-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
            </button>
            <div class="mast-menu" data-menu>
                <button type="button" class="mast-icon-btn" data-menu-toggle aria-expanded="false" aria-label="Notifications" title="Notifications">
                    <?php echo ks_nav_icon('bell'); ?>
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
                    <span class="mast-avatar"><?php if ($staffPhotoUrl !== ''): ?><img src="<?php echo htmlspecialchars($staffPhotoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt=""><?php else: ?><?php echo htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
                    <span class="mast-profile-meta">
                        <strong><?php echo htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <small><?php echo htmlspecialchars($accessShort !== '' ? $accessShort : ($viaNic ? 'Warranted leader' : $role), ENT_QUOTES, 'UTF-8'); ?></small>
                    </span>
                </button>
                <div class="mast-dropdown mast-dropdown-right" hidden>
                    <div class="mast-dropdown-head">Signed in</div>
                    <div class="mast-dropdown-meta">
                        <strong><?php echo htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span><?php echo htmlspecialchars($viaNic ? ('NIC sign-in' . ($accessShort !== '' ? ' · ' . $accessShort : '')) : ($role . ($accessShort !== '' ? ' · ' . $accessShort : '')), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <?php if (!$viaNic): ?>
                    <a class="mast-dropdown-item" href="<?php echo htmlspecialchars(WDB_STAFF_ACCOUNT_URL, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Manage staff account ↗</a>
                    <?php endif; ?>
                    <a class="mast-dropdown-item is-danger" href="/pages/Logout.php">Sign out</a>
                </div>
            </div>
        </div>
    </header>

    <main class="content">
        <div class="page-wrap">
        <?php if (!empty($isFinanceRoute) && $path !== '/pages/Finance.php' && $path !== '/pages/FinanceCashBank.php' && !isset($_GET['print'])): ?>
            <?php
            $fhFy = (isset($conn) && $conn instanceof mysqli && function_exists('finance_fy_label_for_date')) ? finance_fy_label_for_date($conn, date('Y-m-d')) : date('Y');
            $fhYear = (isset($conn) && $conn instanceof mysqli && function_exists('census_current_year')) ? census_current_year($conn) : (int) date('Y');
            $fhOpen = (isset($conn) && $conn instanceof mysqli && function_exists('census_collection_status')) ? (census_collection_status($conn, $fhYear) === 'open') : true;
            ?>
            <div class="container mt-4 mb-0 finance-hub no-print">
                <header class="finance-hero">
                    <div class="finance-hero-copy">
                        <p class="finance-eyebrow">District treasury</p>
                        <h1><?php echo ks_icon('wallet', 'ks-icon', 26); ?> <?php echo htmlspecialchars($mastPageTitle, ENT_QUOTES, 'UTF-8'); ?></h1>
                    </div>
                    <div class="finance-hero-meta">
                        <div>
                            <span class="finance-meta-label">Financial year</span>
                            <strong><?php echo htmlspecialchars($fhFy, ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <div>
                            <span class="finance-meta-label">Census year</span>
                            <strong><?php echo (int) $fhYear; ?></strong>
                        </div>
                        <div>
                            <span class="finance-meta-label">Collection</span>
                            <strong class="finance-pill <?php echo $fhOpen ? 'is-open' : 'is-done'; ?>">
                                <?php echo $fhOpen ? 'Open' : 'Finished'; ?>
                            </strong>
                        </div>
                    </div>
                </header>
                <?php include __DIR__ . '/FinanceNav.php'; ?>
            </div>
        <?php endif; ?>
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
            <button type="button" class="mast-icon-btn ks-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch to dark mode" title="Switch to dark mode">
                <svg class="ks-ico-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
                <svg class="ks-ico-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
            </button>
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
                    <a class="mast-dropdown-item" href="/pages/MyDetails.php">Update my details</a>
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
<?php unset($role, $isStaff, $canWrite, $canCatalogue, $canExaminers, $canEventsManage, $accessLevel, $canEditProgress, $canMarkAttendance, $canProgressLog, $canDashboard, $canViewScouts, $isPortalAdmin, $accessShort, $path, $active, $userLabel, $userInitial, $staffPhotoUrl, $pageTitles, $mastPageTitle, $mastNotices, $noticeCount); ?>
