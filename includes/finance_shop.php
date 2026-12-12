<?php
/**
 * Scout Shop: orders, POS sales, cashiers, drawer sessions, delivery, report helpers.
 */

function ensure_finance_shop_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (function_exists('ensure_finance_schema')) {
        ensure_finance_schema($conn);
    }
    if (function_exists('ensure_finance_coa_schema')) {
        ensure_finance_coa_schema($conn);
    }
    if (function_exists('ensure_finance_inventory_schema')) {
        ensure_finance_inventory_schema($conn);
    }
    if (function_exists('ensure_finance_cheques_schema')) {
        ensure_finance_cheques_schema($conn);
    }

    foreach ([
        "CREATE TABLE IF NOT EXISTS `shop_cashier` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `wdb_user_id` INT UNSIGNED NULL,
          `display_name` VARCHAR(150) NOT NULL,
          `pin_hash` VARCHAR(255) NOT NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `registered_by` VARCHAR(80) NULL,
          `registered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_sc_user` (`wdb_user_id`),
          KEY `idx_sc_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_cashier_attendance` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `cashier_id` INT UNSIGNED NOT NULL,
          `check_in_at` DATETIME NOT NULL,
          `check_out_at` DATETIME NULL,
          `device_note` VARCHAR(120) NOT NULL DEFAULT '',
          PRIMARY KEY (`id`),
          KEY `idx_sca_cashier` (`cashier_id`,`check_in_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_pos_session` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `session_no` VARCHAR(40) NOT NULL,
          `business_date` DATE NOT NULL,
          `cashier_id` INT UNSIGNED NOT NULL,
          `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
          `opening_float` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `opening_counted_at` DATETIME NULL,
          `closing_counted_cash` DECIMAL(12,2) NULL,
          `expected_cash` DECIMAL(12,2) NULL,
          `over_short` DECIMAL(12,2) NULL,
          `closing_notes` VARCHAR(255) NOT NULL DEFAULT '',
          `closed_at` DATETIME NULL,
          `closed_by` VARCHAR(80) NULL,
          `opened_by` VARCHAR(80) NULL,
          `opened_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_sps_no` (`session_no`),
          KEY `idx_sps_cashier` (`cashier_id`,`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_pos_login` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `cashier_id` INT UNSIGNED NOT NULL,
          `logged_in_at` DATETIME NOT NULL,
          `logged_out_at` DATETIME NULL,
          `session_id` INT UNSIGNED NULL,
          `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
          `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
          `last_activity_at` DATETIME NULL,
          PRIMARY KEY (`id`),
          KEY `idx_spl_cashier` (`cashier_id`,`logged_out_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_pos_cash_movement` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `session_id` INT UNSIGNED NOT NULL,
          `movement_type` ENUM('top_up','drop','payout') NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL,
          `reason` VARCHAR(255) NOT NULL DEFAULT '',
          `journal_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_spcm_session` (`session_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_order` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `order_no` VARCHAR(40) NOT NULL,
          `order_date` DATE NOT NULL,
          `scout_ref` INT UNSIGNED NULL,
          `customer_name` VARCHAR(200) NOT NULL DEFAULT '',
          `customer_phone` VARCHAR(40) NOT NULL DEFAULT '',
          `fulfilment` ENUM('pickup','delivery') NOT NULL DEFAULT 'pickup',
          `status` ENUM('pending','reserved','paid','fulfilled','cancelled') NOT NULL DEFAULT 'pending',
          `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `discount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `delivery_fee` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          `sale_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_so_no` (`order_no`),
          KEY `idx_so_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_order_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `order_id` INT UNSIGNED NOT NULL,
          `item_id` INT UNSIGNED NOT NULL,
          `qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `list_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `discount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `net_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `line_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_sol_order` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_sale` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `bill_no` VARCHAR(40) NOT NULL,
          `sale_date` DATE NOT NULL,
          `business_date` DATE NOT NULL,
          `cashier_id` INT UNSIGNED NOT NULL,
          `session_id` INT UNSIGNED NOT NULL,
          `order_id` INT UNSIGNED NULL,
          `customer_name` VARCHAR(200) NOT NULL DEFAULT '',
          `customer_address` VARCHAR(255) NOT NULL DEFAULT '',
          `customer_contact` VARCHAR(80) NOT NULL DEFAULT '',
          `tender` ENUM('cash','shop_bank','cheque') NOT NULL DEFAULT 'cash',
          `cheque_id` INT UNSIGNED NULL,
          `cheque_no` VARCHAR(40) NOT NULL DEFAULT '',
          `cheque_bank` VARCHAR(120) NOT NULL DEFAULT '',
          `cheque_date` DATE NULL,
          `cheque_drawer` VARCHAR(200) NOT NULL DEFAULT '',
          `bank_ref` VARCHAR(80) NOT NULL DEFAULT '',
          `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `discount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `cogs_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `status` ENUM('posted','void') NOT NULL DEFAULT 'posted',
          `void_reason` VARCHAR(255) NULL,
          `journal_sale_id` INT UNSIGNED NULL,
          `journal_cogs_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_ss_bill` (`bill_no`),
          KEY `idx_ss_session` (`session_id`),
          KEY `idx_ss_date` (`business_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_sale_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `sale_id` INT UNSIGNED NOT NULL,
          `item_id` INT UNSIGNED NOT NULL,
          `qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `list_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `discount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `net_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `line_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `cogs` DECIMAL(12,2) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_ssl_sale` (`sale_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `shop_delivery` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `order_id` INT UNSIGNED NOT NULL,
          `address_snapshot` VARCHAR(255) NOT NULL DEFAULT '',
          `phone` VARCHAR(40) NOT NULL DEFAULT '',
          `courier_name` VARCHAR(120) NOT NULL DEFAULT '',
          `courier_ref` VARCHAR(80) NOT NULL DEFAULT '',
          `fee` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `status` ENUM('pending','dispatched','delivered','failed','returned') NOT NULL DEFAULT 'pending',
          `dispatched_at` DATETIME NULL,
          `delivered_at` DATETIME NULL,
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`id`),
          KEY `idx_sd_order` (`order_id`),
          KEY `idx_sd_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }

    // Incoming buyer cheques on POS (not Scout Shop cheque-book issues)
    foreach ([
        'cheque_no' => "ALTER TABLE `shop_sale` ADD COLUMN `cheque_no` VARCHAR(40) NOT NULL DEFAULT '' AFTER `cheque_id`",
        'cheque_bank' => "ALTER TABLE `shop_sale` ADD COLUMN `cheque_bank` VARCHAR(120) NOT NULL DEFAULT '' AFTER `cheque_no`",
        'cheque_date' => "ALTER TABLE `shop_sale` ADD COLUMN `cheque_date` DATE NULL AFTER `cheque_bank`",
        'cheque_drawer' => "ALTER TABLE `shop_sale` ADD COLUMN `cheque_drawer` VARCHAR(200) NOT NULL DEFAULT '' AFTER `cheque_date`",
        'bank_ref' => "ALTER TABLE `shop_sale` ADD COLUMN `bank_ref` VARCHAR(80) NOT NULL DEFAULT '' AFTER `cheque_drawer`",
        'customer_address' => "ALTER TABLE `shop_sale` ADD COLUMN `customer_address` VARCHAR(255) NOT NULL DEFAULT '' AFTER `customer_name`",
        'customer_contact' => "ALTER TABLE `shop_sale` ADD COLUMN `customer_contact` VARCHAR(80) NOT NULL DEFAULT '' AFTER `customer_address`",
    ] as $col => $alter) {
        if (function_exists('column_exists') && !column_exists($conn, 'shop_sale', $col)) {
            @$conn->query($alter);
        }
    }

    if (finance_setting($conn, 'shop_pos_idle_minutes', '') === '') {
        finance_setting_set($conn, 'shop_pos_idle_minutes', '15', 'system', false);
    }
}

/* ---------- Cashiers ---------- */

function shop_cashier_list(mysqli $conn, bool $activeOnly = true): array
{
    ensure_finance_shop_schema($conn);
    $sql = 'SELECT id, wdb_user_id, display_name, is_active, registered_by, registered_at FROM shop_cashier';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY display_name';
    $rows = [];
    $res = @$conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

function shop_cashier_get(mysqli $conn, int $id): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM shop_cashier WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

/** @return array{ok:bool,id?:int,error?:string} */
function shop_cashier_register(mysqli $conn, string $displayName, string $pin, ?int $wdbUserId = null): array
{
    ensure_finance_shop_schema($conn);
    $displayName = substr(trim($displayName), 0, 150);
    if ($displayName === '' || strlen($pin) < 4) {
        return ['ok' => false, 'error' => 'Display name and PIN (min 4) are required.'];
    }
    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $by = finance_actor();
    $wdbSql = ($wdbUserId && $wdbUserId > 0) ? (string) (int) $wdbUserId : 'NULL';
    $sql = 'INSERT INTO shop_cashier (wdb_user_id, display_name, pin_hash, is_active, registered_by) VALUES ('
        . $wdbSql . ','
        . '\'' . $conn->real_escape_string($displayName) . '\','
        . '\'' . $conn->real_escape_string($hash) . '\',1,'
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not register cashier.'];
    }
    $id = (int) $conn->insert_id;
    finance_audit($conn, 'shop.cashier.register', 'shop_cashier', $id, ['name' => $displayName]);
    return ['ok' => true, 'id' => $id];
}

/** @return array{ok:bool,error?:string} */
function shop_cashier_set_pin(mysqli $conn, int $cashierId, string $pin): array
{
    ensure_finance_shop_schema($conn);
    if (strlen($pin) < 4) {
        return ['ok' => false, 'error' => 'PIN must be at least 4 characters.'];
    }
    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE shop_cashier SET pin_hash = ? WHERE id = ?');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not update PIN.'];
    }
    $stmt->bind_param('si', $hash, $cashierId);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update PIN.'];
    }
    finance_audit($conn, 'shop.cashier.pin_reset', 'shop_cashier', $cashierId, null);
    return ['ok' => true];
}

function shop_cashier_verify_pin(mysqli $conn, int $cashierId, string $pin): bool
{
    $c = shop_cashier_get($conn, $cashierId);
    if (!$c || !(int) $c['is_active']) {
        return false;
    }
    return password_verify($pin, (string) $c['pin_hash']);
}

/** @return array{ok:bool,attendance_id?:int,error?:string} */
function shop_cashier_check_in(mysqli $conn, int $cashierId, string $deviceNote = ''): array
{
    ensure_finance_shop_schema($conn);
    $c = shop_cashier_get($conn, $cashierId);
    if (!$c || !(int) $c['is_active']) {
        return ['ok' => false, 'error' => 'Cashier not active.'];
    }
    $open = shop_cashier_open_attendance($conn, $cashierId);
    if ($open) {
        return ['ok' => false, 'error' => 'Already checked in.', 'attendance_id' => (int) $open['id']];
    }
    $deviceNote = substr(trim($deviceNote), 0, 120);
    $stmt = $conn->prepare(
        'INSERT INTO shop_cashier_attendance (cashier_id, check_in_at, device_note) VALUES (?, NOW(), ?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not check in.'];
    }
    $stmt->bind_param('is', $cashierId, $deviceNote);
    $stmt->execute();
    $aid = (int) $stmt->insert_id;
    $stmt->close();
    finance_audit($conn, 'shop.cashier.check_in', 'shop_cashier', $cashierId, ['attendance_id' => $aid]);
    return ['ok' => true, 'attendance_id' => $aid];
}

/** @return array{ok:bool,error?:string} */
function shop_cashier_check_out(mysqli $conn, int $cashierId): array
{
    ensure_finance_shop_schema($conn);
    $open = shop_cashier_open_attendance($conn, $cashierId);
    if (!$open) {
        return ['ok' => false, 'error' => 'Not checked in.'];
    }
    $conn->query(
        'UPDATE shop_cashier_attendance SET check_out_at = NOW() WHERE id = ' . (int) $open['id']
    );
    finance_audit($conn, 'shop.cashier.check_out', 'shop_cashier', $cashierId, ['attendance_id' => (int) $open['id']]);
    return ['ok' => true];
}

function shop_cashier_open_attendance(mysqli $conn, int $cashierId): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare(
        'SELECT * FROM shop_cashier_attendance WHERE cashier_id = ? AND check_out_at IS NULL
         ORDER BY id DESC LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $cashierId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

/* ---------- POS login / session ---------- */

function shop_pos_idle_minutes(mysqli $conn): int
{
    return max(1, (int) finance_setting($conn, 'shop_pos_idle_minutes', '15'));
}

/** @return array{ok:bool,login_id?:int,error?:string} */
function shop_pos_login(mysqli $conn, int $cashierId, string $pin, ?int $sessionId = null): array
{
    ensure_finance_shop_schema($conn);
    if (!shop_cashier_verify_pin($conn, $cashierId, $pin)) {
        return ['ok' => false, 'error' => 'Invalid PIN.'];
    }
    if (!shop_cashier_open_attendance($conn, $cashierId)) {
        return ['ok' => false, 'error' => 'Check in before POS login.'];
    }
    // Close any dangling open login
    $conn->query(
        'UPDATE shop_pos_login SET logged_out_at = NOW() WHERE cashier_id = ' . (int) $cashierId
        . ' AND logged_out_at IS NULL'
    );
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $sessSql = ($sessionId && $sessionId > 0) ? (string) (int) $sessionId : 'NULL';
    $sql = 'INSERT INTO shop_pos_login (cashier_id, logged_in_at, session_id, ip_address, user_agent, last_activity_at) VALUES ('
        . (int) $cashierId . ', NOW(), ' . $sessSql . ','
        . '\'' . $conn->real_escape_string($ip) . '\','
        . '\'' . $conn->real_escape_string($ua) . '\', NOW())';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not open POS login.'];
    }
    $lid = (int) $conn->insert_id;
    finance_audit($conn, 'shop.pos.login', 'shop_pos_login', $lid, ['cashier_id' => $cashierId]);
    return ['ok' => true, 'login_id' => $lid];
}

/** @return array{ok:bool,error?:string} */
function shop_pos_logout(mysqli $conn, int $cashierId): array
{
    ensure_finance_shop_schema($conn);
    $conn->query(
        'UPDATE shop_pos_login SET logged_out_at = NOW() WHERE cashier_id = ' . (int) $cashierId
        . ' AND logged_out_at IS NULL'
    );
    finance_audit($conn, 'shop.pos.logout', 'shop_cashier', $cashierId, null);
    return ['ok' => true];
}

function shop_pos_active_login(mysqli $conn, int $cashierId): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare(
        'SELECT * FROM shop_pos_login WHERE cashier_id = ? AND logged_out_at IS NULL ORDER BY id DESC LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $cashierId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return null;
    }
    $idle = shop_pos_idle_minutes($conn);
    $last = $row['last_activity_at'] ?: $row['logged_in_at'];
    if ($last && (time() - strtotime($last)) > ($idle * 60)) {
        $conn->query('UPDATE shop_pos_login SET logged_out_at = NOW() WHERE id = ' . (int) $row['id']);
        finance_audit($conn, 'shop.pos.idle_logout', 'shop_pos_login', (int) $row['id'], null);
        return null;
    }
    $conn->query('UPDATE shop_pos_login SET last_activity_at = NOW() WHERE id = ' . (int) $row['id']);
    return $row;
}

/** @return array{ok:bool,id?:int,session_no?:string,error?:string} */
function shop_pos_session_open(mysqli $conn, int $cashierId, string $businessDate, float $openingFloat): array
{
    ensure_finance_shop_schema($conn);
    if (!valid_date($businessDate)) {
        return ['ok' => false, 'error' => 'Invalid business date.'];
    }
    if (!shop_cashier_open_attendance($conn, $cashierId)) {
        return ['ok' => false, 'error' => 'Cashier must be checked in.'];
    }
    if (!shop_pos_active_login($conn, $cashierId)) {
        return ['ok' => false, 'error' => 'POS login required.'];
    }
    $existing = shop_pos_session_open_for_cashier($conn, $cashierId);
    if ($existing) {
        return ['ok' => false, 'error' => 'An open drawer session already exists.', 'id' => (int) $existing['id']];
    }
    $openingFloat = round(max(0, $openingFloat), 2);
    $sessionNo = finance_next_doc_no($conn, 'KS-POS', 'shop_pos_session', 'session_no');
    $by = finance_actor();
    $sql = 'INSERT INTO shop_pos_session
        (session_no, business_date, cashier_id, status, opening_float, opening_counted_at, opened_by) VALUES ('
        . '\'' . $conn->real_escape_string($sessionNo) . '\','
        . '\'' . $conn->real_escape_string($businessDate) . '\','
        . (int) $cashierId . ',\'open\','
        . (float) $openingFloat . ', NOW(),'
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not open drawer session.'];
    }
    $sid = (int) $conn->insert_id;
    finance_audit($conn, 'shop.pos.session_open', 'shop_pos_session', $sid, [
        'session_no' => $sessionNo,
        'opening_float' => $openingFloat,
    ]);
    return ['ok' => true, 'id' => $sid, 'session_no' => $sessionNo];
}

function shop_pos_session_open_for_cashier(mysqli $conn, int $cashierId): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare(
        "SELECT * FROM shop_pos_session WHERE cashier_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $cashierId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function shop_pos_session_expected_cash(mysqli $conn, int $sessionId): float
{
    ensure_finance_shop_schema($conn);
    $sess = null;
    $stmt = $conn->prepare('SELECT * FROM shop_pos_session WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $sess = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if (!$sess) {
        return 0.0;
    }
    $expected = (float) $sess['opening_float'];
    $sr = @$conn->query(
        "SELECT COALESCE(SUM(total),0) AS t FROM shop_sale
         WHERE session_id = " . (int) $sessionId . " AND status = 'posted' AND tender = 'cash'"
    );
    if ($sr && ($r = $sr->fetch_assoc())) {
        $expected += (float) $r['t'];
    }
    if ($sr) {
        $sr->free();
    }
    $mr = @$conn->query(
        'SELECT movement_type, COALESCE(SUM(amount),0) AS t FROM shop_pos_cash_movement
         WHERE session_id = ' . (int) $sessionId . ' GROUP BY movement_type'
    );
    while ($mr && ($m = $mr->fetch_assoc())) {
        if ($m['movement_type'] === 'top_up') {
            $expected += (float) $m['t'];
        } else {
            $expected -= (float) $m['t'];
        }
    }
    if ($mr) {
        $mr->free();
    }
    return round($expected, 2);
}

/** @return array{ok:bool,expected?:float,over_short?:float,error?:string} */
function shop_pos_session_close(mysqli $conn, int $sessionId, float $closingCounted, string $notes = ''): array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare("SELECT * FROM shop_pos_session WHERE id = ? AND status = 'open' LIMIT 1");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Open session not found.'];
    }
    $stmt->bind_param('i', $sessionId);
    $stmt->execute();
    $res = $stmt->get_result();
    $sess = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$sess) {
        return ['ok' => false, 'error' => 'Open session not found.'];
    }
    $expected = shop_pos_session_expected_cash($conn, $sessionId);
    $closingCounted = round($closingCounted, 2);
    $overShort = round($closingCounted - $expected, 2);
    $notes = substr(trim($notes), 0, 255);
    $by = finance_actor();
    $up = $conn->prepare(
        "UPDATE shop_pos_session SET status='closed', closing_counted_cash=?, expected_cash=?,
         over_short=?, closing_notes=?, closed_at=NOW(), closed_by=? WHERE id=?"
    );
    if (!$up) {
        return ['ok' => false, 'error' => 'Could not close session.'];
    }
    $up->bind_param('dddssi', $closingCounted, $expected, $overShort, $notes, $by, $sessionId);
    $ok = $up->execute();
    $up->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not close session.'];
    }
    finance_audit($conn, 'shop.pos.session_close', 'shop_pos_session', $sessionId, [
        'expected' => $expected,
        'counted' => $closingCounted,
        'over_short' => $overShort,
    ]);
    return ['ok' => true, 'expected' => $expected, 'over_short' => $overShort];
}

/** @return array{ok:bool,id?:int,error?:string} */
function shop_pos_cash_movement_add(
    mysqli $conn,
    int $sessionId,
    string $type,
    float $amount,
    string $reason = '',
    bool $postJeDrop = true
): array {
    ensure_finance_shop_schema($conn);
    if (!in_array($type, ['top_up', 'drop', 'payout'], true)) {
        return ['ok' => false, 'error' => 'Invalid movement type.'];
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    $stmt = $conn->prepare("SELECT * FROM shop_pos_session WHERE id = ? AND status = 'open' LIMIT 1");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Open session not found.'];
    }
    $stmt->bind_param('i', $sessionId);
    $stmt->execute();
    $res = $stmt->get_result();
    $sess = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$sess) {
        return ['ok' => false, 'error' => 'Open session not found.'];
    }
    $reason = substr(trim($reason), 0, 255);
    $by = finance_actor();
    $jid = null;
    if ($type === 'drop' && $postJeDrop) {
        $je = finance_journal_post($conn, $sess['business_date'], 'shop', 'Cash drop ' . $sess['session_no'], [
            ['coa_code' => '1150', 'debit' => $amount, 'credit' => 0],
            ['coa_code' => '1050', 'debit' => 0, 'credit' => $amount],
        ], 'shop_pos_session', $sessionId);
        if (!empty($je['ok'])) {
            $jid = (int) $je['id'];
        }
    }
    $jidSql = $jid !== null ? (string) $jid : 'NULL';
    $sql = 'INSERT INTO shop_pos_cash_movement (session_id, movement_type, amount, reason, journal_id, recorded_by) VALUES ('
        . (int) $sessionId . ','
        . '\'' . $conn->real_escape_string($type) . '\','
        . (float) $amount . ','
        . '\'' . $conn->real_escape_string($reason) . '\','
        . $jidSql . ','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not record cash movement.'];
    }
    $mid = (int) $conn->insert_id;
    finance_audit($conn, 'shop.pos.cash_' . $type, 'shop_pos_cash_movement', $mid, ['amount' => $amount]);
    return ['ok' => true, 'id' => $mid];
}

function shop_pos_can_sell(mysqli $conn, int $cashierId): array
{
    ensure_finance_shop_schema($conn);
    if (!shop_cashier_open_attendance($conn, $cashierId)) {
        return ['ok' => false, 'error' => 'Cashier is not checked in.'];
    }
    if (!shop_pos_active_login($conn, $cashierId)) {
        return ['ok' => false, 'error' => 'POS login required (or idle timeout).'];
    }
    $sess = shop_pos_session_open_for_cashier($conn, $cashierId);
    if (!$sess) {
        return ['ok' => false, 'error' => 'Open a drawer session before selling.'];
    }
    return ['ok' => true, 'session' => $sess];
}

/* ---------- Sales ---------- */

/**
 * Post a shop sale. $lines = [{item_id, qty, list_price?, discount?, net_price?}]
 * Tender cash|shop_bank|cheque. Cheque tender stores buyer cheque details only
 * (no Scout Shop cheque-book issue / sequence).
 * @return array{ok:bool,id?:int,bill_no?:string,error?:string}
 */
function shop_sale_post(
    mysqli $conn,
    int $cashierId,
    array $lines,
    string $tender = 'cash',
    string $saleDate = '',
    string $customerName = '',
    ?int $orderId = null,
    array $chequeOpts = [],
    string $customerAddress = '',
    string $customerContact = ''
): array {
    ensure_finance_shop_schema($conn);
    $gate = shop_pos_can_sell($conn, $cashierId);
    if (empty($gate['ok'])) {
        return $gate;
    }
    /** @var array $sess */
    $sess = $gate['session'];
    $sessionId = (int) $sess['id'];
    $saleDate = $saleDate !== '' && valid_date($saleDate) ? $saleDate : date('Y-m-d');
    $businessDate = $sess['business_date'];
    if (!in_array($tender, ['cash', 'shop_bank', 'cheque'], true)) {
        return ['ok' => false, 'error' => 'Invalid tender type.'];
    }

    $customerName = substr(trim($customerName), 0, 200);
    $customerAddress = substr(trim($customerAddress), 0, 255);
    $customerContact = substr(trim($customerContact), 0, 80);

    $chequeNo = '';
    $chequeBank = '';
    $chequeDate = null;
    $chequeDrawer = '';
    $bankRef = '';
    if ($tender === 'cheque') {
        $chequeNo = substr(trim((string) ($chequeOpts['cheque_no'] ?? '')), 0, 40);
        $chequeBank = substr(trim((string) ($chequeOpts['cheque_bank'] ?? '')), 0, 120);
        $chequeDrawer = substr(trim((string) ($chequeOpts['cheque_drawer'] ?? '')), 0, 200);
        $rawDate = trim((string) ($chequeOpts['cheque_date'] ?? ''));
        $chequeDate = ($rawDate !== '' && valid_date($rawDate)) ? $rawDate : $saleDate;
        if ($chequeNo === '') {
            return ['ok' => false, 'error' => 'Cheque number is required for cheque payment.'];
        }
    } elseif ($tender === 'shop_bank') {
        $bankRef = substr(trim((string) ($chequeOpts['bank_ref'] ?? '')), 0, 80);
    }

    $clean = [];
    $subtotal = 0.0;
    $discountTotal = 0.0;
    $cogsTotal = 0.0;
    foreach ($lines as $ln) {
        $itemId = (int) ($ln['item_id'] ?? 0);
        $qty = round((float) ($ln['qty'] ?? 0), 3);
        if ($itemId < 1 || $qty <= 0) {
            continue;
        }
        $item = finance_inventory_item_get($conn, $itemId);
        if (!$item || !(int) $item['is_shop_item'] || !(int) $item['is_active']) {
            return ['ok' => false, 'error' => 'Invalid shop item #' . $itemId];
        }
        $list = isset($ln['list_price']) ? round((float) $ln['list_price'], 2) : finance_inventory_net_sell_price($item);
        // If list_price not provided, use catalog sell_price then apply promo into net
        if (!isset($ln['list_price'])) {
            $list = round((float) $item['sell_price'], 2);
        }
        $net = isset($ln['net_price'])
            ? round((float) $ln['net_price'], 2)
            : (isset($ln['discount'])
                ? round($list - (float) $ln['discount'], 2)
                : finance_inventory_net_sell_price(array_merge($item, ['sell_price' => $list])));
        $disc = round(max(0, $list - $net), 2);
        $lineTotal = round($net * $qty, 2);
        $unitCost = round((float) $item['unit_cost'], 4);
        $cogs = round($unitCost * $qty, 2);
        $subtotal = round($subtotal + ($list * $qty), 2);
        $discountTotal = round($discountTotal + ($disc * $qty), 2);
        $cogsTotal = round($cogsTotal + $cogs, 2);
        $clean[] = [
            'item_id' => $itemId,
            'qty' => $qty,
            'list_price' => $list,
            'discount' => $disc,
            'net_price' => $net,
            'line_total' => $lineTotal,
            'unit_cost' => $unitCost,
            'cogs' => $cogs,
            'inventory_coa' => $item['inventory_coa'] ?: '1250',
        ];
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'Add at least one sale line.'];
    }
    $total = round($subtotal - $discountTotal, 2);
    $billNo = finance_next_doc_no($conn, 'KS-SB', 'shop_sale', 'bill_no');
    $by = finance_actor();

    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
            if (function_exists('finance_coa_outer_tx_begin')) {
                finance_coa_outer_tx_begin();
            }
        }
        $orderSql = ($orderId && $orderId > 0) ? (string) (int) $orderId : 'NULL';
        $chequeDateSql = $chequeDate !== null
            ? '\'' . $conn->real_escape_string($chequeDate) . '\''
            : 'NULL';
        $sql = 'INSERT INTO shop_sale
            (bill_no, sale_date, business_date, cashier_id, session_id, order_id,
             customer_name, customer_address, customer_contact, tender, cheque_id,
             cheque_no, cheque_bank, cheque_date, cheque_drawer, bank_ref,
             subtotal, discount, total, cogs_total, status, recorded_by) VALUES ('
            . '\'' . $conn->real_escape_string($billNo) . '\','
            . '\'' . $conn->real_escape_string($saleDate) . '\','
            . '\'' . $conn->real_escape_string($businessDate) . '\','
            . (int) $cashierId . ','
            . (int) $sessionId . ','
            . $orderSql . ','
            . '\'' . $conn->real_escape_string($customerName) . '\','
            . '\'' . $conn->real_escape_string($customerAddress) . '\','
            . '\'' . $conn->real_escape_string($customerContact) . '\','
            . '\'' . $conn->real_escape_string($tender) . '\','
            . 'NULL,'
            . '\'' . $conn->real_escape_string($chequeNo) . '\','
            . '\'' . $conn->real_escape_string($chequeBank) . '\','
            . $chequeDateSql . ','
            . '\'' . $conn->real_escape_string($chequeDrawer) . '\','
            . '\'' . $conn->real_escape_string($bankRef) . '\','
            . (float) $subtotal . ','
            . (float) $discountTotal . ','
            . (float) $total . ','
            . (float) $cogsTotal . ',\'posted\','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not create sale.');
        }
        $saleId = (int) $conn->insert_id;

        foreach ($clean as $c) {
            $conn->query(
                'INSERT INTO shop_sale_line
                (sale_id, item_id, qty, list_price, discount, net_price, line_total, unit_cost, cogs) VALUES ('
                . (int) $saleId . ','
                . (int) $c['item_id'] . ','
                . (float) $c['qty'] . ','
                . (float) $c['list_price'] . ','
                . (float) $c['discount'] . ','
                . (float) $c['net_price'] . ','
                . (float) $c['line_total'] . ','
                . (float) $c['unit_cost'] . ','
                . (float) $c['cogs'] . ')'
            );
            $txn = finance_inventory_txn_post(
                $conn,
                (int) $c['item_id'],
                'sale',
                (float) $c['qty'],
                (float) $c['unit_cost'],
                'shop_sale',
                $saleId,
                'Sale ' . $billNo
            );
            if (empty($txn['ok'])) {
                throw new RuntimeException($txn['error'] ?? 'Stock update failed.');
            }
        }

        $drCoa = $tender === 'shop_bank' ? '1150' : '1050';
        if ($tender === 'cheque') {
            $drCoa = '1150'; // cheque receivable via shop bank pending clear
        }
        $jeSale = finance_journal_post($conn, $saleDate, 'shop', 'Sale ' . $billNo, [
            ['coa_code' => $drCoa, 'debit' => $total, 'credit' => 0],
            ['coa_code' => '4200', 'debit' => 0, 'credit' => $total],
        ], 'shop_sale', $saleId);
        if (empty($jeSale['ok'])) {
            throw new RuntimeException($jeSale['error'] ?? 'Sale journal failed.');
        }
        $jeCogs = null;
        if ($cogsTotal > 0.009) {
            $jeCogs = finance_journal_post($conn, $saleDate, 'shop', 'COGS ' . $billNo, [
                ['coa_code' => '5200', 'debit' => $cogsTotal, 'credit' => 0],
                ['coa_code' => '1250', 'debit' => 0, 'credit' => $cogsTotal],
            ], 'shop_sale', $saleId);
            if (empty($jeCogs['ok'])) {
                throw new RuntimeException($jeCogs['error'] ?? 'COGS journal failed.');
            }
        }
        $conn->query(
            'UPDATE shop_sale SET journal_sale_id = ' . (int) $jeSale['id']
            . ', journal_cogs_id = ' . ($jeCogs ? (int) $jeCogs['id'] : 'NULL')
            . ' WHERE id = ' . $saleId
        );

        if ($orderId && $orderId > 0) {
            $conn->query(
                "UPDATE shop_order SET status='fulfilled', sale_id=" . $saleId
                . ' WHERE id=' . (int) $orderId
            );
        }

        if ($started) {
            $conn->commit();
            if (function_exists('finance_coa_outer_tx_end')) {
                finance_coa_outer_tx_end();
            }
        }
        finance_audit($conn, 'shop.sale.post', 'shop_sale', $saleId, [
            'bill_no' => $billNo,
            'total' => $total,
            'tender' => $tender,
            'cheque_no' => $chequeNo !== '' ? $chequeNo : null,
        ]);
        return ['ok' => true, 'id' => $saleId, 'bill_no' => $billNo];
    } catch (Throwable $e) {
        if ($started) {
            $conn->rollback();
            if (function_exists('finance_coa_outer_tx_end')) {
                finance_coa_outer_tx_end();
            }
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/* ---------- Orders & delivery ---------- */

/**
 * Create scout order and optionally reserve stock.
 * @return array{ok:bool,id?:int,order_no?:string,error?:string}
 */
function shop_order_create(
    mysqli $conn,
    array $lines,
    string $fulfilment = 'pickup',
    string $customerName = '',
    string $customerPhone = '',
    ?int $scoutRef = null,
    string $notes = '',
    float $deliveryFee = 0.0,
    ?array $delivery = null,
    bool $reserveStock = true
): array {
    ensure_finance_shop_schema($conn);
    $fulfilment = $fulfilment === 'delivery' ? 'delivery' : 'pickup';
    $clean = [];
    $subtotal = 0.0;
    $discount = 0.0;
    foreach ($lines as $ln) {
        $itemId = (int) ($ln['item_id'] ?? 0);
        $qty = round((float) ($ln['qty'] ?? 0), 3);
        if ($itemId < 1 || $qty <= 0) {
            continue;
        }
        $item = finance_inventory_item_get($conn, $itemId);
        if (!$item || !(int) $item['is_shop_item']) {
            return ['ok' => false, 'error' => 'Invalid shop item.'];
        }
        $list = round((float) $item['sell_price'], 2);
        $net = finance_inventory_net_sell_price($item);
        $disc = round($list - $net, 2);
        $lt = round($net * $qty, 2);
        $subtotal = round($subtotal + $list * $qty, 2);
        $discount = round($discount + $disc * $qty, 2);
        $clean[] = [
            'item_id' => $itemId,
            'qty' => $qty,
            'list_price' => $list,
            'discount' => $disc,
            'net_price' => $net,
            'line_total' => $lt,
        ];
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'Add order lines.'];
    }
    $deliveryFee = $fulfilment === 'delivery' ? round(max(0, $deliveryFee), 2) : 0.0;
    $total = round($subtotal - $discount + $deliveryFee, 2);
    $orderNo = finance_next_doc_no($conn, 'KS-SO', 'shop_order', 'order_no');
    $by = finance_actor();
    $customerName = substr(trim($customerName), 0, 200);
    $customerPhone = substr(trim($customerPhone), 0, 40);
    $notes = substr(trim($notes), 0, 255);
    $orderDate = date('Y-m-d');
    $status = $reserveStock ? 'reserved' : 'pending';
    $scoutSql = ($scoutRef && $scoutRef > 0) ? (string) (int) $scoutRef : 'NULL';

    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
        }
        $sql = 'INSERT INTO shop_order
            (order_no, order_date, scout_ref, customer_name, customer_phone, fulfilment, status,
             subtotal, discount, delivery_fee, total, notes, recorded_by) VALUES ('
            . '\'' . $conn->real_escape_string($orderNo) . '\','
            . '\'' . $conn->real_escape_string($orderDate) . '\','
            . $scoutSql . ','
            . '\'' . $conn->real_escape_string($customerName) . '\','
            . '\'' . $conn->real_escape_string($customerPhone) . '\','
            . '\'' . $conn->real_escape_string($fulfilment) . '\','
            . '\'' . $conn->real_escape_string($status) . '\','
            . (float) $subtotal . ','
            . (float) $discount . ','
            . (float) $deliveryFee . ','
            . (float) $total . ','
            . '\'' . $conn->real_escape_string($notes) . '\','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not create order.');
        }
        $oid = (int) $conn->insert_id;
        foreach ($clean as $c) {
            $conn->query(
                'INSERT INTO shop_order_line
                (order_id, item_id, qty, list_price, discount, net_price, line_total) VALUES ('
                . (int) $oid . ','
                . (int) $c['item_id'] . ','
                . (float) $c['qty'] . ','
                . (float) $c['list_price'] . ','
                . (float) $c['discount'] . ','
                . (float) $c['net_price'] . ','
                . (float) $c['line_total'] . ')'
            );
            if ($reserveStock) {
                $txn = finance_inventory_txn_post(
                    $conn,
                    (int) $c['item_id'],
                    'order_reserve',
                    (float) $c['qty'],
                    null,
                    'shop_order',
                    $oid,
                    'Reserve ' . $orderNo
                );
                if (empty($txn['ok'])) {
                    throw new RuntimeException($txn['error'] ?? 'Could not reserve stock.');
                }
            }
        }
        if ($fulfilment === 'delivery') {
            $addr = substr(trim((string) ($delivery['address'] ?? '')), 0, 255);
            $phone = substr(trim((string) ($delivery['phone'] ?? $customerPhone)), 0, 40);
            if ($addr === '') {
                throw new RuntimeException('Delivery address is required.');
            }
            $conn->query(
                'INSERT INTO shop_delivery (order_id, address_snapshot, phone, fee, status) VALUES ('
                . (int) $oid . ','
                . '\'' . $conn->real_escape_string($addr) . '\','
                . '\'' . $conn->real_escape_string($phone) . '\','
                . (float) $deliveryFee . ',\'pending\')'
            );
        }
        if ($started) {
            $conn->commit();
        }
        finance_audit($conn, 'shop.order.create', 'shop_order', $oid, ['order_no' => $orderNo]);
        return ['ok' => true, 'id' => $oid, 'order_no' => $orderNo];
    } catch (Throwable $e) {
        if ($started) {
            $conn->rollback();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** @return array{ok:bool,error?:string} */
function shop_order_release_stock(mysqli $conn, int $orderId): array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM shop_order WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Order not found.'];
    }
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $res = $stmt->get_result();
    $order = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$order) {
        return ['ok' => false, 'error' => 'Order not found.'];
    }
    $lines = [];
    $lr = @$conn->query('SELECT * FROM shop_order_line WHERE order_id = ' . (int) $orderId);
    while ($lr && ($row = $lr->fetch_assoc())) {
        $lines[] = $row;
    }
    if ($lr) {
        $lr->free();
    }
    foreach ($lines as $ln) {
        finance_inventory_txn_post(
            $conn,
            (int) $ln['item_id'],
            'order_release',
            (float) $ln['qty'],
            null,
            'shop_order',
            $orderId,
            'Release ' . $order['order_no']
        );
    }
    $conn->query("UPDATE shop_order SET status='cancelled' WHERE id = " . (int) $orderId);
    finance_audit($conn, 'shop.order.release', 'shop_order', $orderId, null);
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function shop_delivery_update_status(
    mysqli $conn,
    int $deliveryId,
    string $status,
    string $courierName = '',
    string $courierRef = ''
): array {
    ensure_finance_shop_schema($conn);
    $allowed = ['pending', 'dispatched', 'delivered', 'failed', 'returned'];
    if (!in_array($status, $allowed, true)) {
        return ['ok' => false, 'error' => 'Invalid delivery status.'];
    }
    $extra = '';
    if ($status === 'dispatched') {
        $extra = ', dispatched_at = NOW()';
    } elseif ($status === 'delivered') {
        $extra = ', delivered_at = NOW()';
    }
    $courierName = substr(trim($courierName), 0, 120);
    $courierRef = substr(trim($courierRef), 0, 80);
    $sql = "UPDATE shop_delivery SET status='" . $conn->real_escape_string($status) . "'"
        . ($courierName !== '' ? ", courier_name='" . $conn->real_escape_string($courierName) . "'" : '')
        . ($courierRef !== '' ? ", courier_ref='" . $conn->real_escape_string($courierRef) . "'" : '')
        . $extra . ' WHERE id = ' . (int) $deliveryId;
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not update delivery.'];
    }
    finance_audit($conn, 'shop.delivery.' . $status, 'shop_delivery', $deliveryId, null);
    return ['ok' => true];
}

/* ---------- Report helpers ---------- */

function shop_report_daily_sales(mysqli $conn, string $businessDate): array
{
    ensure_finance_shop_schema($conn);
    $out = [
        'business_date' => $businessDate,
        'bill_count' => 0,
        'gross' => 0.0,
        'discounts' => 0.0,
        'net' => 0.0,
        'cogs' => 0.0,
        'cash' => 0.0,
        'shop_bank' => 0.0,
        'cheque' => 0.0,
        'void_count' => 0,
    ];
    if (!valid_date($businessDate)) {
        return $out;
    }
    $stmt = $conn->prepare(
        "SELECT status, tender,
            COUNT(*) AS cnt,
            COALESCE(SUM(subtotal),0) AS gross,
            COALESCE(SUM(discount),0) AS discounts,
            COALESCE(SUM(total),0) AS net,
            COALESCE(SUM(cogs_total),0) AS cogs
         FROM shop_sale WHERE business_date = ?
         GROUP BY status, tender"
    );
    if (!$stmt) {
        return $out;
    }
    $stmt->bind_param('s', $businessDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        if ($row['status'] === 'void') {
            $out['void_count'] += (int) $row['cnt'];
            continue;
        }
        $out['bill_count'] += (int) $row['cnt'];
        $out['gross'] = round($out['gross'] + (float) $row['gross'], 2);
        $out['discounts'] = round($out['discounts'] + (float) $row['discounts'], 2);
        $out['net'] = round($out['net'] + (float) $row['net'], 2);
        $out['cogs'] = round($out['cogs'] + (float) $row['cogs'], 2);
        $t = $row['tender'];
        if (isset($out[$t])) {
            $out[$t] = round($out[$t] + (float) $row['net'], 2);
        }
    }
    $stmt->close();
    $out['gross_margin'] = round($out['net'] - $out['cogs'], 2);
    if (function_exists('shop_report_log_write')) {
        shop_report_log_write($conn, 'daily_sales', ['business_date' => $businessDate]);
    }
    return $out;
}

function shop_report_pl(mysqli $conn, string $from, string $to): array
{
    ensure_finance_shop_schema($conn);
    $pl = [
        'from' => $from,
        'to' => $to,
        'sales_gross' => 0.0,
        'discounts' => 0.0,
        'sales_net' => 0.0,
        'cogs' => 0.0,
        'gross_profit' => 0.0,
        'operating_expense' => 0.0,
        'net_result' => 0.0,
    ];
    if (!valid_date($from) || !valid_date($to)) {
        return $pl;
    }
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(subtotal),0) g, COALESCE(SUM(discount),0) d,
                COALESCE(SUM(total),0) n, COALESCE(SUM(cogs_total),0) c
         FROM shop_sale WHERE status='posted' AND sale_date BETWEEN ? AND ?"
    );
    if ($stmt) {
        $stmt->bind_param('ss', $from, $to);
        $stmt->execute();
        $stmt->bind_result($g, $d, $n, $c);
        if ($stmt->fetch()) {
            $pl['sales_gross'] = round((float) $g, 2);
            $pl['discounts'] = round((float) $d, 2);
            $pl['sales_net'] = round((float) $n, 2);
            $pl['cogs'] = round((float) $c, 2);
        }
        $stmt->close();
    }
    $pl['gross_profit'] = round($pl['sales_net'] - $pl['cogs'], 2);

    // Optional operating expense from COA 5210
    if (function_exists('finance_coa_trial_balance') && table_exists($conn, 'finance_journal_line')) {
        $q = $conn->prepare(
            "SELECT COALESCE(SUM(l.debit - l.credit),0) AS bal
             FROM finance_journal_line l
             INNER JOIN finance_journal j ON j.id = l.journal_id
             WHERE j.status='posted' AND l.coa_code='5210' AND j.journal_date BETWEEN ? AND ?"
        );
        if ($q) {
            $q->bind_param('ss', $from, $to);
            $q->execute();
            $q->bind_result($exp);
            if ($q->fetch()) {
                $pl['operating_expense'] = round((float) $exp, 2);
            }
            $q->close();
        }
    }
    $pl['net_result'] = round($pl['gross_profit'] - $pl['operating_expense'], 2);
    if (function_exists('shop_report_log_write')) {
        shop_report_log_write($conn, 'pl', ['from' => $from, 'to' => $to]);
    }
    return $pl;
}

function shop_report_stock(mysqli $conn): array
{
    ensure_finance_shop_schema($conn);
    $items = finance_inventory_item_list($conn, ['is_shop_item' => 1]);
    $rows = [];
    foreach ($items as $it) {
        $qty = (float) $it['qty_on_hand'];
        $cost = (float) $it['unit_cost'];
        $rows[] = [
            'id' => (int) $it['id'],
            'sku' => $it['sku'],
            'name' => $it['name'],
            'qty_on_hand' => $qty,
            'reorder_level' => (float) $it['reorder_level'],
            'unit_cost' => $cost,
            'stock_value' => round($qty * $cost, 2),
            'below_reorder' => $qty <= (float) $it['reorder_level'],
            'sell_price' => (float) $it['sell_price'],
            'net_sell_price' => finance_inventory_net_sell_price($it),
        ];
    }
    if (function_exists('shop_report_log_write')) {
        shop_report_log_write($conn, 'stock_balance', ['count' => count($rows)]);
    }
    return $rows;
}

function shop_order_get(mysqli $conn, int $id): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM shop_order WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function shop_sale_get(mysqli $conn, int $id): ?array
{
    ensure_finance_shop_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM shop_sale WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}
