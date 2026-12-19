<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$month = request_int('month', (int) date('n'));
$year = request_int('year', (int) date('Y'));
$bankAccountId = request_int('bank_account_id', 0);
$resolvedRecon = finance_bank_resolve($conn, $bankAccountId, false);
$reconAccount = !empty($resolvedRecon['ok']) ? $resolvedRecon['account'] : finance_bank_primary($conn);
$bankAccountId = (int) ($reconAccount['id'] ?? 0);
$bookOps = (string) ($reconAccount['ops_code'] ?? 'bank');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['save', 'review'], 'save');
    if (!form_guard('finance-recon', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($do === 'save' && finance_can_reconcile($conn)) {
        $month = request_int('period_month', $month);
        $year = request_int('period_year', $year);
        $stmtDate = request_string('statement_date', 12) ?: date('Y-m-d');
        $stmtBal = finance_parse_money_input(request_string('statement_ending_balance', 20), false);
        $outDep = finance_parse_money_input(request_string('outstanding_deposits', 20), true, 0.0);
        $outWd = finance_parse_money_input(request_string('outstanding_withdrawals', 20), true, 0.0);
        $notes = request_string('notes', 200);
        if ($month < 1 || $month > 12) {
            $error = 'Period month must be from 1 to 12.';
        } elseif ($year < 1900 || $year > 2100) {
            $error = 'Enter a valid period year.';
        } elseif (!valid_date($stmtDate)) {
            $error = 'Enter a valid statement date.';
        } elseif ($stmtBal === null) {
            $error = 'Statement ending balance must be a valid LKR amount (numbers only, max 2 decimals).';
        } elseif ($outDep === null || $outWd === null) {
            $error = 'Outstanding deposits and withdrawals must be valid LKR amounts (numbers only, max 2 decimals).';
        } else {
            $book = finance_account_balance($conn, $bookOps);
            $adjusted = $stmtBal + $outDep - $outWd;
            $by = finance_actor();
            $esc = static function ($s) use ($conn) {
                return $conn->real_escape_string((string) $s);
            };
            $q = 'INSERT INTO finance_bank_reconciliation
                (bank_account_id, period_month, period_year, statement_date, statement_ending_balance, book_balance,
                 outstanding_deposits, outstanding_withdrawals, adjusted_balance, status, prepared_by, prepared_at, notes)
                VALUES (' . (int) $bankAccountId . ',' . (int) $month . ',' . (int) $year . ',\'' . $esc($stmtDate) . '\',' . (float) $stmtBal . ',' . (float) $book . ','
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
        }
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
$st = $conn->prepare('SELECT * FROM finance_bank_reconciliation WHERE bank_account_id=? AND period_month=? AND period_year=? LIMIT 1');
if ($st) {
    $st->bind_param('iii', $bankAccountId, $month, $year);
    $st->execute();
    $res = $st->get_result();
    $current = $res ? $res->fetch_assoc() : null;
    $st->close();
}
$book = finance_account_balance($conn, $bookOps);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank reconciliation</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('list-checks', 'ks-icon', 20); ?> Bank reconciliation</h2>
            <p class="lede">Monthly reconcile of district bank. Preparer and reviewer must be different people.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3" data-finance-form novalidate style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:flex-end;">
        <div>
            <label class="form-label" for="bank_account_id">Account</label>
            <select class="form-select" id="bank_account_id" name="bank_account_id">
                <?php foreach (finance_bank_accounts($conn, 'district', false) as $b): ?>
                    <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['id'] === $bankAccountId ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="recon_month">Month</label>
            <input type="number" id="recon_month" min="1" max="12" class="form-control" name="month" data-finance-int required value="<?php echo (int) $month; ?>">
        </div>
        <div>
            <label class="form-label" for="recon_year">Year</label>
            <input type="number" id="recon_year" min="1900" max="2100" class="form-control" name="year" data-finance-int required value="<?php echo (int) $year; ?>">
        </div>
        <button class="btn btn-secondary" type="submit">Open</button>
    </form>

    <p>Book bank balance now: <strong class="finance-amount" style="display:inline"><?php echo h(finance_lkr($book)); ?></strong>
        <?php if ($current): ?> · Status: <strong><?php echo h($current['status']); ?></strong><?php endif; ?></p>

    <?php if (finance_can_reconcile($conn)): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="save">
        <input type="hidden" name="bank_account_id" value="<?php echo (int) $bankAccountId; ?>">
        <input type="hidden" name="period_month" value="<?php echo (int) $month; ?>">
        <input type="hidden" name="period_year" value="<?php echo (int) $year; ?>">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="statement_date">Statement date</label>
                <input type="date" class="form-control" id="statement_date" name="statement_date" value="<?php echo h($current['statement_date'] ?? date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-4 finance-money-field">
                <label class="form-label" for="statement_ending_balance">Statement ending balance <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="statement_ending_balance" name="statement_ending_balance" data-finance-money required value="<?php echo h(isset($current['statement_ending_balance']) ? number_format((float) $current['statement_ending_balance'], 2, '.', '') : ''); ?>">
            </div>
            <div class="col-md-4 finance-money-field">
                <label class="form-label" for="outstanding_deposits">Outstanding deposits <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="outstanding_deposits" name="outstanding_deposits" data-finance-money data-money-allow-empty="1" value="<?php echo h(isset($current['outstanding_deposits']) ? number_format((float) $current['outstanding_deposits'], 2, '.', '') : '0.00'); ?>">
            </div>
            <div class="col-md-4 finance-money-field">
                <label class="form-label" for="outstanding_withdrawals">Outstanding withdrawals <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="outstanding_withdrawals" name="outstanding_withdrawals" data-finance-money data-money-allow-empty="1" value="<?php echo h(isset($current['outstanding_withdrawals']) ? number_format((float) $current['outstanding_withdrawals'], 2, '.', '') : '0.00'); ?>">
            </div>
            <div class="col-md-8">
                <label class="form-label" for="recon_notes">Notes</label>
                <input class="form-control" id="recon_notes" name="notes" maxlength="200" value="<?php echo h($current['notes'] ?? ''); ?>">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Save &amp; submit for review</button>
    </form>
    <?php endif; ?>

    <?php if ($current && $current['status'] === 'submitted' && (finance_can_authorize($conn) || role_is_admin(app_role()))): ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="review">
        <input type="hidden" name="id" value="<?php echo (int) $current['id']; ?>">
        <p>Prepared by <?php echo h($current['prepared_by']); ?> · Adjusted balance <?php echo h(finance_lkr($current['adjusted_balance'])); ?></p>
        <button class="btn btn-primary" type="submit">Mark reviewed</button>
    </form>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
