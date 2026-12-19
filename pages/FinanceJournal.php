<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$canPost = finance_can_collect($conn) || (function_exists('role_is_admin') && role_is_admin(app_role()));
$postable = finance_coa_list($conn, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canPost) {
    $guardError = null;
    $action = request_enum('do', ['post', 'reverse'], '');
    if (!form_guard('finance-journal', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'reverse') {
        $jid = request_int('journal_id', 0);
        $date = request_string('reverse_date', 12) ?: date('Y-m-d');
        $memo = request_string('reverse_memo', 200);
        $result = finance_journal_reverse($conn, $jid, $date, $memo);
        if (!empty($result['ok'])) {
            flash_set('success', 'Reversal journal ' . h($result['journal_no'] ?? '') . ' posted.');
            header('Location: FinanceJournal.php');
            exit();
        }
        $error = $result['error'] ?? 'Reversal failed.';
    } elseif ($action === 'post') {
        $date = request_string('journal_date', 12) ?: date('Y-m-d');
        $memo = request_string('memo', 255);
        $codes = $_POST['coa_code'] ?? [];
        $debits = $_POST['debit'] ?? [];
        $credits = $_POST['credit'] ?? [];
        $lineMemos = $_POST['line_memo'] ?? [];
        if (!is_array($codes)) {
            $codes = [];
        }
        $lines = [];
        foreach ($codes as $i => $code) {
            $code = trim((string) $code);
            $dRaw = is_array($debits) ? (string) ($debits[$i] ?? '') : '';
            $cRaw = is_array($credits) ? (string) ($credits[$i] ?? '') : '';
            $d = finance_parse_money_input($dRaw, true, 0.0);
            $c = finance_parse_money_input($cRaw, true, 0.0);
            if ($code === '' || ($d === null && $c === null)) {
                continue;
            }
            $lines[] = [
                'coa_code' => $code,
                'debit' => (float) ($d ?? 0),
                'credit' => (float) ($c ?? 0),
                'line_memo' => is_array($lineMemos) ? substr(trim((string) ($lineMemos[$i] ?? '')), 0, 255) : '',
            ];
        }
        if (!valid_date($date)) {
            $error = 'Enter a valid journal date.';
        } elseif ($memo === '') {
            $error = 'Enter a journal memo.';
        } else {
            $result = finance_journal_post($conn, $date, 'manual', $memo, $lines);
            if (!empty($result['ok'])) {
                flash_set('success', 'Journal ' . ($result['journal_no'] ?? '') . ' posted.');
                header('Location: FinanceJournal.php');
                exit();
            }
            $error = $result['error'] ?? 'Could not post journal.';
        }
    }
}

$journals = [];
$res = @$conn->query('SELECT * FROM finance_journal ORDER BY id DESC LIMIT 100');
while ($res && ($row = $res->fetch_assoc())) {
    $journals[] = $row;
}
if ($res) {
    $res->free();
}
$viewId = request_int('id', 0, 'GET');
$viewLines = [];
if ($viewId > 0) {
    $lr = @$conn->query('SELECT * FROM finance_journal_line WHERE journal_id = ' . (int) $viewId . ' ORDER BY id');
    while ($lr && ($row = $lr->fetch_assoc())) {
        $viewLines[] = $row;
    }
    if ($lr) {
        $lr->free();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journals</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Accounting</p>
            <h1><?php echo ks_icon('notebook-pen', 'ks-icon', 26); ?> Journals</h1>
            <p class="lede">Manual journal entries against postable COA accounts, with recent postings and reversals.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Recent</span>
                <strong><?php echo count($journals); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Postable accounts</span>
                <strong><?php echo count($postable); ?></strong>
            </div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/AccountingSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canPost, 'Collect', 'Journal posting is limited to collectors and administrators.'); ?>

    <?php if ($canPost): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="post">
        <h3 style="margin-top:0;"><?php echo ks_icon('plus', 'ks-icon', 18); ?> Manual journal</h3>
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label" for="journal_date">Date</label>
                <input type="date" class="form-control" id="journal_date" name="journal_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-9">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255" required placeholder="Purpose of this journal">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm" id="je-lines">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th class="finance-amount">Debit</th>
                        <th class="finance-amount">Credit</th>
                        <th>Line memo</th>
                    </tr>
                </thead>
                <tbody>
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <tr>
                        <td>
                            <select class="form-select" name="coa_code[]" data-no-search="1">
                                <option value="">—</option>
                                <?php foreach ($postable as $a): ?>
                                    <option value="<?php echo h($a['code']); ?>"><?php echo h($a['code'] . ' · ' . $a['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input class="form-control finance-money-input" name="debit[]" data-finance-money></td>
                        <td><input class="form-control finance-money-input" name="credit[]" data-finance-money></td>
                        <td><input class="form-control" name="line_memo[]" maxlength="255"></td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary" type="submit">Post journal</button>
    </form>
    <?php endif; ?>

    <?php if ($viewId > 0 && $viewLines): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Journal #<?php echo (int) $viewId; ?> lines</h3>
        <table class="table table-sm mb-0">
            <thead><tr><th>COA</th><th class="finance-amount">Debit</th><th class="finance-amount">Credit</th><th>Memo</th></tr></thead>
            <tbody>
            <?php foreach ($viewLines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['coa_code']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['debit'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['credit'])); ?></td>
                    <td><?php echo h($ln['line_memo'] ?? ''); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Journals" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>No</th>
                    <th>Date</th>
                    <th>Source</th>
                    <th>Status</th>
                    <th>Memo</th>
                    <th>By</th>
                    <th class="no-export no-sort">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($journals as $j): ?>
                <tr>
                    <td data-order="<?php echo (int) $j['id']; ?>"><?php echo (int) $j['id']; ?></td>
                    <td><?php echo h($j['journal_no']); ?></td>
                    <td><?php echo h($j['journal_date']); ?></td>
                    <td><?php echo h($j['source']); ?></td>
                    <td><?php echo h($j['status']); ?></td>
                    <td><?php echo h($j['memo']); ?></td>
                    <td><?php echo h($j['posted_by']); ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="FinanceJournal.php?id=<?php echo (int) $j['id']; ?>">Lines</a>
                        <?php if ($canPost && ($j['status'] ?? '') === 'posted'): ?>
                        <form method="post" class="d-inline" data-ks-confirm="Reverse this journal?" data-ks-confirm-detail="A reversing journal will be posted against these lines." data-ks-confirm-danger="1">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="reverse">
                            <input type="hidden" name="journal_id" value="<?php echo (int) $j['id']; ?>">
                            <input type="hidden" name="reverse_date" value="<?php echo h(date('Y-m-d')); ?>">
                            <button class="btn btn-sm btn-outline-secondary" type="submit">Reverse</button>
                        </form>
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
