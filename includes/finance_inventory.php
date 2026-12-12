<?php
/**
 * Inventory (consumables) + fixed assets, depreciation, IFRS-style revaluation.
 * Additive schema only.
 */

function ensure_finance_inventory_schema(mysqli $conn): void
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

    foreach ([
        "CREATE TABLE IF NOT EXISTS `finance_inventory_item` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `sku` VARCHAR(60) NOT NULL,
          `name` VARCHAR(200) NOT NULL,
          `unit` VARCHAR(40) NOT NULL DEFAULT 'ea',
          `qty_on_hand` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `reorder_level` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `sell_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `promo_discount_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
          `barcode` VARCHAR(80) NULL,
          `barcode_alt` VARCHAR(80) NULL,
          `image_path` VARCHAR(255) NULL,
          `is_shop_item` TINYINT(1) NOT NULL DEFAULT 0,
          `category` VARCHAR(40) NOT NULL DEFAULT 'general',
          `inventory_coa` VARCHAR(20) NOT NULL DEFAULT '1200',
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_by` VARCHAR(80) NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fii_sku` (`sku`),
          UNIQUE KEY `uq_fii_barcode` (`barcode`),
          KEY `idx_fii_shop` (`is_shop_item`,`is_active`),
          KEY `idx_fii_barcode_alt` (`barcode_alt`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_inventory_txn` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `item_id` INT UNSIGNED NOT NULL,
          `txn_type` ENUM('in','out','adjust','sale','order_reserve','order_release','po_receive','git_issue','git_clear') NOT NULL,
          `qty` DECIMAL(14,3) NOT NULL,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `ref_type` VARCHAR(40) NULL,
          `ref_id` INT UNSIGNED NULL,
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fit_item` (`item_id`),
          KEY `idx_fit_ref` (`ref_type`,`ref_id`),
          KEY `idx_fit_type` (`txn_type`,`recorded_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_fixed_asset_category` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(120) NOT NULL,
          `default_life_months` INT UNSIGNED NOT NULL DEFAULT 60,
          `default_method` ENUM('straight_line','reducing_balance') NOT NULL DEFAULT 'straight_line',
          `coa_asset` VARCHAR(20) NOT NULL DEFAULT '1510',
          `coa_accum` VARCHAR(20) NOT NULL DEFAULT '1590',
          `coa_expense` VARCHAR(20) NOT NULL DEFAULT '5300',
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_fixed_asset` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `asset_no` VARCHAR(40) NOT NULL,
          `name` VARCHAR(200) NOT NULL,
          `category_id` INT UNSIGNED NULL,
          `purchase_date` DATE NOT NULL,
          `cost` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `residual` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `useful_life_months` INT UNSIGNED NOT NULL DEFAULT 60,
          `method` ENUM('straight_line','reducing_balance') NOT NULL DEFAULT 'straight_line',
          `revaluation_model` TINYINT(1) NOT NULL DEFAULT 0,
          `accum_depr` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `carrying_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `status` ENUM('active','disposed') NOT NULL DEFAULT 'active',
          `disposed_on` DATE NULL,
          `dispose_proceeds` DECIMAL(14,2) NULL,
          `dispose_journal_id` INT UNSIGNED NULL,
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_ffa_no` (`asset_no`),
          KEY `idx_ffa_status` (`status`),
          KEY `idx_ffa_cat` (`category_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_asset_depr_policy` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `asset_id` INT UNSIGNED NOT NULL,
          `method` ENUM('straight_line','reducing_balance') NOT NULL DEFAULT 'straight_line',
          `useful_life_months` INT UNSIGNED NOT NULL DEFAULT 60,
          `residual` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `rate_pct` DECIMAL(8,4) NULL,
          `effective_from` DATE NOT NULL,
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`id`),
          KEY `idx_fadp_asset` (`asset_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_asset_depr_run` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `period_label` VARCHAR(20) NOT NULL,
          `period_start` DATE NOT NULL,
          `period_end` DATE NOT NULL,
          `run_date` DATE NOT NULL,
          `total_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `journal_id` INT UNSIGNED NULL,
          `status` ENUM('posted','void') NOT NULL DEFAULT 'posted',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fadr_period` (`period_label`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_asset_depr_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `run_id` INT UNSIGNED NOT NULL,
          `asset_id` INT UNSIGNED NOT NULL,
          `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `carrying_before` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `carrying_after` DECIMAL(14,2) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_fadl_run` (`run_id`),
          KEY `idx_fadl_asset` (`asset_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_asset_revaluation` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `asset_id` INT UNSIGNED NOT NULL,
          `reval_date` DATE NOT NULL,
          `fair_value` DECIMAL(14,2) NOT NULL,
          `surplus_deficit` DECIMAL(14,2) NOT NULL,
          `remarks` VARCHAR(255) NOT NULL DEFAULT '',
          `journal_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_far_asset` (`asset_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }

    $seed = @$conn->query("SELECT COUNT(*) AS c FROM finance_fixed_asset_category");
    $cnt = 0;
    if ($seed && ($r = $seed->fetch_assoc())) {
        $cnt = (int) $r['c'];
    }
    if ($seed) {
        $seed->free();
    }
    if ($cnt === 0) {
        @$conn->query("INSERT INTO finance_fixed_asset_category (name, default_life_months, default_method)
            VALUES ('Property & equipment', 60, 'straight_line'),
                   ('Furniture & fittings', 84, 'straight_line'),
                   ('IT equipment', 36, 'reducing_balance')");
    }
}

/* ---------- Inventory items ---------- */

function finance_inventory_item_list(mysqli $conn, array $filters = []): array
{
    ensure_finance_inventory_schema($conn);
    $sql = 'SELECT * FROM finance_inventory_item WHERE 1=1';
    $types = '';
    $params = [];
    if (isset($filters['is_shop_item'])) {
        $sql .= ' AND is_shop_item = ?';
        $types .= 'i';
        $params[] = (int) $filters['is_shop_item'];
    }
    if (!isset($filters['include_inactive']) || !$filters['include_inactive']) {
        $sql .= ' AND is_active = 1';
    }
    if (!empty($filters['q'])) {
        $q = '%' . trim((string) $filters['q']) . '%';
        $sql .= ' AND (sku LIKE ? OR name LIKE ? OR barcode LIKE ? OR barcode_alt LIKE ?)';
        $types .= 'ssss';
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
    }
    if (!empty($filters['category'])) {
        $sql .= ' AND category = ?';
        $types .= 's';
        $params[] = (string) $filters['category'];
    }
    $sql .= ' ORDER BY name ASC';
    $rows = [];
    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = $row;
        }
        $stmt->close();
    } else {
        $res = @$conn->query($sql);
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = $row;
        }
        if ($res) {
            $res->free();
        }
    }
    return $rows;
}

function finance_inventory_item_get(mysqli $conn, int $id): ?array
{
    ensure_finance_inventory_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM finance_inventory_item WHERE id = ? LIMIT 1');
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

function finance_inventory_item_get_by_sku(mysqli $conn, string $sku): ?array
{
    ensure_finance_inventory_schema($conn);
    $sku = trim($sku);
    $stmt = $conn->prepare('SELECT * FROM finance_inventory_item WHERE sku = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $sku);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

/** Resolve SKU / barcode / barcode_alt. */
function finance_inventory_barcode_lookup(mysqli $conn, string $code): ?array
{
    ensure_finance_inventory_schema($conn);
    $code = trim($code);
    if ($code === '') {
        return null;
    }
    $stmt = $conn->prepare(
        'SELECT * FROM finance_inventory_item
         WHERE is_active = 1 AND (sku = ? OR barcode = ? OR barcode_alt = ?)
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('sss', $code, $code, $code);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function finance_inventory_net_sell_price(array $item): float
{
    $list = round((float) ($item['sell_price'] ?? 0), 2);
    $pct = max(0.0, min(100.0, (float) ($item['promo_discount_pct'] ?? 0)));
    return round($list * (1 - $pct / 100), 2);
}

/**
 * @param array{sku:string,name:string,unit?:string,reorder_level?:float,unit_cost?:float,sell_price?:float,promo_discount_pct?:float,barcode?:?string,barcode_alt?:?string,image_path?:?string,is_shop_item?:int,category?:string,inventory_coa?:string,qty_on_hand?:float} $data
 * @return array{ok:bool,id?:int,error?:string}
 */
function finance_inventory_item_create(mysqli $conn, array $data): array
{
    ensure_finance_inventory_schema($conn);
    if (function_exists('finance_can_stock') && !finance_can_stock($conn)) {
        return ['ok' => false, 'error' => 'You do not have access for this facility action.'];
    }
    $sku = substr(trim((string) ($data['sku'] ?? '')), 0, 60);
    $name = substr(trim((string) ($data['name'] ?? '')), 0, 200);
    if ($sku === '' || $name === '') {
        return ['ok' => false, 'error' => 'SKU and name are required.'];
    }
    $unit = substr(trim((string) ($data['unit'] ?? 'ea')), 0, 40) ?: 'ea';
    $reorder = round((float) ($data['reorder_level'] ?? 0), 3);
    $unitCost = round((float) ($data['unit_cost'] ?? 0), 4);
    $sell = round((float) ($data['sell_price'] ?? 0), 2);
    $promo = round((float) ($data['promo_discount_pct'] ?? 0), 2);
    $isShop = !empty($data['is_shop_item']) ? 1 : 0;
    $category = substr(trim((string) ($data['category'] ?? 'general')), 0, 40) ?: 'general';
    $coa = substr(trim((string) ($data['inventory_coa'] ?? '')), 0, 20);
    if ($coa === '') {
        $coa = $isShop ? '1250' : '1200';
    }
    $qty = round((float) ($data['qty_on_hand'] ?? 0), 3);
    $barcode = isset($data['barcode']) && trim((string) $data['barcode']) !== ''
        ? substr(trim((string) $data['barcode']), 0, 80) : null;
    $barcodeAlt = isset($data['barcode_alt']) && trim((string) $data['barcode_alt']) !== ''
        ? substr(trim((string) $data['barcode_alt']), 0, 80) : null;
    $image = isset($data['image_path']) && trim((string) $data['image_path']) !== ''
        ? substr(trim((string) $data['image_path']), 0, 255) : null;
    $by = finance_actor();

    $stmt = $conn->prepare(
        'INSERT INTO finance_inventory_item
        (sku, name, unit, qty_on_hand, reorder_level, unit_cost, sell_price, promo_discount_pct,
         barcode, barcode_alt, image_path, is_shop_item, category, inventory_coa, is_active, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not create item.'];
    }
    $stmt->bind_param(
        'sssddddsssisss',
        $sku,
        $name,
        $unit,
        $qty,
        $reorder,
        $unitCost,
        $sell,
        $promo,
        $barcode,
        $barcodeAlt,
        $image,
        $isShop,
        $category,
        $coa,
        $by
    );
    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        if (stripos($err, 'Duplicate') !== false) {
            return ['ok' => false, 'error' => 'SKU or barcode already exists.'];
        }
        return ['ok' => false, 'error' => 'Could not create item.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    finance_audit($conn, 'inventory.item.create', 'inventory_item', $id, ['sku' => $sku, 'name' => $name]);
    return ['ok' => true, 'id' => $id];
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_inventory_item_update(mysqli $conn, int $id, array $data): array
{
    ensure_finance_inventory_schema($conn);
    if (function_exists('finance_can_stock') && !finance_can_stock($conn)) {
        return ['ok' => false, 'error' => 'You do not have access for this facility action.'];
    }
    $existing = finance_inventory_item_get($conn, $id);
    if (!$existing) {
        return ['ok' => false, 'error' => 'Item not found.'];
    }
    $sku = array_key_exists('sku', $data) ? substr(trim((string) $data['sku']), 0, 60) : $existing['sku'];
    $name = array_key_exists('name', $data) ? substr(trim((string) $data['name']), 0, 200) : $existing['name'];
    if ($sku === '' || $name === '') {
        return ['ok' => false, 'error' => 'SKU and name are required.'];
    }
    $unit = array_key_exists('unit', $data) ? (substr(trim((string) $data['unit']), 0, 40) ?: 'ea') : $existing['unit'];
    $reorder = array_key_exists('reorder_level', $data) ? round((float) $data['reorder_level'], 3) : (float) $existing['reorder_level'];
    $unitCost = array_key_exists('unit_cost', $data) ? round((float) $data['unit_cost'], 4) : (float) $existing['unit_cost'];
    $sell = array_key_exists('sell_price', $data) ? round((float) $data['sell_price'], 2) : (float) $existing['sell_price'];
    $promo = array_key_exists('promo_discount_pct', $data) ? round((float) $data['promo_discount_pct'], 2) : (float) $existing['promo_discount_pct'];
    $isShop = array_key_exists('is_shop_item', $data) ? (!empty($data['is_shop_item']) ? 1 : 0) : (int) $existing['is_shop_item'];
    $category = array_key_exists('category', $data) ? (substr(trim((string) $data['category']), 0, 40) ?: 'general') : $existing['category'];
    $coa = array_key_exists('inventory_coa', $data) ? substr(trim((string) $data['inventory_coa']), 0, 20) : $existing['inventory_coa'];
    if ($coa === '') {
        $coa = $isShop ? '1250' : '1200';
    }
    $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : (int) $existing['is_active'];
    $barcode = array_key_exists('barcode', $data)
        ? (trim((string) $data['barcode']) !== '' ? substr(trim((string) $data['barcode']), 0, 80) : null)
        : $existing['barcode'];
    $barcodeAlt = array_key_exists('barcode_alt', $data)
        ? (trim((string) $data['barcode_alt']) !== '' ? substr(trim((string) $data['barcode_alt']), 0, 80) : null)
        : $existing['barcode_alt'];
    $image = array_key_exists('image_path', $data)
        ? (trim((string) $data['image_path']) !== '' ? substr(trim((string) $data['image_path']), 0, 255) : null)
        : $existing['image_path'];

    $stmt = $conn->prepare(
        'UPDATE finance_inventory_item SET
         sku=?, name=?, unit=?, reorder_level=?, unit_cost=?, sell_price=?, promo_discount_pct=?,
         barcode=?, barcode_alt=?, image_path=?, is_shop_item=?, category=?, inventory_coa=?, is_active=?
         WHERE id=?'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not update item.'];
    }
    $stmt->bind_param(
        'sssddddsssissii',
        $sku,
        $name,
        $unit,
        $reorder,
        $unitCost,
        $sell,
        $promo,
        $barcode,
        $barcodeAlt,
        $image,
        $isShop,
        $category,
        $coa,
        $isActive,
        $id
    );
    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        if (stripos($err, 'Duplicate') !== false) {
            return ['ok' => false, 'error' => 'SKU or barcode already exists.'];
        }
        return ['ok' => false, 'error' => 'Could not update item.'];
    }
    $stmt->close();
    finance_audit($conn, 'inventory.item.update', 'inventory_item', $id, ['sku' => $sku]);
    return ['ok' => true];
}

/**
 * Post a stock movement and update qty_on_hand.
 * Sign of qty: positive for in/po_receive/order_release/git_clear/adjust-up;
 * for out/sale/order_reserve/git_issue pass positive qty (stock decreases).
 * For adjust, qty is the delta (can be negative).
 *
 * @return array{ok:bool,id?:int,qty_on_hand?:float,error?:string}
 */
function finance_inventory_txn_post(
    mysqli $conn,
    int $itemId,
    string $txnType,
    float $qty,
    ?float $unitCost = null,
    ?string $refType = null,
    ?int $refId = null,
    string $memo = ''
): array {
    ensure_finance_inventory_schema($conn);
    $allowed = ['in', 'out', 'adjust', 'sale', 'order_reserve', 'order_release', 'po_receive', 'git_issue', 'git_clear'];
    if (!in_array($txnType, $allowed, true)) {
        return ['ok' => false, 'error' => 'Invalid inventory transaction type.'];
    }
    // Direct stock edits require Stock facility; GRN/shop/PO callers enforce their own guards first.
    if (in_array($txnType, ['in', 'out', 'adjust'], true)
        && function_exists('finance_can_stock')
        && !finance_can_stock($conn)
    ) {
        return ['ok' => false, 'error' => 'You do not have access for this facility action.'];
    }
    $qty = round($qty, 3);
    if ($txnType === 'adjust') {
        if (abs($qty) < 0.0005) {
            return ['ok' => false, 'error' => 'Adjustment quantity is zero.'];
        }
    } elseif ($qty <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive quantity.'];
    }

    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
        }
        $stmt = $conn->prepare('SELECT * FROM finance_inventory_item WHERE id = ? FOR UPDATE');
        if (!$stmt) {
            throw new RuntimeException('Item not found.');
        }
        $stmt->bind_param('i', $itemId);
        $stmt->execute();
        $res = $stmt->get_result();
        $item = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$item) {
            throw new RuntimeException('Item not found.');
        }

        $onHand = (float) $item['qty_on_hand'];
        $cost = $unitCost !== null ? round($unitCost, 4) : round((float) $item['unit_cost'], 4);
        // git_issue / git_clear are audit markers for inbound GIT; qty moves on po_receive / sale / etc.
        $delta = 0.0;
        switch ($txnType) {
            case 'in':
            case 'po_receive':
            case 'order_release':
                $delta = $qty;
                break;
            case 'out':
            case 'sale':
            case 'order_reserve':
                $delta = -$qty;
                break;
            case 'adjust':
                $delta = $qty;
                break;
            case 'git_issue':
            case 'git_clear':
                $delta = 0.0;
                break;
        }
        $newQty = round($onHand + $delta, 3);
        if ($newQty < -0.0005 && in_array($txnType, ['out', 'sale', 'order_reserve'], true)) {
            throw new RuntimeException('Insufficient stock (on hand ' . $onHand . ').');
        }

        $by = finance_actor();
        $memo = substr(trim($memo), 0, 255);
        $refTypeSql = ($refType !== null && $refType !== '') ? '\'' . $conn->real_escape_string($refType) . '\'' : 'NULL';
        $refIdSql = ($refId !== null && $refId > 0) ? (string) (int) $refId : 'NULL';
        $insQty = $txnType === 'adjust' ? $qty : abs($qty);

        $sql = 'INSERT INTO finance_inventory_txn
            (item_id, txn_type, qty, unit_cost, ref_type, ref_id, memo, recorded_by) VALUES ('
            . (int) $itemId . ','
            . '\'' . $conn->real_escape_string($txnType) . '\','
            . (float) $insQty . ','
            . (float) $cost . ','
            . $refTypeSql . ',' . $refIdSql . ','
            . '\'' . $conn->real_escape_string($memo) . '\','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not post stock transaction.');
        }
        $tid = (int) $conn->insert_id;

        if ($txnType === 'po_receive' && $cost > 0) {
            $conn->query('UPDATE finance_inventory_item SET qty_on_hand = ' . (float) $newQty
                . ', unit_cost = ' . (float) $cost . ' WHERE id = ' . (int) $itemId);
        } else {
            $conn->query('UPDATE finance_inventory_item SET qty_on_hand = ' . (float) $newQty
                . ' WHERE id = ' . (int) $itemId);
        }

        if ($started) {
            $conn->commit();
        }
        finance_audit($conn, 'inventory.txn.' . $txnType, 'inventory_txn', $tid, [
            'item_id' => $itemId,
            'qty' => $insQty,
            'new_qty' => $newQty,
        ]);
        return ['ok' => true, 'id' => $tid, 'qty_on_hand' => $newQty];
    } catch (Throwable $e) {
        if ($started) {
            $conn->rollback();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/* ---------- Fixed assets ---------- */

function finance_fixed_asset_categories(mysqli $conn): array
{
    ensure_finance_inventory_schema($conn);
    $rows = [];
    $res = @$conn->query('SELECT * FROM finance_fixed_asset_category WHERE is_active = 1 ORDER BY name');
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

function finance_fixed_asset_list(mysqli $conn, ?string $status = 'active'): array
{
    ensure_finance_inventory_schema($conn);
    $sql = 'SELECT a.*, c.name AS category_name FROM finance_fixed_asset a
            LEFT JOIN finance_fixed_asset_category c ON c.id = a.category_id WHERE 1=1';
    if ($status !== null && $status !== '') {
        $sql .= ' AND a.status = \'' . $conn->real_escape_string($status) . '\'';
    }
    $sql .= ' ORDER BY a.asset_no ASC';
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

function finance_fixed_asset_get(mysqli $conn, int $id): ?array
{
    ensure_finance_inventory_schema($conn);
    $stmt = $conn->prepare(
        'SELECT a.*, c.name AS category_name FROM finance_fixed_asset a
         LEFT JOIN finance_fixed_asset_category c ON c.id = a.category_id
         WHERE a.id = ? LIMIT 1'
    );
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

/**
 * @return array{ok:bool,id?:int,asset_no?:string,error?:string}
 */
function finance_fixed_asset_create(mysqli $conn, array $data): array
{
    ensure_finance_inventory_schema($conn);
    $name = substr(trim((string) ($data['name'] ?? '')), 0, 200);
    $purchaseDate = (string) ($data['purchase_date'] ?? '');
    $cost = round((float) ($data['cost'] ?? 0), 2);
    if ($name === '' || !valid_date($purchaseDate) || $cost <= 0) {
        return ['ok' => false, 'error' => 'Name, purchase date and positive cost are required.'];
    }
    $residual = round((float) ($data['residual'] ?? 0), 2);
    $life = max(1, (int) ($data['useful_life_months'] ?? 60));
    $method = (($data['method'] ?? '') === 'reducing_balance') ? 'reducing_balance' : 'straight_line';
    $reval = !empty($data['revaluation_model']) ? 1 : 0;
    $catId = !empty($data['category_id']) ? (int) $data['category_id'] : null;
    $memo = substr(trim((string) ($data['memo'] ?? '')), 0, 255);
    $by = finance_actor();
    $assetNo = finance_next_doc_no($conn, 'KS-FA', 'finance_fixed_asset', 'asset_no');
    $carrying = $cost;

    $catSql = $catId !== null && $catId > 0 ? (string) $catId : 'NULL';
    $sql = 'INSERT INTO finance_fixed_asset
        (asset_no, name, category_id, purchase_date, cost, residual, useful_life_months, method,
         revaluation_model, accum_depr, carrying_amount, status, memo, recorded_by) VALUES ('
        . '\'' . $conn->real_escape_string($assetNo) . '\','
        . '\'' . $conn->real_escape_string($name) . '\','
        . $catSql . ','
        . '\'' . $conn->real_escape_string($purchaseDate) . '\','
        . (float) $cost . ','
        . (float) $residual . ','
        . (int) $life . ','
        . '\'' . $conn->real_escape_string($method) . '\','
        . (int) $reval . ',0,'
        . (float) $carrying . ',\'active\','
        . '\'' . $conn->real_escape_string($memo) . '\','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not create fixed asset.'];
    }
    $id = (int) $conn->insert_id;

    if (!empty($data['post_purchase_je'])) {
        $fund = !empty($data['credit_coa']) ? (string) $data['credit_coa'] : '1290';
        finance_journal_post($conn, $purchaseDate, 'asset', 'Asset purchase ' . $assetNo, [
            ['coa_code' => '1510', 'debit' => $cost, 'credit' => 0],
            ['coa_code' => $fund, 'debit' => 0, 'credit' => $cost],
        ], 'fixed_asset', $id);
    }

    finance_audit($conn, 'asset.create', 'fixed_asset', $id, ['asset_no' => $assetNo, 'cost' => $cost]);
    return ['ok' => true, 'id' => $id, 'asset_no' => $assetNo];
}

/**
 * Dispose asset; optional proceeds; posts JE to clear cost/accum and recognize gain/loss vs 3010.
 * @return array{ok:bool,journal_id?:int,error?:string}
 */
function finance_fixed_asset_dispose(
    mysqli $conn,
    int $assetId,
    string $disposeDate,
    float $proceeds = 0.0,
    string $proceedsCoa = '1010',
    string $memo = ''
): array {
    ensure_finance_inventory_schema($conn);
    if (!valid_date($disposeDate)) {
        return ['ok' => false, 'error' => 'Invalid disposal date.'];
    }
    $asset = finance_fixed_asset_get($conn, $assetId);
    if (!$asset || $asset['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Active asset not found.'];
    }
    $cost = round((float) $asset['cost'], 2);
    $accum = round((float) $asset['accum_depr'], 2);
    $carrying = round((float) $asset['carrying_amount'], 2);
    $proceeds = round(max(0, $proceeds), 2);
    $gainLoss = round($proceeds - $carrying, 2);

    $lines = [
        ['coa_code' => '1590', 'debit' => $accum, 'credit' => 0, 'line_memo' => 'Clear accum depr'],
        ['coa_code' => '1510', 'debit' => 0, 'credit' => $cost, 'line_memo' => 'Clear asset cost'],
    ];
    if ($proceeds > 0.009) {
        $lines[] = ['coa_code' => $proceedsCoa, 'debit' => $proceeds, 'credit' => 0, 'line_memo' => 'Proceeds'];
    }
    if ($gainLoss > 0.009) {
        $lines[] = ['coa_code' => '3010', 'debit' => 0, 'credit' => $gainLoss, 'line_memo' => 'Disposal gain'];
    } elseif ($gainLoss < -0.009) {
        $lines[] = ['coa_code' => '3010', 'debit' => abs($gainLoss), 'credit' => 0, 'line_memo' => 'Disposal loss'];
    }

    // Balance check: Dr accum + proceeds + loss = Cr cost + gain
    $post = finance_journal_post(
        $conn,
        $disposeDate,
        'asset',
        $memo !== '' ? $memo : ('Dispose ' . $asset['asset_no']),
        $lines,
        'fixed_asset',
        $assetId
    );
    if (empty($post['ok'])) {
        return $post;
    }
    $jid = (int) $post['id'];
    $up = $conn->prepare(
        "UPDATE finance_fixed_asset SET status='disposed', disposed_on=?, dispose_proceeds=?,
         dispose_journal_id=?, carrying_amount=0 WHERE id=?"
    );
    if ($up) {
        $up->bind_param('sdii', $disposeDate, $proceeds, $jid, $assetId);
        $up->execute();
        $up->close();
    }
    finance_audit($conn, 'asset.dispose', 'fixed_asset', $assetId, [
        'proceeds' => $proceeds,
        'journal_id' => $jid,
    ]);
    return ['ok' => true, 'journal_id' => $jid];
}

function finance_asset_monthly_depr(array $asset): float
{
    $cost = (float) $asset['cost'];
    $residual = (float) $asset['residual'];
    $life = max(1, (int) $asset['useful_life_months']);
    $carrying = (float) $asset['carrying_amount'];
    $method = $asset['method'] ?? 'straight_line';
    if ($carrying <= $residual + 0.009) {
        return 0.0;
    }
    if ($method === 'reducing_balance') {
        // Approximate annual rate from life, apply monthly.
        $rate = 2.0 / $life; // declining balance factor / month-ish via annual/12
        $annualRate = min(0.99, max(0.01, $rate * 12 / 12 * (2 / max(1, $life / 12))));
        // Simpler: (2 / years) annual declining, monthly = annual/12 on carrying
        $years = max(1.0, $life / 12.0);
        $annualRate = min(0.99, 2.0 / $years);
        $amt = round($carrying * $annualRate / 12, 2);
    } else {
        $amt = round(($cost - $residual) / $life, 2);
    }
    $max = round($carrying - $residual, 2);
    return max(0.0, min($amt, $max));
}

/**
 * Run depreciation for a calendar month (period_label YYYY-MM). Posts Dr 5300 / Cr 1590.
 * @return array{ok:bool,id?:int,total?:float,journal_id?:int,error?:string}
 */
function finance_asset_depr_run_period(mysqli $conn, string $periodLabel, ?string $runDate = null): array
{
    ensure_finance_inventory_schema($conn);
    if (!preg_match('/^\d{4}-\d{2}$/', $periodLabel)) {
        return ['ok' => false, 'error' => 'Period must be YYYY-MM.'];
    }
    $start = $periodLabel . '-01';
    $end = date('Y-m-t', strtotime($start));
    $runDate = $runDate && valid_date($runDate) ? $runDate : $end;

    $chk = $conn->prepare("SELECT id FROM finance_asset_depr_run WHERE period_label = ? AND status = 'posted' LIMIT 1");
    if ($chk) {
        $chk->bind_param('s', $periodLabel);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $chk->close();
            return ['ok' => false, 'error' => 'Depreciation already posted for ' . $periodLabel . '.'];
        }
        $chk->close();
    }

    $assets = finance_fixed_asset_list($conn, 'active');
    $lines = [];
    $total = 0.0;
    foreach ($assets as $a) {
        if ($a['purchase_date'] > $end) {
            continue;
        }
        // Optional per-asset policy override
        $pol = @$conn->query(
            'SELECT * FROM finance_asset_depr_policy WHERE asset_id = ' . (int) $a['id']
            . ' AND effective_from <= \'' . $conn->real_escape_string($end) . '\''
            . ' ORDER BY effective_from DESC LIMIT 1'
        );
        if ($pol && ($p = $pol->fetch_assoc())) {
            $a['method'] = $p['method'];
            $a['useful_life_months'] = $p['useful_life_months'];
            $a['residual'] = $p['residual'];
        }
        if ($pol) {
            $pol->free();
        }
        $amt = finance_asset_monthly_depr($a);
        if ($amt < 0.01) {
            continue;
        }
        $lines[] = [
            'asset_id' => (int) $a['id'],
            'amount' => $amt,
            'carrying_before' => (float) $a['carrying_amount'],
            'carrying_after' => round((float) $a['carrying_amount'] - $amt, 2),
            'accum_after' => round((float) $a['accum_depr'] + $amt, 2),
        ];
        $total = round($total + $amt, 2);
    }
    if ($total < 0.01) {
        return ['ok' => false, 'error' => 'No depreciation to post for this period.'];
    }

    $je = finance_journal_post($conn, $runDate, 'depr', 'Depreciation ' . $periodLabel, [
        ['coa_code' => '5300', 'debit' => $total, 'credit' => 0],
        ['coa_code' => '1590', 'debit' => 0, 'credit' => $total],
    ], 'asset_depr', null);
    if (empty($je['ok'])) {
        return $je;
    }
    $jid = (int) $je['id'];
    $by = finance_actor();
    $sql = 'INSERT INTO finance_asset_depr_run
        (period_label, period_start, period_end, run_date, total_amount, journal_id, status, recorded_by) VALUES ('
        . '\'' . $conn->real_escape_string($periodLabel) . '\','
        . '\'' . $conn->real_escape_string($start) . '\','
        . '\'' . $conn->real_escape_string($end) . '\','
        . '\'' . $conn->real_escape_string($runDate) . '\','
        . (float) $total . ','
        . $jid . ',\'posted\','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not save depreciation run.'];
    }
    $runId = (int) $conn->insert_id;
    $conn->query('UPDATE finance_journal SET ref_id = ' . $runId . ' WHERE id = ' . $jid);

    $ls = $conn->prepare(
        'INSERT INTO finance_asset_depr_line (run_id, asset_id, amount, carrying_before, carrying_after)
         VALUES (?,?,?,?,?)'
    );
    foreach ($lines as $ln) {
        if ($ls) {
            $ls->bind_param(
                'iiddd',
                $runId,
                $ln['asset_id'],
                $ln['amount'],
                $ln['carrying_before'],
                $ln['carrying_after']
            );
            $ls->execute();
        }
        $conn->query(
            'UPDATE finance_fixed_asset SET accum_depr = ' . (float) $ln['accum_after']
            . ', carrying_amount = ' . (float) $ln['carrying_after']
            . ' WHERE id = ' . (int) $ln['asset_id']
        );
    }
    if ($ls) {
        $ls->close();
    }
    finance_audit($conn, 'asset.depr.run', 'asset_depr_run', $runId, [
        'period' => $periodLabel,
        'total' => $total,
        'journal_id' => $jid,
    ]);
    return ['ok' => true, 'id' => $runId, 'total' => $total, 'journal_id' => $jid];
}

/**
 * Post revaluation: surplus → 3200; deficit reduces surplus then expense 5300 (impairment).
 * @return array{ok:bool,id?:int,surplus_deficit?:float,journal_id?:int,error?:string}
 */
function finance_asset_revaluation_post(
    mysqli $conn,
    int $assetId,
    string $revalDate,
    float $fairValue,
    string $remarks
): array {
    ensure_finance_inventory_schema($conn);
    if (!valid_date($revalDate)) {
        return ['ok' => false, 'error' => 'Invalid revaluation date.'];
    }
    $remarks = substr(trim($remarks), 0, 255);
    if ($remarks === '') {
        return ['ok' => false, 'error' => 'Remarks are required for revaluation.'];
    }
    $asset = finance_fixed_asset_get($conn, $assetId);
    if (!$asset || $asset['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Active asset not found.'];
    }
    if (empty($asset['revaluation_model'])) {
        return ['ok' => false, 'error' => 'Asset is not on the revaluation model.'];
    }
    $fairValue = round($fairValue, 2);
    if ($fairValue < 0) {
        return ['ok' => false, 'error' => 'Fair value cannot be negative.'];
    }
    $carrying = round((float) $asset['carrying_amount'], 2);
    $diff = round($fairValue - $carrying, 2);
    if (abs($diff) < 0.01) {
        return ['ok' => false, 'error' => 'Fair value equals carrying amount.'];
    }

    $lines = [];
    if ($diff > 0) {
        $lines[] = ['coa_code' => '1510', 'debit' => $diff, 'credit' => 0, 'line_memo' => 'Reval surplus'];
        $lines[] = ['coa_code' => '3200', 'debit' => 0, 'credit' => $diff, 'line_memo' => 'Revaluation surplus'];
    } else {
        $def = abs($diff);
        // Existing surplus for this asset (sum of prior positive revals net of deficits) — approximate via table
        $surplusAvail = 0.0;
        $sr = @$conn->query(
            'SELECT COALESCE(SUM(surplus_deficit),0) AS s FROM finance_asset_revaluation WHERE asset_id = '
            . (int) $assetId
        );
        if ($sr && ($srow = $sr->fetch_assoc())) {
            $surplusAvail = max(0.0, round((float) $srow['s'], 2));
        }
        if ($sr) {
            $sr->free();
        }
        $fromSurplus = min($def, $surplusAvail);
        $toPl = round($def - $fromSurplus, 2);
        $lines[] = ['coa_code' => '1510', 'debit' => 0, 'credit' => $def, 'line_memo' => 'Reval deficit'];
        if ($fromSurplus > 0.009) {
            $lines[] = ['coa_code' => '3200', 'debit' => $fromSurplus, 'credit' => 0, 'line_memo' => 'Reduce reval surplus'];
        }
        if ($toPl > 0.009) {
            $lines[] = ['coa_code' => '5300', 'debit' => $toPl, 'credit' => 0, 'line_memo' => 'Reval impairment'];
        }
    }

    $je = finance_journal_post(
        $conn,
        $revalDate,
        'reval',
        'Revaluation ' . $asset['asset_no'],
        $lines,
        'fixed_asset',
        $assetId
    );
    if (empty($je['ok'])) {
        return $je;
    }
    $jid = (int) $je['id'];
    $by = finance_actor();
    $stmt = $conn->prepare(
        'INSERT INTO finance_asset_revaluation
         (asset_id, reval_date, fair_value, surplus_deficit, remarks, journal_id, recorded_by)
         VALUES (?,?,?,?,?,?,?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not save revaluation.'];
    }
    $stmt->bind_param('isddsis', $assetId, $revalDate, $fairValue, $diff, $remarks, $jid, $by);
    $stmt->execute();
    $rid = (int) $stmt->insert_id;
    $stmt->close();

    // Adjust cost basis and carrying; keep accum unchanged under cost-model shift to revalued carrying
    $newCost = round((float) $asset['cost'] + $diff, 2);
    $conn->query(
        'UPDATE finance_fixed_asset SET cost = ' . (float) $newCost
        . ', carrying_amount = ' . (float) $fairValue
        . ' WHERE id = ' . (int) $assetId
    );
    finance_audit($conn, 'asset.revaluation', 'asset_revaluation', $rid, [
        'asset_id' => $assetId,
        'fair_value' => $fairValue,
        'surplus_deficit' => $diff,
        'journal_id' => $jid,
    ]);
    return ['ok' => true, 'id' => $rid, 'surplus_deficit' => $diff, 'journal_id' => $jid];
}
