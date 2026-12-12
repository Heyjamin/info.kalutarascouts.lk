<?php
/**
 * Procurement: suppliers, PO, GIT, GRN, supplier invoices, 3-way match, EDI staging.
 * Mutating helpers require finance_can_procurement where appropriate.
 */

function ensure_finance_procurement_schema(mysqli $conn): void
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

    foreach ([
        "CREATE TABLE IF NOT EXISTS `finance_supplier` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(200) NOT NULL,
          `address` VARCHAR(255) NOT NULL DEFAULT '',
          `phone` VARCHAR(40) NOT NULL DEFAULT '',
          `email` VARCHAR(120) NULL,
          `tax_no` VARCHAR(60) NOT NULL DEFAULT '',
          `payment_terms` VARCHAR(120) NOT NULL DEFAULT '',
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_by` VARCHAR(80) NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fs_active` (`is_active`,`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_purchase_order` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `po_no` VARCHAR(40) NOT NULL,
          `supplier_id` INT UNSIGNED NOT NULL,
          `order_date` DATE NOT NULL,
          `expected_date` DATE NULL,
          `status` ENUM('draft','issued','partial','received','cancelled') NOT NULL DEFAULT 'draft',
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `issued_by` VARCHAR(80) NULL,
          `issued_at` DATETIME NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fpo_no` (`po_no`),
          KEY `idx_fpo_supplier` (`supplier_id`),
          KEY `idx_fpo_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_po_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `po_id` INT UNSIGNED NOT NULL,
          `item_id` INT UNSIGNED NULL,
          `description` VARCHAR(255) NOT NULL,
          `qty_ordered` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `qty_received` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `qty_in_transit` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `is_fixed_asset` TINYINT(1) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_fpl_po` (`po_id`),
          KEY `idx_fpl_item` (`item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_git` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `po_id` INT UNSIGNED NOT NULL,
          `po_line_id` INT UNSIGNED NOT NULL,
          `qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `shipped_on` DATE NOT NULL,
          `carrier_ref` VARCHAR(120) NOT NULL DEFAULT '',
          `status` ENUM('in_transit','received','cancelled') NOT NULL DEFAULT 'in_transit',
          `journal_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fgit_po` (`po_id`),
          KEY `idx_fgit_line` (`po_line_id`),
          KEY `idx_fgit_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_grn` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `grn_no` VARCHAR(40) NOT NULL,
          `po_id` INT UNSIGNED NOT NULL,
          `supplier_id` INT UNSIGNED NOT NULL,
          `received_on` DATE NOT NULL,
          `received_by` VARCHAR(80) NULL,
          `status` ENUM('posted','void') NOT NULL DEFAULT 'posted',
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `journal_id` INT UNSIGNED NULL,
          `override_remarks` VARCHAR(255) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fgrn_no` (`grn_no`),
          KEY `idx_fgrn_po` (`po_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_grn_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `grn_id` INT UNSIGNED NOT NULL,
          `po_line_id` INT UNSIGNED NOT NULL,
          `item_id` INT UNSIGNED NULL,
          `qty_received` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `git_id` INT UNSIGNED NULL,
          `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_fgl_grn` (`grn_id`),
          KEY `idx_fgl_po_line` (`po_line_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_supplier_invoice` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `doc_no` VARCHAR(40) NOT NULL,
          `supplier_invoice_no` VARCHAR(80) NOT NULL DEFAULT '',
          `supplier_id` INT UNSIGNED NOT NULL,
          `invoice_date` DATE NOT NULL,
          `due_date` DATE NULL,
          `po_id` INT UNSIGNED NULL,
          `grn_id` INT UNSIGNED NULL,
          `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `tax` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `status` ENUM('draft','posted','paid','void') NOT NULL DEFAULT 'draft',
          `match_status` ENUM('unmatched','partial','matched','qty_mismatch','price_mismatch') NOT NULL DEFAULT 'unmatched',
          `match_run_id` INT UNSIGNED NULL,
          `journal_id` INT UNSIGNED NULL,
          `override_remarks` VARCHAR(255) NULL,
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fsi_doc` (`doc_no`),
          KEY `idx_fsi_supplier` (`supplier_id`),
          KEY `idx_fsi_po` (`po_id`),
          KEY `idx_fsi_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_supplier_invoice_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `invoice_id` INT UNSIGNED NOT NULL,
          `description` VARCHAR(255) NOT NULL,
          `qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `po_line_id` INT UNSIGNED NULL,
          `grn_line_id` INT UNSIGNED NULL,
          PRIMARY KEY (`id`),
          KEY `idx_fsil_inv` (`invoice_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_match_run` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `po_id` INT UNSIGNED NULL,
          `grn_id` INT UNSIGNED NULL,
          `invoice_id` INT UNSIGNED NULL,
          `qty_tol_pct` DECIMAL(8,4) NOT NULL DEFAULT 0,
          `amt_tol_lkr` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `status` ENUM('matched','qty_mismatch','price_mismatch','partial','unmatched') NOT NULL DEFAULT 'unmatched',
          `summary` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fmr_inv` (`invoice_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_match_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `run_id` INT UNSIGNED NOT NULL,
          `po_line_id` INT UNSIGNED NULL,
          `grn_line_id` INT UNSIGNED NULL,
          `invoice_line_id` INT UNSIGNED NULL,
          `po_qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `grn_qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `inv_qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `po_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `grn_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `inv_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `status` ENUM('matched','qty_mismatch','price_mismatch','partial','unmatched') NOT NULL DEFAULT 'unmatched',
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`id`),
          KEY `idx_fml_run` (`run_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_edi_import` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `source_name` VARCHAR(160) NOT NULL DEFAULT '',
          `format` VARCHAR(20) NOT NULL DEFAULT 'csv',
          `supplier_id` INT UNSIGNED NULL,
          `status` ENUM('staged','mapped','posted','void') NOT NULL DEFAULT 'staged',
          `row_count` INT UNSIGNED NOT NULL DEFAULT 0,
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_edi_import_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `import_id` INT UNSIGNED NOT NULL,
          `line_no` INT UNSIGNED NOT NULL DEFAULT 0,
          `supplier_invoice_no` VARCHAR(80) NOT NULL DEFAULT '',
          `invoice_date` DATE NULL,
          `po_no` VARCHAR(40) NOT NULL DEFAULT '',
          `sku` VARCHAR(60) NOT NULL DEFAULT '',
          `description` VARCHAR(255) NOT NULL DEFAULT '',
          `qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
          `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
          `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `raw_json` MEDIUMTEXT NULL,
          `mapped_invoice_id` INT UNSIGNED NULL,
          PRIMARY KEY (`id`),
          KEY `idx_feil_import` (`import_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }

    if (finance_setting($conn, 'finance_match_qty_tol_pct', '') === '') {
        finance_setting_set($conn, 'finance_match_qty_tol_pct', '2', 'system', false);
    }
    if (finance_setting($conn, 'finance_match_amt_tol_lkr', '') === '') {
        finance_setting_set($conn, 'finance_match_amt_tol_lkr', '50', 'system', false);
    }
}

/**
 * @param 'any'|'suppliers'|'po'|'grn'|'stock' $scope
 */
function finance_procurement_guard(mysqli $conn, string $scope = 'any'): ?string
{
    $ok = match ($scope) {
        'suppliers' => function_exists('finance_can_suppliers') && finance_can_suppliers($conn),
        'po' => function_exists('finance_can_po') && finance_can_po($conn),
        'grn' => function_exists('finance_can_grn') && finance_can_grn($conn),
        'stock' => function_exists('finance_can_stock') && finance_can_stock($conn),
        default => function_exists('finance_can_procurement') && finance_can_procurement($conn),
    };
    if (!$ok) {
        return 'You do not have access for this facility action.';
    }
    return null;
}

/* ---------- Suppliers ---------- */

function finance_supplier_list(mysqli $conn, bool $activeOnly = true): array
{
    ensure_finance_procurement_schema($conn);
    $sql = 'SELECT * FROM finance_supplier';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY name ASC';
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

function finance_supplier_get(mysqli $conn, int $id): ?array
{
    ensure_finance_procurement_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM finance_supplier WHERE id = ? LIMIT 1');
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
function finance_supplier_create(mysqli $conn, array $data): array
{
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'suppliers')) {
        return ['ok' => false, 'error' => $err];
    }
    $name = substr(trim((string) ($data['name'] ?? '')), 0, 200);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Supplier name is required.'];
    }
    $address = substr(trim((string) ($data['address'] ?? '')), 0, 255);
    $phone = substr(trim((string) ($data['phone'] ?? '')), 0, 40);
    $email = substr(trim((string) ($data['email'] ?? '')), 0, 120);
    $tax = substr(trim((string) ($data['tax_no'] ?? '')), 0, 60);
    $terms = substr(trim((string) ($data['payment_terms'] ?? '')), 0, 120);
    $notes = substr(trim((string) ($data['notes'] ?? '')), 0, 255);
    $by = finance_actor();
    $stmt = $conn->prepare(
        'INSERT INTO finance_supplier (name, address, phone, email, tax_no, payment_terms, notes, is_active, created_by)
         VALUES (?,?,?,?,?,?,?,1,?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not create supplier.'];
    }
    $stmt->bind_param('ssssssss', $name, $address, $phone, $email, $tax, $terms, $notes, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        return ['ok' => false, 'error' => 'Could not create supplier.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    finance_audit($conn, 'supplier.create', 'supplier', $id, ['name' => $name]);
    return ['ok' => true, 'id' => $id];
}

/** @return array{ok:bool,error?:string} */
function finance_supplier_update(mysqli $conn, int $id, array $data): array
{
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'suppliers')) {
        return ['ok' => false, 'error' => $err];
    }
    $ex = finance_supplier_get($conn, $id);
    if (!$ex) {
        return ['ok' => false, 'error' => 'Supplier not found.'];
    }
    $name = array_key_exists('name', $data) ? substr(trim((string) $data['name']), 0, 200) : $ex['name'];
    if ($name === '') {
        return ['ok' => false, 'error' => 'Supplier name is required.'];
    }
    $address = array_key_exists('address', $data) ? substr(trim((string) $data['address']), 0, 255) : $ex['address'];
    $phone = array_key_exists('phone', $data) ? substr(trim((string) $data['phone']), 0, 40) : $ex['phone'];
    $email = array_key_exists('email', $data) ? substr(trim((string) $data['email']), 0, 120) : $ex['email'];
    $tax = array_key_exists('tax_no', $data) ? substr(trim((string) $data['tax_no']), 0, 60) : $ex['tax_no'];
    $terms = array_key_exists('payment_terms', $data) ? substr(trim((string) $data['payment_terms']), 0, 120) : $ex['payment_terms'];
    $notes = array_key_exists('notes', $data) ? substr(trim((string) $data['notes']), 0, 255) : $ex['notes'];
    $active = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : (int) $ex['is_active'];
    $stmt = $conn->prepare(
        'UPDATE finance_supplier SET name=?, address=?, phone=?, email=?, tax_no=?, payment_terms=?, notes=?, is_active=? WHERE id=?'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not update supplier.'];
    }
    $stmt->bind_param('sssssssii', $name, $address, $phone, $email, $tax, $terms, $notes, $active, $id);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update supplier.'];
    }
    finance_audit($conn, 'supplier.update', 'supplier', $id, ['name' => $name]);
    return ['ok' => true];
}

/* ---------- Purchase orders ---------- */

function finance_po_get(mysqli $conn, int $id): ?array
{
    ensure_finance_procurement_schema($conn);
    $stmt = $conn->prepare(
        'SELECT p.*, s.name AS supplier_name FROM finance_purchase_order p
         INNER JOIN finance_supplier s ON s.id = p.supplier_id WHERE p.id = ? LIMIT 1'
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

function finance_po_lines(mysqli $conn, int $poId): array
{
    ensure_finance_procurement_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM finance_po_line WHERE po_id = ? ORDER BY id ASC');
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $poId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * Create draft PO. $lines = list of [item_id?, description, qty, unit_cost, is_fixed_asset?]
 * @return array{ok:bool,id?:int,po_no?:string,error?:string}
 */
function finance_po_create(mysqli $conn, int $supplierId, string $orderDate, array $lines, ?string $expectedDate = null, string $memo = ''): array
{
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'po')) {
        return ['ok' => false, 'error' => $err];
    }
    if (!finance_supplier_get($conn, $supplierId)) {
        return ['ok' => false, 'error' => 'Supplier not found.'];
    }
    if (!valid_date($orderDate)) {
        return ['ok' => false, 'error' => 'Invalid order date.'];
    }
    if ($expectedDate !== null && $expectedDate !== '' && !valid_date($expectedDate)) {
        return ['ok' => false, 'error' => 'Invalid expected date.'];
    }
    $clean = [];
    $subtotal = 0.0;
    foreach ($lines as $ln) {
        $desc = substr(trim((string) ($ln['description'] ?? $ln[1] ?? '')), 0, 255);
        $qty = round((float) ($ln['qty'] ?? $ln['qty_ordered'] ?? $ln[2] ?? 0), 3);
        $uc = round((float) ($ln['unit_cost'] ?? $ln[3] ?? 0), 4);
        if ($desc === '' || $qty <= 0) {
            continue;
        }
        $lt = round($qty * $uc, 2);
        $subtotal = round($subtotal + $lt, 2);
        $clean[] = [
            'item_id' => !empty($ln['item_id']) ? (int) $ln['item_id'] : (!empty($ln[0]) && is_numeric($ln[0]) ? (int) $ln[0] : null),
            'description' => $desc,
            'qty' => $qty,
            'unit_cost' => $uc,
            'line_total' => $lt,
            'is_fixed_asset' => !empty($ln['is_fixed_asset']) ? 1 : 0,
        ];
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'Add at least one PO line.'];
    }
    $poNo = finance_next_doc_no($conn, 'KS-PO', 'finance_purchase_order', 'po_no');
    $by = finance_actor();
    $memo = substr(trim($memo), 0, 255);
    $expSql = ($expectedDate !== null && $expectedDate !== '') ? '\'' . $conn->real_escape_string($expectedDate) . '\'' : 'NULL';

    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
        }
        $sql = 'INSERT INTO finance_purchase_order
            (po_no, supplier_id, order_date, expected_date, status, memo, subtotal, total, recorded_by) VALUES ('
            . '\'' . $conn->real_escape_string($poNo) . '\','
            . (int) $supplierId . ','
            . '\'' . $conn->real_escape_string($orderDate) . '\','
            . $expSql . ',\'draft\','
            . '\'' . $conn->real_escape_string($memo) . '\','
            . (float) $subtotal . ','
            . (float) $subtotal . ','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not create purchase order.');
        }
        $poId = (int) $conn->insert_id;
        $ls = $conn->prepare(
            'INSERT INTO finance_po_line
             (po_id, item_id, description, qty_ordered, qty_received, qty_in_transit, unit_cost, line_total, is_fixed_asset)
             VALUES (?,?,?,?,0,0,?,?,?)'
        );
        foreach ($clean as $c) {
            $itemId = $c['item_id'];
            $itemSql = ($itemId !== null && $itemId > 0) ? (int) $itemId : null;
            if ($itemSql === null) {
                // mysqli bind_param cannot bind NULL for item_id reliably; use escaped SQL.
                if (!$conn->query(
                    'INSERT INTO finance_po_line
                    (po_id, item_id, description, qty_ordered, unit_cost, line_total, is_fixed_asset) VALUES ('
                    . (int) $poId . ',NULL,'
                    . '\'' . $conn->real_escape_string($c['description']) . '\','
                    . (float) $c['qty'] . ','
                    . (float) $c['unit_cost'] . ','
                    . (float) $c['line_total'] . ','
                    . (int) $c['is_fixed_asset'] . ')'
                )) {
                    throw new RuntimeException('Could not save PO line.');
                }
            } elseif ($ls) {
                $qty = (float) $c['qty'];
                $unitCost = (float) $c['unit_cost'];
                $lineTotal = (float) $c['line_total'];
                $isFa = (int) $c['is_fixed_asset'];
                $desc = (string) $c['description'];
                $ls->bind_param(
                    'iisdddi',
                    $poId,
                    $itemSql,
                    $desc,
                    $qty,
                    $unitCost,
                    $lineTotal,
                    $isFa
                );
                if (!$ls->execute()) {
                    throw new RuntimeException('Could not save PO line.');
                }
            }
        }
        if ($ls) {
            $ls->close();
        }
        if ($started) {
            $conn->commit();
        }
        finance_audit($conn, 'po.create', 'purchase_order', $poId, ['po_no' => $poNo]);
        return ['ok' => true, 'id' => $poId, 'po_no' => $poNo];
    } catch (Throwable $e) {
        if ($started) {
            $conn->rollback();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** @return array{ok:bool,error?:string} */
function finance_po_issue(mysqli $conn, int $poId): array
{
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'po')) {
        return ['ok' => false, 'error' => $err];
    }
    $po = finance_po_get($conn, $poId);
    if (!$po || $po['status'] !== 'draft') {
        return ['ok' => false, 'error' => 'Only draft POs can be issued.'];
    }
    $by = finance_actor();
    $stmt = $conn->prepare("UPDATE finance_purchase_order SET status='issued', issued_by=?, issued_at=NOW() WHERE id=?");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not issue PO.'];
    }
    $stmt->bind_param('si', $by, $poId);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not issue PO.'];
    }
    finance_audit($conn, 'po.issue', 'purchase_order', $poId, ['po_no' => $po['po_no']]);
    return ['ok' => true];
}

/**
 * Mark PO line goods shipped / in transit. Optional JE Dr 1280 Cr 1290.
 * @return array{ok:bool,id?:int,error?:string}
 */
function finance_git_mark_shipped(
    mysqli $conn,
    int $poLineId,
    float $qty,
    string $shippedOn,
    string $carrierRef = '',
    bool $postJe = true
): array {
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'grn')) {
        return ['ok' => false, 'error' => $err];
    }
    if (!valid_date($shippedOn)) {
        return ['ok' => false, 'error' => 'Invalid shipped date.'];
    }
    $qty = round($qty, 3);
    if ($qty <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive GIT quantity.'];
    }
    $stmt = $conn->prepare(
        'SELECT l.*, p.status AS po_status, p.po_no FROM finance_po_line l
         INNER JOIN finance_purchase_order p ON p.id = l.po_id WHERE l.id = ? LIMIT 1'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'PO line not found.'];
    }
    $stmt->bind_param('i', $poLineId);
    $stmt->execute();
    $res = $stmt->get_result();
    $line = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$line || !in_array($line['po_status'], ['issued', 'partial'], true)) {
        return ['ok' => false, 'error' => 'PO line not available for GIT.'];
    }
    $remain = round((float) $line['qty_ordered'] - (float) $line['qty_received'] - (float) $line['qty_in_transit'], 3);
    if ($qty > $remain + 0.0005) {
        return ['ok' => false, 'error' => 'GIT qty exceeds remaining ordered (' . $remain . ').'];
    }
    $by = finance_actor();
    $carrierRef = substr(trim($carrierRef), 0, 120);
    $amount = round($qty * (float) $line['unit_cost'], 2);
    $jid = null;
    if ($postJe && $amount > 0.009) {
        $je = finance_journal_post($conn, $shippedOn, 'procurement', 'GIT ' . $line['po_no'], [
            ['coa_code' => '1280', 'debit' => $amount, 'credit' => 0],
            ['coa_code' => '1290', 'debit' => 0, 'credit' => $amount],
        ], 'git', null);
        if (empty($je['ok'])) {
            return $je;
        }
        $jid = (int) $je['id'];
    }
    $jidSql = $jid !== null ? (string) $jid : 'NULL';
    $sql = 'INSERT INTO finance_git (po_id, po_line_id, qty, shipped_on, carrier_ref, status, journal_id, recorded_by) VALUES ('
        . (int) $line['po_id'] . ','
        . (int) $poLineId . ','
        . (float) $qty . ','
        . '\'' . $conn->real_escape_string($shippedOn) . '\','
        . '\'' . $conn->real_escape_string($carrierRef) . '\',\'in_transit\','
        . $jidSql . ','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not create GIT record.'];
    }
    $gitId = (int) $conn->insert_id;
    if ($jid !== null) {
        $conn->query('UPDATE finance_journal SET ref_id = ' . $gitId . ' WHERE id = ' . $jid);
    }
    $conn->query(
        'UPDATE finance_po_line SET qty_in_transit = qty_in_transit + ' . (float) $qty
        . ' WHERE id = ' . (int) $poLineId
    );
    if (!empty($line['item_id'])) {
        finance_inventory_txn_post(
            $conn,
            (int) $line['item_id'],
            'git_issue',
            $qty,
            (float) $line['unit_cost'],
            'git',
            $gitId,
            'GIT ship'
        );
    }
    finance_audit($conn, 'git.ship', 'git', $gitId, ['po_line_id' => $poLineId, 'qty' => $qty]);
    return ['ok' => true, 'id' => $gitId];
}

/**
 * Post GRN against PO. $lines = [{po_line_id, qty_received, unit_cost?, git_id?}]
 * JE: Dr inventory/1250/1510 Cr 1290
 * @return array{ok:bool,id?:int,grn_no?:string,error?:string}
 */
function finance_grn_post(
    mysqli $conn,
    int $poId,
    string $receivedOn,
    array $lines,
    string $memo = '',
    string $overrideRemarks = ''
): array {
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'grn')) {
        return ['ok' => false, 'error' => $err];
    }
    if (!valid_date($receivedOn)) {
        return ['ok' => false, 'error' => 'Invalid received date.'];
    }
    $po = finance_po_get($conn, $poId);
    if (!$po || !in_array($po['status'], ['issued', 'partial'], true)) {
        return ['ok' => false, 'error' => 'PO is not open for receiving.'];
    }
    $poLines = [];
    foreach (finance_po_lines($conn, $poId) as $pl) {
        $poLines[(int) $pl['id']] = $pl;
    }
    $clean = [];
    $jeByCoa = [];
    foreach ($lines as $ln) {
        $plId = (int) ($ln['po_line_id'] ?? 0);
        $qty = round((float) ($ln['qty_received'] ?? $ln['qty'] ?? 0), 3);
        if ($plId < 1 || $qty <= 0 || !isset($poLines[$plId])) {
            continue;
        }
        $pl = $poLines[$plId];
        $remain = round((float) $pl['qty_ordered'] - (float) $pl['qty_received'], 3);
        if ($qty > $remain + 0.0005) {
            if (trim($overrideRemarks) === '') {
                return ['ok' => false, 'error' => 'Over-receive on line requires override remarks.'];
            }
        }
        $uc = isset($ln['unit_cost']) ? round((float) $ln['unit_cost'], 4) : round((float) $pl['unit_cost'], 4);
        $lt = round($qty * $uc, 2);
        $clean[] = [
            'po_line_id' => $plId,
            'item_id' => !empty($pl['item_id']) ? (int) $pl['item_id'] : null,
            'qty' => $qty,
            'unit_cost' => $uc,
            'line_total' => $lt,
            'git_id' => !empty($ln['git_id']) ? (int) $ln['git_id'] : null,
            'is_fixed_asset' => (int) $pl['is_fixed_asset'],
            'description' => $pl['description'],
        ];
        $coa = '1200';
        if (!empty($pl['is_fixed_asset'])) {
            $coa = '1510';
        } elseif (!empty($pl['item_id'])) {
            $item = finance_inventory_item_get($conn, (int) $pl['item_id']);
            if ($item) {
                $coa = $item['inventory_coa'] ?: (!empty($item['is_shop_item']) ? '1250' : '1200');
            }
        }
        $jeByCoa[$coa] = round(($jeByCoa[$coa] ?? 0) + $lt, 2);
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'No valid GRN lines.'];
    }

    $grnNo = finance_next_doc_no($conn, 'KS-GRN', 'finance_grn', 'grn_no');
    $by = finance_actor();
    $memo = substr(trim($memo), 0, 255);
    $overrideRemarks = substr(trim($overrideRemarks), 0, 255);
    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
            if (function_exists('finance_coa_outer_tx_begin')) {
                finance_coa_outer_tx_begin();
            }
        }
        $ovrSql = $overrideRemarks !== '' ? '\'' . $conn->real_escape_string($overrideRemarks) . '\'' : 'NULL';
        $sql = 'INSERT INTO finance_grn
            (grn_no, po_id, supplier_id, received_on, received_by, status, memo, override_remarks) VALUES ('
            . '\'' . $conn->real_escape_string($grnNo) . '\','
            . (int) $poId . ','
            . (int) $po['supplier_id'] . ','
            . '\'' . $conn->real_escape_string($receivedOn) . '\','
            . '\'' . $conn->real_escape_string($by) . '\',\'posted\','
            . '\'' . $conn->real_escape_string($memo) . '\','
            . $ovrSql . ')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not create GRN.');
        }
        $grnId = (int) $conn->insert_id;

        foreach ($clean as $c) {
            $itemSql = ($c['item_id'] !== null) ? (string) (int) $c['item_id'] : 'NULL';
            $gitSql = ($c['git_id'] !== null) ? (string) (int) $c['git_id'] : 'NULL';
            $conn->query(
                'INSERT INTO finance_grn_line
                (grn_id, po_line_id, item_id, qty_received, unit_cost, git_id, line_total) VALUES ('
                . (int) $grnId . ','
                . (int) $c['po_line_id'] . ','
                . $itemSql . ','
                . (float) $c['qty'] . ','
                . (float) $c['unit_cost'] . ','
                . $gitSql . ','
                . (float) $c['line_total'] . ')'
            );
            $conn->query(
                'UPDATE finance_po_line SET qty_received = qty_received + ' . (float) $c['qty']
                . ', qty_in_transit = GREATEST(0, qty_in_transit - ' . (float) $c['qty'] . ')'
                . ' WHERE id = ' . (int) $c['po_line_id']
            );
            if ($c['git_id'] !== null) {
                $conn->query("UPDATE finance_git SET status='received' WHERE id = " . (int) $c['git_id']);
            } else {
                // Clear open GIT FIFO for this line up to qty
                $left = $c['qty'];
                $gits = @$conn->query(
                    "SELECT * FROM finance_git WHERE po_line_id = " . (int) $c['po_line_id']
                    . " AND status = 'in_transit' ORDER BY id ASC"
                );
                while ($gits && ($g = $gits->fetch_assoc()) && $left > 0.0005) {
                    $gq = (float) $g['qty'];
                    if ($gq <= $left + 0.0005) {
                        $conn->query("UPDATE finance_git SET status='received' WHERE id = " . (int) $g['id']);
                        $left = round($left - $gq, 3);
                    } else {
                        // Partial: mark received for simplicity on full remaining open qty tracking
                        $conn->query(
                            'UPDATE finance_git SET qty = ' . (float) ($gq - $left)
                            . ' WHERE id = ' . (int) $g['id']
                        );
                        $left = 0;
                    }
                }
                if ($gits) {
                    $gits->free();
                }
            }

            if ($c['item_id'] !== null && empty($c['is_fixed_asset'])) {
                finance_inventory_txn_post(
                    $conn,
                    (int) $c['item_id'],
                    'po_receive',
                    $c['qty'],
                    $c['unit_cost'],
                    'grn',
                    $grnId,
                    'GRN ' . $grnNo
                );
                // Clear GIT inventory side if git_issue was used
                finance_inventory_txn_post(
                    $conn,
                    (int) $c['item_id'],
                    'git_clear',
                    $c['qty'],
                    $c['unit_cost'],
                    'grn',
                    $grnId,
                    'Clear GIT'
                );
            } elseif (!empty($c['is_fixed_asset'])) {
                finance_fixed_asset_create($conn, [
                    'name' => $c['description'],
                    'purchase_date' => $receivedOn,
                    'cost' => $c['line_total'],
                    'memo' => 'From GRN ' . $grnNo,
                    'post_purchase_je' => false,
                ]);
            }
        }

        // Refresh PO status
        $pls = finance_po_lines($conn, $poId);
        $allRecv = true;
        $anyRecv = false;
        foreach ($pls as $pl) {
            if ((float) $pl['qty_received'] > 0.0005) {
                $anyRecv = true;
            }
            if ((float) $pl['qty_received'] + 0.0005 < (float) $pl['qty_ordered']) {
                $allRecv = false;
            }
        }
        $newStatus = $allRecv ? 'received' : ($anyRecv ? 'partial' : $po['status']);
        $conn->query(
            "UPDATE finance_purchase_order SET status = '" . $conn->real_escape_string($newStatus)
            . "' WHERE id = " . (int) $poId
        );

        $jeLines = [];
        $creditTotal = 0.0;
        foreach ($jeByCoa as $coa => $amt) {
            if ($amt < 0.01) {
                continue;
            }
            $jeLines[] = ['coa_code' => $coa, 'debit' => $amt, 'credit' => 0];
            $creditTotal = round($creditTotal + $amt, 2);
        }
        if ($creditTotal > 0.009) {
            $jeLines[] = ['coa_code' => '1290', 'debit' => 0, 'credit' => $creditTotal];
            $je = finance_journal_post($conn, $receivedOn, 'procurement', 'GRN ' . $grnNo, $jeLines, 'grn', $grnId);
            if (empty($je['ok'])) {
                throw new RuntimeException($je['error'] ?? 'GRN journal failed.');
            }
            $conn->query('UPDATE finance_grn SET journal_id = ' . (int) $je['id'] . ' WHERE id = ' . $grnId);
        }

        if ($started) {
            $conn->commit();
            if (function_exists('finance_coa_outer_tx_end')) {
                finance_coa_outer_tx_end();
            }
        }
        finance_audit($conn, 'grn.post', 'grn', $grnId, ['grn_no' => $grnNo, 'po_id' => $poId]);
        return ['ok' => true, 'id' => $grnId, 'grn_no' => $grnNo];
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

/* ---------- Supplier invoices + 3-way match ---------- */

function finance_supplier_invoice_get(mysqli $conn, int $id): ?array
{
    ensure_finance_procurement_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM finance_supplier_invoice WHERE id = ? LIMIT 1');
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

function finance_supplier_invoice_lines(mysqli $conn, int $invoiceId): array
{
    ensure_finance_procurement_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM finance_supplier_invoice_line WHERE invoice_id = ? ORDER BY id');
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $invoiceId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * Create draft supplier invoice.
 * @return array{ok:bool,id?:int,doc_no?:string,error?:string}
 */
function finance_supplier_invoice_create(
    mysqli $conn,
    int $supplierId,
    string $invoiceDate,
    array $lines,
    ?int $poId = null,
    ?int $grnId = null,
    string $supplierInvoiceNo = '',
    ?string $dueDate = null,
    float $tax = 0.0,
    string $memo = ''
): array {
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'suppliers')) {
        return ['ok' => false, 'error' => $err];
    }
    if (!finance_supplier_get($conn, $supplierId)) {
        return ['ok' => false, 'error' => 'Supplier not found.'];
    }
    if (!valid_date($invoiceDate)) {
        return ['ok' => false, 'error' => 'Invalid invoice date.'];
    }
    $clean = [];
    $subtotal = 0.0;
    foreach ($lines as $ln) {
        $desc = substr(trim((string) ($ln['description'] ?? '')), 0, 255);
        $qty = round((float) ($ln['qty'] ?? 0), 3);
        $uc = round((float) ($ln['unit_cost'] ?? 0), 4);
        $amt = isset($ln['amount']) ? round((float) $ln['amount'], 2) : round($qty * $uc, 2);
        if ($desc === '' || ($qty <= 0 && $amt <= 0)) {
            continue;
        }
        $subtotal = round($subtotal + $amt, 2);
        $clean[] = [
            'description' => $desc,
            'qty' => $qty,
            'unit_cost' => $uc,
            'amount' => $amt,
            'po_line_id' => !empty($ln['po_line_id']) ? (int) $ln['po_line_id'] : null,
            'grn_line_id' => !empty($ln['grn_line_id']) ? (int) $ln['grn_line_id'] : null,
        ];
    }
    if (!$clean) {
        return ['ok' => false, 'error' => 'Add at least one invoice line.'];
    }
    $tax = round($tax, 2);
    $total = round($subtotal + $tax, 2);
    $docNo = finance_next_doc_no($conn, 'KS-SI', 'finance_supplier_invoice', 'doc_no');
    $by = finance_actor();
    $supplierInvoiceNo = substr(trim($supplierInvoiceNo), 0, 80);
    $memo = substr(trim($memo), 0, 255);
    $dueSql = ($dueDate && valid_date($dueDate)) ? '\'' . $conn->real_escape_string($dueDate) . '\'' : 'NULL';
    $poSql = ($poId && $poId > 0) ? (string) (int) $poId : 'NULL';
    $grnSql = ($grnId && $grnId > 0) ? (string) (int) $grnId : 'NULL';

    $sql = 'INSERT INTO finance_supplier_invoice
        (doc_no, supplier_invoice_no, supplier_id, invoice_date, due_date, po_id, grn_id,
         subtotal, tax, total, status, memo, recorded_by) VALUES ('
        . '\'' . $conn->real_escape_string($docNo) . '\','
        . '\'' . $conn->real_escape_string($supplierInvoiceNo) . '\','
        . (int) $supplierId . ','
        . '\'' . $conn->real_escape_string($invoiceDate) . '\','
        . $dueSql . ',' . $poSql . ',' . $grnSql . ','
        . (float) $subtotal . ',' . (float) $tax . ',' . (float) $total . ',\'draft\','
        . '\'' . $conn->real_escape_string($memo) . '\','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not create supplier invoice.'];
    }
    $invId = (int) $conn->insert_id;
    foreach ($clean as $c) {
        $poL = $c['po_line_id'] !== null ? (string) $c['po_line_id'] : 'NULL';
        $grnL = $c['grn_line_id'] !== null ? (string) $c['grn_line_id'] : 'NULL';
        $conn->query(
            'INSERT INTO finance_supplier_invoice_line
            (invoice_id, description, qty, unit_cost, amount, po_line_id, grn_line_id) VALUES ('
            . (int) $invId . ','
            . '\'' . $conn->real_escape_string($c['description']) . '\','
            . (float) $c['qty'] . ','
            . (float) $c['unit_cost'] . ','
            . (float) $c['amount'] . ','
            . $poL . ',' . $grnL . ')'
        );
    }
    finance_audit($conn, 'supplier_invoice.create', 'supplier_invoice', $invId, ['doc_no' => $docNo]);
    return ['ok' => true, 'id' => $invId, 'doc_no' => $docNo];
}

/**
 * Run 3-way match for an invoice (uses linked PO/GRN).
 * @return array{ok:bool,run_id?:int,status?:string,error?:string}
 */
function finance_match_run_for_invoice(mysqli $conn, int $invoiceId): array
{
    ensure_finance_procurement_schema($conn);
    $inv = finance_supplier_invoice_get($conn, $invoiceId);
    if (!$inv) {
        return ['ok' => false, 'error' => 'Invoice not found.'];
    }
    $qtyTol = (float) finance_setting($conn, 'finance_match_qty_tol_pct', '2');
    $amtTol = (float) finance_setting($conn, 'finance_match_amt_tol_lkr', '50');
    $invLines = finance_supplier_invoice_lines($conn, $invoiceId);
    $poLines = [];
    if (!empty($inv['po_id'])) {
        foreach (finance_po_lines($conn, (int) $inv['po_id']) as $pl) {
            $poLines[(int) $pl['id']] = $pl;
        }
    }
    $grnLines = [];
    if (!empty($inv['grn_id'])) {
        $res = @$conn->query('SELECT * FROM finance_grn_line WHERE grn_id = ' . (int) $inv['grn_id']);
        while ($res && ($r = $res->fetch_assoc())) {
            $grnLines[(int) $r['id']] = $r;
            if (!empty($r['po_line_id'])) {
                $grnLines['po_' . (int) $r['po_line_id']] = $r;
            }
        }
        if ($res) {
            $res->free();
        }
    }

    $by = finance_actor();
    $sql = 'INSERT INTO finance_match_run
        (po_id, grn_id, invoice_id, qty_tol_pct, amt_tol_lkr, status, summary, recorded_by) VALUES ('
        . (!empty($inv['po_id']) ? (int) $inv['po_id'] : 'NULL') . ','
        . (!empty($inv['grn_id']) ? (int) $inv['grn_id'] : 'NULL') . ','
        . (int) $invoiceId . ','
        . (float) $qtyTol . ','
        . (float) $amtTol . ',\'unmatched\',\'\','
        . '\'' . $conn->real_escape_string($by) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not create match run.'];
    }
    $runId = (int) $conn->insert_id;

    $statuses = [];
    foreach ($invLines as $il) {
        $poL = null;
        $grnL = null;
        if (!empty($il['po_line_id']) && isset($poLines[(int) $il['po_line_id']])) {
            $poL = $poLines[(int) $il['po_line_id']];
        }
        if (!empty($il['grn_line_id']) && isset($grnLines[(int) $il['grn_line_id']])) {
            $grnL = $grnLines[(int) $il['grn_line_id']];
        } elseif ($poL && isset($grnLines['po_' . (int) $poL['id']])) {
            $grnL = $grnLines['po_' . (int) $poL['id']];
        }
        $poQty = $poL ? (float) $poL['qty_ordered'] : 0.0;
        $grnQty = $grnL ? (float) $grnL['qty_received'] : 0.0;
        $invQty = (float) $il['qty'];
        $poAmt = $poL ? (float) $poL['line_total'] : 0.0;
        $grnAmt = $grnL ? (float) $grnL['line_total'] : 0.0;
        $invAmt = (float) $il['amount'];

        $st = 'matched';
        $notes = '';
        if (!$poL && !$grnL) {
            $st = 'unmatched';
            $notes = 'No PO/GRN link';
        } else {
            $baseQty = $grnQty > 0 ? $grnQty : $poQty;
            if ($baseQty > 0) {
                $qtyDiffPct = abs($invQty - $baseQty) / $baseQty * 100;
                if ($qtyDiffPct > $qtyTol) {
                    $st = 'qty_mismatch';
                    $notes = 'Qty variance ' . round($qtyDiffPct, 2) . '%';
                } elseif (abs($invQty - $baseQty) > 0.0005 && $invQty < $baseQty) {
                    $st = 'partial';
                    $notes = 'Partial qty';
                }
            }
            $baseAmt = $grnAmt > 0 ? $grnAmt : $poAmt;
            if ($st === 'matched' || $st === 'partial') {
                if (abs($invAmt - $baseAmt) > $amtTol) {
                    $st = 'price_mismatch';
                    $notes = 'Amount variance ' . finance_lkr(abs($invAmt - $baseAmt));
                }
            }
        }
        $statuses[] = $st;
        $conn->query(
            'INSERT INTO finance_match_line
            (run_id, po_line_id, grn_line_id, invoice_line_id, po_qty, grn_qty, inv_qty,
             po_amount, grn_amount, inv_amount, status, notes) VALUES ('
            . (int) $runId . ','
            . (!empty($il['po_line_id']) ? (int) $il['po_line_id'] : 'NULL') . ','
            . ($grnL ? (int) $grnL['id'] : 'NULL') . ','
            . (int) $il['id'] . ','
            . (float) $poQty . ',' . (float) $grnQty . ',' . (float) $invQty . ','
            . (float) $poAmt . ',' . (float) $grnAmt . ',' . (float) $invAmt . ','
            . '\'' . $conn->real_escape_string($st) . '\','
            . '\'' . $conn->real_escape_string($notes) . '\')'
        );
    }

    $runStatus = 'matched';
    if (in_array('unmatched', $statuses, true)) {
        $runStatus = 'unmatched';
    } elseif (in_array('qty_mismatch', $statuses, true)) {
        $runStatus = 'qty_mismatch';
    } elseif (in_array('price_mismatch', $statuses, true)) {
        $runStatus = 'price_mismatch';
    } elseif (in_array('partial', $statuses, true)) {
        $runStatus = 'partial';
    }
    $summary = 'Lines: ' . count($statuses) . '; status=' . $runStatus;
    $conn->query(
        "UPDATE finance_match_run SET status='" . $conn->real_escape_string($runStatus)
        . "', summary='" . $conn->real_escape_string($summary) . "' WHERE id=" . (int) $runId
    );
    $conn->query(
        "UPDATE finance_supplier_invoice SET match_status='" . $conn->real_escape_string($runStatus)
        . "', match_run_id=" . (int) $runId . " WHERE id=" . (int) $invoiceId
    );
    finance_audit($conn, 'match.run', 'match_run', $runId, ['invoice_id' => $invoiceId, 'status' => $runStatus]);
    return ['ok' => true, 'run_id' => $runId, 'status' => $runStatus];
}

/**
 * Post supplier invoice to AP (Dr 1290 / Cr 2200) only when matched or override remarks provided.
 * @return array{ok:bool,journal_id?:int,error?:string}
 */
function finance_supplier_invoice_post(mysqli $conn, int $invoiceId, string $overrideRemarks = ''): array
{
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'suppliers')) {
        return ['ok' => false, 'error' => $err];
    }
    $inv = finance_supplier_invoice_get($conn, $invoiceId);
    if (!$inv || $inv['status'] !== 'draft') {
        return ['ok' => false, 'error' => 'Draft invoice not found.'];
    }
    $match = finance_match_run_for_invoice($conn, $invoiceId);
    if (empty($match['ok'])) {
        return $match;
    }
    $matchStatus = $match['status'] ?? 'unmatched';
    $overrideRemarks = substr(trim($overrideRemarks), 0, 255);
    if ($matchStatus !== 'matched' && $overrideRemarks === '') {
        return [
            'ok' => false,
            'error' => 'Invoice match status is ' . $matchStatus . '. Provide override remarks to post AP.',
            'match_status' => $matchStatus,
            'run_id' => $match['run_id'] ?? null,
        ];
    }
    $total = round((float) $inv['total'], 2);
    if ($total <= 0) {
        return ['ok' => false, 'error' => 'Invoice total must be positive.'];
    }
    $je = finance_journal_post(
        $conn,
        $inv['invoice_date'],
        'procurement',
        'AP ' . $inv['doc_no'],
        [
            ['coa_code' => '1290', 'debit' => $total, 'credit' => 0, 'line_memo' => 'Clear GRN / receive AP'],
            ['coa_code' => '2200', 'debit' => 0, 'credit' => $total, 'line_memo' => 'Accounts payable'],
        ],
        'supplier_invoice',
        $invoiceId
    );
    if (empty($je['ok'])) {
        return $je;
    }
    $jid = (int) $je['id'];
    $ovrSql = $overrideRemarks !== '' ? '\'' . $conn->real_escape_string($overrideRemarks) . '\'' : 'NULL';
    $conn->query(
        "UPDATE finance_supplier_invoice SET status='posted', journal_id=" . $jid
        . ', override_remarks=' . $ovrSql . ' WHERE id=' . (int) $invoiceId
    );
    finance_audit($conn, 'supplier_invoice.post', 'supplier_invoice', $invoiceId, [
        'journal_id' => $jid,
        'match_status' => $matchStatus,
    ]);
    return ['ok' => true, 'journal_id' => $jid, 'match_status' => $matchStatus];
}

/* ---------- EDI / CSV import ---------- */

/**
 * Parse CSV text into staging import. Column map keys: supplier_invoice_no, invoice_date, po_no, sku, description, qty, unit_cost, amount
 * @return array{ok:bool,id?:int,row_count?:int,error?:string}
 */
function finance_edi_import_csv(
    mysqli $conn,
    string $csvText,
    array $columnMap,
    ?int $supplierId = null,
    string $sourceName = 'upload.csv'
): array {
    ensure_finance_procurement_schema($conn);
    if ($err = finance_procurement_guard($conn, 'suppliers')) {
        return ['ok' => false, 'error' => $err];
    }
    $csvText = trim($csvText);
    if ($csvText === '') {
        return ['ok' => false, 'error' => 'Empty CSV.'];
    }
    $lines = preg_split('/\r\n|\r|\n/', $csvText) ?: [];
    if (count($lines) < 2) {
        return ['ok' => false, 'error' => 'CSV needs a header and at least one data row.'];
    }
    $header = str_getcsv(array_shift($lines));
    $header = array_map(static function ($h) {
        return strtolower(trim((string) $h));
    }, $header);
    $mapIdx = [];
    foreach ($columnMap as $field => $colName) {
        $colName = strtolower(trim((string) $colName));
        $idx = array_search($colName, $header, true);
        if ($idx === false) {
            // try field name itself
            $idx = array_search(strtolower((string) $field), $header, true);
        }
        if ($idx !== false) {
            $mapIdx[$field] = (int) $idx;
        }
    }
    // Use !isset — empty(0) is true when a mapped column is the first CSV header.
    if (!isset($mapIdx['description']) && !isset($mapIdx['sku']) && !isset($mapIdx['amount'])) {
        return ['ok' => false, 'error' => 'Could not map required CSV columns.'];
    }

    $by = finance_actor();
    $sourceName = substr(trim($sourceName), 0, 160);
    $supSql = ($supplierId && $supplierId > 0) ? (string) (int) $supplierId : 'NULL';
    $conn->query(
        'INSERT INTO finance_edi_import (source_name, format, supplier_id, status, row_count, recorded_by) VALUES ('
        . '\'' . $conn->real_escape_string($sourceName) . '\',\'csv\','
        . $supSql . ',\'staged\',0,'
        . '\'' . $conn->real_escape_string($by) . '\')'
    );
    $importId = (int) $conn->insert_id;
    $count = 0;
    $lineNo = 0;
    foreach ($lines as $raw) {
        if (trim($raw) === '') {
            continue;
        }
        $lineNo++;
        $cols = str_getcsv($raw);
        $get = static function (string $f) use ($mapIdx, $cols): string {
            if (!isset($mapIdx[$f])) {
                return '';
            }
            $i = $mapIdx[$f];
            return isset($cols[$i]) ? trim((string) $cols[$i]) : '';
        };
        $invNo = substr($get('supplier_invoice_no'), 0, 80);
        $invDate = $get('invoice_date');
        $invDateSql = (valid_date($invDate)) ? '\'' . $conn->real_escape_string($invDate) . '\'' : 'NULL';
        $poNo = substr($get('po_no'), 0, 40);
        $sku = substr($get('sku'), 0, 60);
        $desc = substr($get('description'), 0, 255);
        $qty = round((float) str_replace(',', '', $get('qty')), 3);
        $uc = round((float) str_replace(',', '', $get('unit_cost')), 4);
        $amtRaw = $get('amount');
        $amt = $amtRaw !== '' ? round((float) str_replace(',', '', $amtRaw), 2) : round($qty * $uc, 2);
        $rawJson = json_encode($cols, JSON_UNESCAPED_UNICODE);
        $conn->query(
            'INSERT INTO finance_edi_import_line
            (import_id, line_no, supplier_invoice_no, invoice_date, po_no, sku, description, qty, unit_cost, amount, raw_json)
            VALUES ('
            . (int) $importId . ','
            . (int) $lineNo . ','
            . '\'' . $conn->real_escape_string($invNo) . '\','
            . $invDateSql . ','
            . '\'' . $conn->real_escape_string($poNo) . '\','
            . '\'' . $conn->real_escape_string($sku) . '\','
            . '\'' . $conn->real_escape_string($desc) . '\','
            . (float) $qty . ','
            . (float) $uc . ','
            . (float) $amt . ','
            . '\'' . $conn->real_escape_string((string) $rawJson) . '\')'
        );
        $count++;
    }
    $conn->query('UPDATE finance_edi_import SET row_count = ' . (int) $count . ' WHERE id = ' . (int) $importId);
    finance_audit($conn, 'edi.import', 'edi_import', $importId, ['rows' => $count]);
    return ['ok' => true, 'id' => $importId, 'row_count' => $count];
}

function finance_edi_import_lines(mysqli $conn, int $importId): array
{
    ensure_finance_procurement_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM finance_edi_import_line WHERE import_id = ? ORDER BY line_no');
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $importId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}
