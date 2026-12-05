<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$month = request_int('month', (int) date('n'));
$year = request_int('year', (int) date('Y'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['save', 'review'], 'save');
    if (!form_guard('finance-recon', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($do === 'save' && finance_can_reconcile($conn)) {
        $month = request_int('period_month', $month);
        $year = request_int('period_year', $year);
        $stmtDate = request_string('statement_date', 12) ?: date('Y-m-d');
        $stmtBal = (float) str_replace(',', '', request_string('statement_ending_balance', 20));
        $book = finance_account_balance($conn, 'bank');
        $outDep = (float) str_replace(',', '', request_string('outstanding_deposits', 20));
        $outWd = (float) str_replace(',', '', request_string('outstanding_withdrawals', 20));
        $adjusted = $stmtBal + $outDep - $outWd;
        $notes = request_string('notes', 200);
        $by = finance_actor();
        $sql = 'INSERT INTO finance_bank_reconciliation
            (period_month, period_year, statement_date, statement_ending_balance, book_balance,
             outstanding_deposits, outstanding_withdrawals, adjusted_balance, status, prepared_by, prepared_at, notes)
            VALUES (?,?,?,?,?,?,?,?,\'submitted\',?,NOW(),?)
            ON DUPLICATE KEY UPDATE statement_date=VALUES(statement_date), statement_ending_balance=VALUES(statement_ending_balance),
            book_balance=VALUES(book_balance), outstanding_deposits=VALUES(outstanding_deposits),
            outstanding_withdrawals=VALUES(outstanding_withdrawals), adjusted_balance=VALUES(adjusted_balance),
            status=\'submitted\', prepared_by=VALUES(prepared_by), prepared_at=NOW(), notes=VALUES(notes),
            reviewed_by=NULL, reviewed_at=NULL';
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('iisddddsss', $month, $year, $stmtDate, $stmtBal, $book, $outDep, $outWd, $adjusted, $by, $notes);
            // types: i i s d d d d d s s = iisdddddss - 10 params
            // Fix: 8 numbers after dates... period_month i, period_year i, statement_date s, statement_ending_balance d, book_balance d, outstanding_deposits d, outstanding_withdrawals d, adjusted_balance d, prepared_by s, notes s
            // iisdddddss
            $stmt->close();
        }
        $esc = static function ($s) use ($conn) {
            return $conn->real_escape_string((string) $s);
        };
        $q = 'INSERT INTO finance_bank_reconciliation
            (period_month, period_year, statement_date, statement_ending_balance, book_balance,
             outstanding_deposits, outstanding_withdrawals, adjusted_balance, status, prepared_by, prepared_at, notes)
            VALUES (' . (int) $month . ',' . (int) $year . ',\'' . $esc($stmtDate) . '\',' . (float) $stmtBal . ',' . (float) $book . ','
            . (float) $outDep . ',' . (float) $outWd . ',' . (float) $adjusted . ',\'submitted\',\'' . $esc($by) . '\',NOW(),\'' . $esc($notes) . '\')
            ON DUPLICATE KEY UPDATE statement_date=VALUES(statement_date), statement_ending_balance=VALUES(statement_ending_balance),
            book_balance=VALUES(book_balance), outstanding_deposits=VALUES(outstanding_deposits),
            outstanding_withdrawals=VALUES(outstanding_withdrawals), adjusted_balance=VALUES(adjusted_balance),
            status=\'submitted\', prepared_by=VALUES(prepared_by), prepared_at=NOW(), notes=VALUES(notes), reviewed_by=NULL, reviewed_at=NULL';
        if ($conn->query($q)) {
            finance_audit($conn, 'bank.recon.submit', 'bank_recon', (int) $conn->insert_id ?: null, ['month' => $month, 'year' => $year]);
            flash_set('success', 'Reconciliation submitted for review.');
            header('Location: FinanceBankRecon.php?month=' . $month . '&year=' . $year);
            exit();
        }
        $error = 'Could not save reconciliation.';
    } elseif ($do === 'review' && (finance_can_authorize($conn) || role_is_admin(app_role()))) {
        $id = request_int('id', 0);
        $row = null;
        $st = $conn->prepare('SELECT * FROM finance_bank_reconciliation WHERE id=? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $id);
            $st->execute();
            $res = $st->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $st->close();
        }
        if (!$row) {
            $error = 'Reconciliation not found.';
        } elseif (strcasecmp((string) $row['prepared_by'], finance_actor()) === 0 && !role_is_admin(app_role())) {
            $error = 'A different person must review this reconciliation.';
        } else {
            $by = finance_actor();
            $u = $conn->prepare('UPDATE finance_bank_reconciliation SET status=\'reviewed\', reviewed_by=?, reviewed_at=NOW() WHERE id=?');
            $u->bind_param('si', $by, $id);
            $u->execute();
            $u->close();
            finance_audit($conn, 'bank.recon.review', 'bank_recon', $id, null);
            flash_set('success', 'Reconciliation reviewed.');
            header('Location: FinanceBankRecon.php?month=' . (int) $row['period_month'] . '&year=' . (int) $row['period_year']);
            exit();
        }
    } else {
        $error = 'Not allowed.';
    }
}

$current = null;
$st = $conn->prepare('SELECT * FROM finance_bank_reconciliation WHERE period_month=? AND period_year=? LIMIT 1');
if ($st) {
    $st->bind_param('ii', $month, $year);
    $st->execute();
    $res = $st->get_result();
    $current = $res ? $res->fetch_assoc() : null;
    $st->close();
}
$book = finance_account_balance($conn, 'bank');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank reconciliation</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Bank reconciliation</h2><p class="lede">Monthly reconcile of district bank. Preparer and reviewer must be different people.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="get" class="ks-sheet mb-3 d-flex gap-2 align-items-end">
        <div><label class="form-label">Month</label><input type="number" min="1" max="12" class="form-control" name="month" value="<?php echo (int) $month; ?>"></div>
        <div><label class="form-label">Year</label><input type="number" class="form-control" name="year" value="<?php echo (int) $year; ?>"></div>
        <button class="btn btn-secondary" type="submit">Open</button>
    </form>

    <p>Book bank balance now: <strong>Rs. <?php echo h(finance_money($book)); ?></strong>
        <?php if ($current): ?> · Status: <strong><?php echo h($current['status']); ?></strong><?php endif; ?></p>

    <?php if (finance_can_reconcile($conn)): ?>
    <form method="post" class="ks-sheet mb-3">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="save">
        <input type="hidden" name="period_month" value="<?php echo (int) $month; ?>">
        <input type="hidden" name="period_year" value="<?php echo (int) $year; ?>">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Statement date</label><input type="date" class="form-control" name="statement_date" value="<?php echo h($current['statement_date'] ?? date('Y-m-d')); ?>" required></div>
            <div class="col-md-4"><label class="form-label">Statement ending balance</label><input class="form-control" name="statement_ending_balance" value="<?php echo h($current['statement_ending_balance'] ?? ''); ?>" required></div>
            <div class="col-md-4"><label class="form-label">Outstanding deposits</label><input class="form-control" name="outstanding_deposits" value="<?php echo h($current['outstanding_deposits'] ?? '0'); ?>"></div>
            <div class="col-md-4"><label class="form-label">Outstanding withdrawals</label><input class="form-control" name="outstanding_withdrawals" value="<?php echo h($current['outstanding_withdrawals'] ?? '0'); ?>"></div>
            <div class="col-md-8"><label class="form-label">Notes</label><input class="form-control" name="notes" value="<?php echo h($current['notes'] ?? ''); ?>"></div>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('finance-recon'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Save &amp; submit for review</button>
    </form>
    <?php endif; ?>

    <?php if ($current && $current['status'] === 'submitted' && (finance_can_authorize($conn) || role_is_admin(app_role()))): ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="review">
        <input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>">
        <p>Prepared by <?php echo h($current['prepared_by']); ?> · Adjusted balance Rs. <?php echo h(finance_money($current['adjusted_balance'])); ?></p>
        <div class="form-security"><?php echo turnstile_widget('finance-recon'); ?></div>
        <button class="btn btn-primary" type="submit">Mark reviewed</button>
    </form>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
