<?php
/**
 * Cheque books and register (district + shop). Additive schema only.
 */

function ensure_finance_cheques_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (function_exists('ensure_finance_schema')) {
        ensure_finance_schema($conn);
    }

    foreach ([
        "CREATE TABLE IF NOT EXISTS `finance_cheque_book` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `book_name` VARCHAR(120) NOT NULL,
          `bank_account_label` VARCHAR(120) NOT NULL DEFAULT '',
          `start_no` INT UNSIGNED NOT NULL DEFAULT 1,
          `end_no` INT UNSIGNED NOT NULL DEFAULT 1,
          `next_no` INT UNSIGNED NOT NULL DEFAULT 1,
          `scope` ENUM('district','shop') NOT NULL DEFAULT 'district',
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_by` VARCHAR(80) NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fcb_scope` (`scope`,`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_cheque` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `book_id` INT UNSIGNED NOT NULL,
          `cheque_no` VARCHAR(40) NOT NULL,
          `issue_date` DATE NULL,
          `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `payee` VARCHAR(200) NOT NULL DEFAULT '',
          `status` ENUM('blank','issued','cleared','void','stopped') NOT NULL DEFAULT 'blank',
          `cleared_on` DATE NULL,
          `void_reason` VARCHAR(255) NULL,
          `ref_type` VARCHAR(40) NULL,
          `ref_id` INT UNSIGNED NULL,
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fc_book_no` (`book_id`,`cheque_no`),
          KEY `idx_fc_status` (`status`),
          KEY `idx_fc_ref` (`ref_type`,`ref_id`),
          KEY `idx_fc_issue` (`issue_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }
    if (!column_exists($conn, 'finance_cheque_book', 'bank_account_id')) {
        if ($conn->query('ALTER TABLE `finance_cheque_book` ADD COLUMN `bank_account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `bank_account_label`')) {
            column_exists($conn, 'finance_cheque_book', 'bank_account_id', true);
        }
    }
    if (function_exists('finance_bank_primary') && column_exists($conn, 'finance_cheque_book', 'bank_account_id')) {
        $primary = finance_bank_primary($conn);
        $shop = finance_bank_shop($conn);
        if ($primary) {
            $conn->query('UPDATE finance_cheque_book SET bank_account_id = ' . (int) $primary['id'] . ' WHERE scope = \'district\' AND (bank_account_id IS NULL OR bank_account_id = 0)');
        }
        if ($shop) {
            $conn->query('UPDATE finance_cheque_book SET bank_account_id = ' . (int) $shop['id'] . ' WHERE scope = \'shop\' AND (bank_account_id IS NULL OR bank_account_id = 0)');
        }
    }
}

function finance_cheque_books_list(mysqli $conn, ?string $scope = null, bool $activeOnly = true): array
{
    ensure_finance_cheques_schema($conn);
    $sql = 'SELECT * FROM finance_cheque_book WHERE 1=1';
    $types = '';
    $params = [];
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    if ($scope !== null && $scope !== '') {
        $sql .= ' AND scope = ?';
        $types .= 's';
        $params[] = $scope;
    }
    $sql .= ' ORDER BY scope ASC, book_name ASC';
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

/**
 * @return array{ok:bool,id?:int,error?:string}
 */
function finance_cheque_book_create(
    mysqli $conn,
    string $bookName,
    string $bankLabel,
    int $startNo,
    int $endNo,
    string $scope = 'district',
    int $bankAccountId = 0
): array {
    ensure_finance_cheques_schema($conn);
    $bookName = substr(trim($bookName), 0, 120);
    $bankLabel = substr(trim($bankLabel), 0, 120);
    $scope = $scope === 'shop' ? 'shop' : 'district';
    if ($bookName === '') {
        return ['ok' => false, 'error' => 'Enter a cheque book name.'];
    }
    if ($startNo < 1 || $endNo < $startNo) {
        return ['ok' => false, 'error' => 'Invalid cheque number range.'];
    }
    $by = finance_actor();
    $next = $startNo;
    $stmt = $conn->prepare(
        'INSERT INTO finance_cheque_book
        (book_name, bank_account_label, start_no, end_no, next_no, scope, is_active, created_by)
        VALUES (?,?,?,?,?,?,1,?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not create cheque book.'];
    }
    $stmt->bind_param('ssiisis', $bookName, $bankLabel, $startNo, $endNo, $next, $scope, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        return ['ok' => false, 'error' => 'Could not create cheque book.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    if ($bankAccountId <= 0 && function_exists('finance_bank_primary')) {
        $linked = $scope === 'shop' ? finance_bank_shop($conn) : finance_bank_primary($conn);
        $bankAccountId = (int) ($linked['id'] ?? 0);
        if ($bankLabel === '' && $linked) {
            $bankLabel = mb_substr(finance_bank_label($linked), 0, 120);
            $fix = $conn->prepare('UPDATE finance_cheque_book SET bank_account_label = ? WHERE id = ?');
            if ($fix) {
                $fix->bind_param('si', $bankLabel, $id);
                $fix->execute();
                $fix->close();
            }
        }
    }
    if ($bankAccountId > 0 && column_exists($conn, 'finance_cheque_book', 'bank_account_id')) {
        $conn->query('UPDATE finance_cheque_book SET bank_account_id = ' . (int) $bankAccountId . ' WHERE id = ' . (int) $id);
    }
    finance_audit($conn, 'cheque_book.create', 'cheque_book', $id, [
        'book_name' => $bookName,
        'scope' => $scope,
        'start_no' => $startNo,
        'end_no' => $endNo,
    ]);
    return ['ok' => true, 'id' => $id];
}

/**
 * Allocate next cheque number from book and mark issued.
 * @return array{ok:bool,id?:int,cheque_no?:string,error?:string}
 */
function finance_cheque_issue(
    mysqli $conn,
    int $bookId,
    string $issueDate,
    float $amount,
    string $payee,
    string $memo = '',
    ?string $refType = null,
    ?int $refId = null
): array {
    ensure_finance_cheques_schema($conn);
    if (!valid_date($issueDate)) {
        return ['ok' => false, 'error' => 'Invalid cheque issue date.'];
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive cheque amount.'];
    }
    $payee = substr(trim($payee), 0, 200);
    if ($payee === '') {
        return ['ok' => false, 'error' => 'Enter the payee name.'];
    }
    $memo = substr(trim($memo), 0, 255);
    $by = finance_actor();

    $started = false;
    try {
        if ($conn->begin_transaction()) {
            $started = true;
        }
        $stmt = $conn->prepare('SELECT * FROM finance_cheque_book WHERE id = ? AND is_active = 1 FOR UPDATE');
        if (!$stmt) {
            throw new RuntimeException('Cheque book not found.');
        }
        $stmt->bind_param('i', $bookId);
        $stmt->execute();
        $res = $stmt->get_result();
        $book = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$book) {
            throw new RuntimeException('Cheque book not found or inactive.');
        }
        $next = (int) $book['next_no'];
        $end = (int) $book['end_no'];
        if ($next > $end) {
            throw new RuntimeException('Cheque book is exhausted.');
        }
        $chequeNo = (string) $next;
        $refTypeVal = ($refType !== null && $refType !== '') ? $refType : null;
        $refIdVal = ($refId !== null && $refId > 0) ? (int) $refId : null;
        $refTypeSql = $refTypeVal !== null ? '\'' . $conn->real_escape_string($refTypeVal) . '\'' : 'NULL';
        $refIdSql = $refIdVal !== null ? (string) $refIdVal : 'NULL';

        $sql = 'INSERT INTO finance_cheque
            (book_id, cheque_no, issue_date, amount, payee, status, ref_type, ref_id, memo, recorded_by)
            VALUES ('
            . (int) $bookId . ','
            . '\'' . $conn->real_escape_string($chequeNo) . '\','
            . '\'' . $conn->real_escape_string($issueDate) . '\','
            . (float) $amount . ','
            . '\'' . $conn->real_escape_string($payee) . '\',\'issued\','
            . $refTypeSql . ',' . $refIdSql . ','
            . '\'' . $conn->real_escape_string($memo) . '\','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not issue cheque.');
        }
        $cid = (int) $conn->insert_id;
        $conn->query('UPDATE finance_cheque_book SET next_no = ' . ($next + 1) . ' WHERE id = ' . (int) $bookId);
        if ($started) {
            $conn->commit();
        }
        finance_audit($conn, 'cheque.issue', 'cheque', $cid, [
            'cheque_no' => $chequeNo,
            'amount' => $amount,
            'payee' => $payee,
            'book_id' => $bookId,
        ]);
        return ['ok' => true, 'id' => $cid, 'cheque_no' => $chequeNo];
    } catch (Throwable $e) {
        if ($started) {
            $conn->rollback();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_cheque_clear(mysqli $conn, int $chequeId, string $clearedOn): array
{
    ensure_finance_cheques_schema($conn);
    if (!valid_date($clearedOn)) {
        return ['ok' => false, 'error' => 'Invalid cleared date.'];
    }
    $stmt = $conn->prepare("SELECT id, status FROM finance_cheque WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Cheque not found.'];
    }
    $stmt->bind_param('i', $chequeId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return ['ok' => false, 'error' => 'Cheque not found.'];
    }
    if ($row['status'] !== 'issued') {
        return ['ok' => false, 'error' => 'Only issued cheques can be cleared.'];
    }
    $up = $conn->prepare("UPDATE finance_cheque SET status = 'cleared', cleared_on = ? WHERE id = ?");
    if (!$up) {
        return ['ok' => false, 'error' => 'Could not clear cheque.'];
    }
    $up->bind_param('si', $clearedOn, $chequeId);
    $ok = $up->execute();
    $up->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not clear cheque.'];
    }
    finance_audit($conn, 'cheque.clear', 'cheque', $chequeId, ['cleared_on' => $clearedOn]);
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_cheque_void(mysqli $conn, int $chequeId, string $reason): array
{
    return finance_cheque_set_terminal($conn, $chequeId, 'void', $reason);
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_cheque_stop(mysqli $conn, int $chequeId, string $reason): array
{
    return finance_cheque_set_terminal($conn, $chequeId, 'stopped', $reason);
}

/**
 * @param 'void'|'stopped' $status
 * @return array{ok:bool,error?:string}
 */
function finance_cheque_set_terminal(mysqli $conn, int $chequeId, string $status, string $reason): array
{
    ensure_finance_cheques_schema($conn);
    $reason = substr(trim($reason), 0, 255);
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Enter a reason.'];
    }
    if (!in_array($status, ['void', 'stopped'], true)) {
        return ['ok' => false, 'error' => 'Invalid status.'];
    }
    $stmt = $conn->prepare('SELECT id, status FROM finance_cheque WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Cheque not found.'];
    }
    $stmt->bind_param('i', $chequeId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return ['ok' => false, 'error' => 'Cheque not found.'];
    }
    if (!in_array($row['status'], ['blank', 'issued'], true)) {
        return ['ok' => false, 'error' => 'Cheque cannot be ' . $status . ' from status ' . $row['status'] . '.'];
    }
    $up = $conn->prepare('UPDATE finance_cheque SET status = ?, void_reason = ? WHERE id = ?');
    if (!$up) {
        return ['ok' => false, 'error' => 'Could not update cheque.'];
    }
    $up->bind_param('ssi', $status, $reason, $chequeId);
    $ok = $up->execute();
    $up->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not update cheque.'];
    }
    finance_audit($conn, 'cheque.' . $status, 'cheque', $chequeId, ['reason' => $reason]);
    return ['ok' => true];
}

/**
 * @param array{book_id?:int,status?:string,from?:string,to?:string,q?:string,limit?:int} $filters
 */
function finance_cheques_list(mysqli $conn, array $filters = []): array
{
    ensure_finance_cheques_schema($conn);
    $sql = 'SELECT c.*, b.book_name, b.scope, b.bank_account_label
            FROM finance_cheque c
            INNER JOIN finance_cheque_book b ON b.id = c.book_id
            WHERE 1=1';
    $types = '';
    $params = [];
    if (!empty($filters['book_id'])) {
        $sql .= ' AND c.book_id = ?';
        $types .= 'i';
        $params[] = (int) $filters['book_id'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND c.status = ?';
        $types .= 's';
        $params[] = (string) $filters['status'];
    }
    if (!empty($filters['from']) && valid_date((string) $filters['from'])) {
        $sql .= ' AND c.issue_date >= ?';
        $types .= 's';
        $params[] = (string) $filters['from'];
    }
    if (!empty($filters['to']) && valid_date((string) $filters['to'])) {
        $sql .= ' AND c.issue_date <= ?';
        $types .= 's';
        $params[] = (string) $filters['to'];
    }
    if (!empty($filters['q'])) {
        $q = '%' . trim((string) $filters['q']) . '%';
        $sql .= ' AND (c.cheque_no LIKE ? OR c.payee LIKE ? OR c.memo LIKE ?)';
        $types .= 'sss';
        $params[] = $q;
        $params[] = $q;
        $params[] = $q;
    }
    $sql .= ' ORDER BY c.id DESC';
    $limit = isset($filters['limit']) ? max(1, min(500, (int) $filters['limit'])) : 200;
    $sql .= ' LIMIT ' . $limit;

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

function finance_cheque_get(mysqli $conn, int $id): ?array
{
    ensure_finance_cheques_schema($conn);
    $stmt = $conn->prepare(
        'SELECT c.*, b.book_name, b.scope, b.bank_account_label
         FROM finance_cheque c
         INNER JOIN finance_cheque_book b ON b.id = c.book_id
         WHERE c.id = ? LIMIT 1'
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
