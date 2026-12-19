<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_cheques_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_collect($conn) || finance_can_reconcile($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['book', 'issue', 'clear', 'void', 'stop'], '');
    if (!form_guard('finance-cheques', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'book') {
        $result = finance_cheque_book_create(
            $conn,
            request_string('book_name', 120),
            request_string('bank_label', 120),
            request_int('start_no', 0),
            request_int('end_no', 0),
            request_enum('scope', ['district', 'shop'], 'district')
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Cheque book created.');
            header('Location: FinanceCheques.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not create cheque book.';
    } elseif ($action === 'issue') {
        $amount = finance_parse_money_input(request_string('amount', 20), false);
        $result = finance_cheque_issue(
            $conn,
            request_int('book_id', 0),
            request_string('issue_date', 12) ?: date('Y-m-d'),
            (float) ($amount ?? 0),
            request_string('payee', 200),
            request_string('memo', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Issued cheque #' . ($result['cheque_no'] ?? '') . '.');
            header('Location: FinanceCheques.php');
            exit();
        }
        $error = $result['error'] ?? 'Issue failed.';
    } elseif ($action === 'clear') {
        $result = finance_cheque_clear($conn, request_int('cheque_id', 0), request_string('cleared_on', 12) ?: date('Y-m-d'));
        if (!empty($result['ok'])) {
            flash_set('success', 'Cheque cleared.');
            header('Location: FinanceCheques.php');
            exit();
        }
        $error = $result['error'] ?? 'Clear failed.';
    } elseif ($action === 'void' || $action === 'stop') {
        $fn = $action === 'void' ? 'finance_cheque_void' : 'finance_cheque_stop';
        $result = $fn($conn, request_int('cheque_id', 0), request_string('reason', 255));
        if (!empty($result['ok'])) {
            flash_set('success', 'Cheque marked ' . $action . '.');
            header('Location: FinanceCheques.php');
            exit();
        }
        $error = $result['error'] ?? 'Update failed.';
    }
}

$statusFilter = request_string('status', 20, 'GET');
$books = finance_cheque_books_list($conn, null, true);
$cheques = finance_cheques_list($conn, [
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'limit' => 200,
]);
$issued = 0;
$cleared = 0;
foreach ($cheques as $c) {
    if (($c['status'] ?? '') === 'issued') {
        $issued++;
    }
    if (($c['status'] ?? '') === 'cleared') {
        $cleared++;
    }
}

$statusPill = static function (string $status): string {
    $map = [
        'issued' => 'is-open',
        'cleared' => 'is-ok',
        'void' => 'is-done',
        'stopped' => 'is-warn',
        'blank' => '',
    ];
    $cls = $map[$status] ?? '';
    return '<span class="finance-pill ' . h($cls) . '">' . h(ucfirst($status)) . '</span>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cheques</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Cash &amp; Bank</p>
            <h1><?php echo ks_icon('banknote', 'ks-icon', 26); ?> Cheques</h1>
            <p class="lede">Cheque books, issue register, and clear / void / stop payment actions.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Books</span><strong><?php echo count($books); ?></strong></div>
            <div><span class="finance-meta-label">Issued</span><strong><?php echo $issued; ?></strong></div>
            <div><span class="finance-meta-label">Cleared</span><strong><?php echo $cleared; ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/CashBankSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($canAct): ?>
    <div class="row g-3 mb-4 align-items-stretch">
        <div class="col-lg-5 d-flex">
            <form method="post" class="ks-sheet flex-fill w-100" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="book">
                <h3 class="mb-1" style="margin-top:0;">New cheque book</h3>
                <p class="hint mb-3">Register a numbered cheque leaf range for district or shop use.</p>
                <div class="row g-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label" for="book_name">Book name</label>
                        <input class="form-control" id="book_name" name="book_name" required maxlength="120" placeholder="e.g. BOC Current 2026">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label" for="bank_label">Bank label</label>
                        <input class="form-control" id="bank_label" name="bank_label" maxlength="120" placeholder="e.g. Bank of Ceylon">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label" for="start_no">Start no</label>
                        <input type="number" class="form-control w-100" id="start_no" name="start_no" min="1" required inputmode="numeric">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label" for="end_no">End no</label>
                        <input type="number" class="form-control w-100" id="end_no" name="end_no" min="1" required inputmode="numeric">
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="form-label" for="scope">Scope</label>
                        <select class="form-select w-100" id="scope" name="scope" data-no-search="1">
                            <option value="district">District</option>
                            <option value="shop">Shop</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Create book</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
        <div class="col-lg-7 d-flex">
            <form method="post" class="ks-sheet flex-fill w-100" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="issue">
                <h3 class="mb-1" style="margin-top:0;">Issue cheque</h3>
                <p class="hint mb-3">Allocate the next leaf from a book and record payee, amount, and memo.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="book_id">Book</label>
                        <select class="form-select" id="book_id" name="book_id" required data-no-search="1">
                            <option value="">— Choose —</option>
                            <?php foreach ($books as $b): ?>
                                <option value="<?php echo (int) $b['id']; ?>">
                                    <?php echo h($b['book_name'] . ' · next ' . $b['next_no'] . ' / ' . $b['end_no'] . ' (' . $b['scope'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="issue_date">Date</label>
                        <input type="date" class="form-control" id="issue_date" name="issue_date" value="<?php echo h(date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-3 finance-money-field">
                        <label class="form-label" for="ch_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="ch_amount" name="amount" data-finance-money data-money-positive="1" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payee">Payee</label>
                        <input class="form-control" id="payee" name="payee" required maxlength="200">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="memo">Memo</label>
                        <input class="form-control" id="memo" name="memo" maxlength="255" placeholder="Optional note">
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Issue cheque</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <section class="ks-sheet mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            <div>
                <h3 class="mb-1" style="margin-top:0;">Cheque register</h3>
                <p class="hint mb-0">Issued, cleared, voided, and stopped cheques.</p>
            </div>
            <form method="get" class="d-flex gap-2 align-items-end">
                <div>
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" data-no-search="1" onchange="this.form.submit()">
                        <option value="">All</option>
                        <?php foreach (['issued', 'cleared', 'void', 'stopped', 'blank'] as $st): ?>
                            <option value="<?php echo $st; ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>><?php echo h(ucfirst($st)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </section>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Cheques" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>No</th>
                    <th>Date</th>
                    <th>Book</th>
                    <th>Payee</th>
                    <th class="finance-amount">Amount</th>
                    <th>Status</th>
                    <th class="no-export no-sort">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cheques as $c): ?>
                <tr>
                    <td><?php echo (int) $c['id']; ?></td>
                    <td class="text-nowrap"><?php echo h($c['cheque_no']); ?></td>
                    <td class="text-nowrap"><?php echo h($c['issue_date']); ?></td>
                    <td><?php echo h($c['book_name'] ?? ''); ?></td>
                    <td><?php echo h($c['payee']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($c['amount'])); ?></td>
                    <td><?php echo $statusPill((string) ($c['status'] ?? '')); ?></td>
                    <td class="text-nowrap">
                        <?php if ($canAct && ($c['status'] ?? '') === 'issued'): ?>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="clear">
                            <input type="hidden" name="cheque_id" value="<?php echo (int) $c['id']; ?>">
                            <input type="hidden" name="cleared_on" value="<?php echo h(date('Y-m-d')); ?>">
                            <button class="btn btn-sm btn-primary" type="submit">Clear</button>
                        </form>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="void">
                            <input type="hidden" name="cheque_id" value="<?php echo (int) $c['id']; ?>">
                            <input type="hidden" name="reason" value="Voided from register">
                            <button class="btn btn-sm btn-secondary" type="submit" data-ks-confirm="Void this cheque?" data-ks-confirm-danger="1">Void</button>
                        </form>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="stop">
                            <input type="hidden" name="cheque_id" value="<?php echo (int) $c['id']; ?>">
                            <input type="hidden" name="reason" value="Stop payment">
                            <button class="btn btn-sm btn-outline-secondary" type="submit" data-ks-confirm="Stop this cheque?" data-ks-confirm-detail="The cheque will be marked stopped and cannot be cleared.">Stop</button>
                        </form>
                        <?php else: ?>
                            <span class="hint">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
