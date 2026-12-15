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
    '/pages/AwardRequest.php' => 'Award request',
    '/pages/AwardRequests.php' => 'Award requests',
    '/pages/AwardRequestReview.php' => 'Review award request',
    '/pages/ScoutAwardRequest.php' => 'Request a badge',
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
    '/pages/CensusMembersForm.php' => 'Members information form',
    '/pages/FinanceCashBank.php' => 'Cash & Bank',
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
    '/pages/SystemBackup.php' => 'System backup',
    '/pages/ShopBankStatement.php' => 'Shop bank statement',
    '/pages/FinanceCoa.php' => 'Chart of Accounts',
    '/pages/FinanceJournal.php' => 'General Journal',
    '/pages/FinanceTrialBalance.php' => 'Trial Balance',
    '/pages/FinanceCheques.php' => 'Cheques',
    '/pages/FinanceBankImport.php' => 'Bank import',
    '/pages/FinanceInventory.php' => 'Inventory',
    '/pages/FinanceAssets.php' => 'Fixed assets',
    '/pages/FinanceAssetView.php' => 'Asset detail',
    '/pages/FinanceAssetDepreciation.php' => 'Asset depreciation',
    '/pages/FinanceAssetRevaluation.php' => 'Asset revaluation',
    '/pages/FinanceSuppliers.php' => 'Suppliers',
    '/pages/FinancePurchaseOrders.php' => 'Purchase orders',
    '/pages/FinancePoView.php' => 'Purchase order',
    '/pages/FinanceGit.php' => 'Goods in transit',
    '/pages/FinanceGrn.php' => 'Goods received notes',
    '/pages/FinanceSupplierInvoices.php' => 'Supplier invoices',
    '/pages/FinanceThreeWayMatch.php' => 'Three-way match',
    '/pages/FinanceEdiImport.php' => 'EDI import',
    '/pages/ScoutShop.php' => 'Scout Shop',
    '/pages/ShopCashiers.php' => 'Shop cashiers',
    '/pages/ShopCashier.php' => 'Shop POS',
    '/pages/ShopOrders.php' => 'Shop orders',
    '/pages/ShopDeliveries.php' => 'Shop deliveries',
    '/pages/ShopAccounts.php' => 'Shop accounts',
    '/pages/ShopPosSession.php' => 'POS drawer',
    '/pages/ShopReports.php' => 'Shop reports',
    '/pages/ShopReportDaily.php' => 'Daily shop report',
    '/pages/ShopReportPl.php' => 'Shop P&L',
    '/pages/ShopReportStock.php' => 'Shop stock report',
    '/pages/ShopAudit.php' => 'Shop audit',
    '/pages/ShopReportLogs.php' => 'Shop logs',
    '/pages/ShopBillView.php' => 'Shop bill',
    '/pages/ShopBillPrint.php' => 'Print shop bill',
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
    || str_starts_with($path, '/pages/PaymentVoucher')
    || str_starts_with($path, '/pages/Shop')
    || $path === '/pages/ScoutShop.php';
$isFinancePrintMode = isset($_GET['print']);
// Pages that render <header class="finance-hero"> own Hero → FinanceNav order themselves.
$financeHeroOwnNavPages = [
    '/pages/Finance.php',
    '/pages/FinanceCashBank.php',
    '/pages/FinanceCoa.php',
    '/pages/FinanceJournal.php',
    '/pages/FinanceTrialBalance.php',
    '/pages/FinanceCheques.php',
    '/pages/FinanceBankImport.php',
    '/pages/FinanceInventory.php',
    '/pages/FinanceAssets.php',
    '/pages/FinanceAssetView.php',
    '/pages/FinanceAssetDepreciation.php',
    '/pages/FinanceAssetRevaluation.php',
    '/pages/FinanceSuppliers.php',
    '/pages/FinancePurchaseOrders.php',
    '/pages/FinancePoView.php',
    '/pages/FinanceGit.php',
    '/pages/FinanceGrn.php',
    '/pages/FinanceSupplierInvoices.php',
    '/pages/FinanceThreeWayMatch.php',
    '/pages/FinanceEdiImport.php',
    '/pages/FinanceIntegrity.php',
    '/pages/FinanceBankAccount.php',
    '/pages/FinanceSettings.php',
    '/pages/ScoutShop.php',
    '/pages/ShopCashiers.php',
    '/pages/ShopCashier.php',
    '/pages/ShopOrders.php',
    '/pages/ShopDeliveries.php',
    '/pages/ShopAccounts.php',
    '/pages/ShopPosSession.php',
    '/pages/ShopReports.php',
    '/pages/ShopReportDaily.php',
    '/pages/ShopReportPl.php',
    '/pages/ShopReportStock.php',
    '/pages/ShopAudit.php',
    '/pages/ShopReportLogs.php',
    '/pages/ShopBillView.php',
    '/pages/ShopBillPrint.php',
];
$injectFinanceHubChrome = $isFinanceRoute
    && !$isFinancePrintMode
    && !in_array($path, $financeHeroOwnNavPages, true);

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
            <a class="<?php echo $active('/') ? 'is-active' : ''; ?>" href="/" title="Dashboard"><?php echo $navIco('dashboard'); ?> Dashboard</a>
            <?php endif; ?>
            <?php if ($canViewScouts): ?>
            <a class="<?php echo $active('/pages/Scout.php') || $active('/pages/UpdateScout.php') || $active('/pages/IssuePin.php') || $active('/pages/BulkRegisterScouts.php') ? 'is-active' : ''; ?>" href="/pages/Scout.php" title="Scout records"><?php echo $navIco('scouts'); ?> Scout records</a>
            <?php if ($accessLevel === 'leader'): ?>
            <a class="<?php echo $active('/pages/CensusMembersForm.php') ? 'is-active' : ''; ?>" href="/pages/CensusMembersForm.php" title="Census form"><?php echo $navIco('scouts'); ?> Census form</a>
            <?php endif; ?>
            <?php endif; ?>
            <?php if ($canWrite): ?>
                <div class="sidebar-label">Membership</div>
                <a class="<?php echo $active('/pages/CreateScout.php') || $active('/pages/BulkRegisterScouts.php') ? 'is-active' : ''; ?>" href="/pages/CreateScout.php" title="Register scout"><?php echo $navIco('register'); ?> Register scout</a>
            <?php endif; ?>
            <?php if ($canCatalogue || $canEditProgress || $canExaminers || $canEventsManage || (!$canWrite && $canMarkAttendance)): ?>
                <div class="sidebar-label">Programme</div>
                <?php if ($canCatalogue): ?>
                <a class="<?php echo $active('/pages/Awards.php') ? 'is-active' : ''; ?>" href="/pages/Awards.php" title="Award catalogue"><?php echo $navIco('award'); ?> Award catalogue</a>
                <a class="<?php echo $active('/pages/Proficiencies.php') ? 'is-active' : ''; ?>" href="/pages/Proficiencies.php" title="Proficiencies"><?php echo $navIco('badge'); ?> Proficiencies</a>
                <?php endif; ?>
                <?php if ($canEditProgress): ?>
                <a class="<?php echo $active('/pages/AssignAward.php') || $active('/pages/AssignProficiency.php') || $active('/pages/EditProgress.php') ? 'is-active' : ''; ?>" href="/pages/AssignAward.php" title="Assign award / badge"><?php echo $navIco('assign'); ?> Assign award / badge</a>
                <?php endif; ?>
                <?php if ($accessLevel === 'leader'): ?>
                <a class="<?php echo $active('/pages/AwardRequest.php') || $active('/pages/AwardRequestPrint.php') ? 'is-active' : ''; ?>" href="/pages/AwardRequest.php" title="Award requests"><?php echo $navIco('assign'); ?> Award requests</a>
                <?php endif; ?>
                <?php if ($accessLevel === 'badge_secretary' || $isPortalAdmin): ?>
                <a class="<?php echo $active('/pages/AwardRequests.php') || $active('/pages/AwardRequestReview.php') ? 'is-active' : ''; ?>" href="/pages/AwardRequests.php" title="Award requests"><?php echo $navIco('assign'); ?> Award requests</a>
                <?php endif; ?>
                <?php if ($canExaminers): ?>
                <a class="<?php echo $active('/pages/BadgeExaminers.php') ? 'is-active' : ''; ?>" href="/pages/BadgeExaminers.php" title="Badge examiners"><?php echo $navIco('examiner'); ?> Badge examiners</a>
                <?php endif; ?>
                <?php if ($canEventsManage || $canMarkAttendance): ?>
                <a class="<?php echo $active('/pages/Events.php') || $active('/pages/EventAttendance.php') ? 'is-active' : ''; ?>" href="/pages/Events.php" title="<?php echo $canEventsManage ? 'Events' : 'Event attendance'; ?>"><?php echo $navIco('events'); ?> <?php echo $canEventsManage ? 'Events' : 'Event attendance'; ?></a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canProgressLog): ?>
                <div class="sidebar-label">Audit</div>
                <a class="<?php echo $active('/pages/ProgressLog.php') ? 'is-active' : ''; ?>" href="/pages/ProgressLog.php" title="Progress log"><?php echo $navIco('report'); ?> Progress log</a>
            <?php endif; ?>
            <?php if ($canViewScouts): ?>
            <div class="sidebar-label">Reports</div>
            <a class="<?php echo $active('/pages/ScoutReport.php') ? 'is-active' : ''; ?>" href="/pages/ScoutReport.php" title="Scout report"><?php echo $navIco('report'); ?> Scout report</a>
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
                <a class="<?php echo $active('/pages/Finance.php') || str_starts_with($path, '/pages/Finance') || str_starts_with($path, '/pages/Census') || str_starts_with($path, '/pages/Invoice') || str_starts_with($path, '/pages/CreditNote') || str_starts_with($path, '/pages/Payment') || str_starts_with($path, '/pages/Shop') || $path === '/pages/ScoutShop.php' ? 'is-active' : ''; ?>" href="/pages/Finance.php" title="Finance Hub"><?php echo $navIco('finance'); ?> Finance Hub</a>
                <?php if (!role_is_admin($role)): ?>
                    <a class="<?php echo $active('/pages/CensusUnpaid.php') ? 'is-active' : ''; ?>" href="/pages/CensusUnpaid.php" title="Census unpaid"><?php echo $navIco('scouts'); ?> Census unpaid</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($isPortalAdmin): ?>
                <div class="sidebar-label">Administration</div>
                <a class="<?php echo $active('/pages/StaffAccess.php') ? 'is-active' : ''; ?>" href="/pages/StaffAccess.php" title="Staff access"><?php echo $navIco('examiner'); ?> Staff access</a>
                <a class="<?php echo $active('/pages/Integrity.php') ? 'is-active' : ''; ?>" href="/pages/Integrity.php" title="System integrity"><?php echo $navIco('integrity'); ?> System integrity</a>
                <a class="<?php echo $active('/pages/SystemBackup.php') ? 'is-active' : ''; ?>" href="/pages/SystemBackup.php" title="System backup"><?php echo $navIco('integrity'); ?> System backup</a>
            <?php endif; ?>
            <?php if ($isPortalAdmin || ($accessLevel === 'district' && $canDashboard)): ?>
            <div class="sidebar-label">District</div>
            <a href="<?php echo htmlspecialchars(rtrim(WDB_LEADERS_URL, '/') . '/sign-in', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="Leaders &amp; warrants"><?php echo $navIco('external'); ?> Leaders &amp; warrants</a>
            <?php endif; ?>
        </nav>
    </aside>

    <header class="mast">
        <div class="mast-left">
            <button type="button" class="nav-toggle" data-nav-toggle aria-label="Collapse sidebar" title="Collapse sidebar" aria-expanded="true"><?php echo ks_nav_icon('panel-left-close'); ?></button>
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
        <?php if (!empty($injectFinanceHubChrome)): ?>
        <div class="container mt-4 mb-0 finance-hub-chrome no-print">
          <?php include __DIR__ . '/FinanceNav.php'; ?>
          <?php
          $injectBase = basename($path);
          if (in_array($injectBase, ['FinanceBankRecon.php', 'FinanceCashBank.php', 'FinanceCheques.php', 'FinanceBankImport.php'], true)) {
              include __DIR__ . '/CashBankSubNav.php';
          }
          ?>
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
                    <a class="mast-dropdown-item" href="/pages/ScoutAwardRequest.php">Request a badge</a>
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
<?php unset($role, $isStaff, $canWrite, $canCatalogue, $canExaminers, $canEventsManage, $accessLevel, $canEditProgress, $canMarkAttendance, $canProgressLog, $canDashboard, $canViewScouts, $isPortalAdmin, $accessShort, $path, $active, $userLabel, $userInitial, $staffPhotoUrl, $pageTitles, $mastPageTitle, $mastNotices, $noticeCount, $isFinanceRoute, $isFinancePrintMode, $financeHeroOwnNavPages, $injectFinanceHubChrome); ?>
