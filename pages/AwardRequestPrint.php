<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SESSION['auth_type'] ?? '') === 'scout') {
    require_scout();
} else {
    require_staff();
}
ensure_award_request_schema($conn);

$id = request_int('id', 0, 'GET');
$request = $id > 0 ? award_request_get($conn, $id) : null;
if (!$request || !award_request_can_print($request)) {
    if (($_SESSION['auth_type'] ?? '') === 'scout') {
        header('Location: ScoutAwardRequest.php');
    } else {
        access_deny();
    }
    exit();
}
$kindLabel = $request['request_kind'] === 'progress' ? 'Progress award' : 'Proficiency badge';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($request['reference_no']); ?></title>
    <?php portal_styles('../'); ?>
    <style>
        .request-print-bar { display: flex; gap: 0.5rem; margin: 1rem 0; }
        @media print {
            .request-print-bar, .no-print { display: none !important; }
            .request-sheet { box-shadow: none; border: 0; }
        }
    </style>
</head>
<body>
<div class="container my-3 request-sheet">
    <div class="request-print-bar no-print">
        <button class="btn btn-primary" type="button" onclick="window.print()">Print / PDF</button>
        <?php if (($_SESSION['auth_type'] ?? '') === 'scout'): ?>
            <a class="btn btn-secondary" href="ScoutAwardRequest.php">Back</a>
        <?php elseif (function_exists('access_is_leader') && access_is_leader()): ?>
            <a class="btn btn-secondary" href="AwardRequest.php">Back</a>
        <?php else: ?>
            <a class="btn btn-secondary" href="AwardRequests.php">Back</a>
        <?php endif; ?>
    </div>
    <article class="scout-report">
        <?php
        render_scout_report_brand_header([
            'issued' => date('d M Y'),
            'doc_title' => 'Award request',
            'doc_code' => (string) $request['reference_no'],
        ]);
        ?>
        <section class="report-section">
            <h2 class="report-section-head">Request <?php echo h($request['reference_no']); ?></h2>
            <div class="report-meta">
                <div><span>Type</span><strong><?php echo h($kindLabel); ?></strong></div>
                <div><span>Section</span><strong><?php echo h($request['section_name']); ?></strong></div>
                <div><span>Scout group</span><strong><?php echo h($request['group_name']); ?></strong></div>
                <div><span>Requested by</span><strong><?php echo h($request['requester_label']); ?></strong></div>
                <div><span>Submitted</span><strong><?php echo h(fmt_date(substr((string) $request['submitted_at'], 0, 10))); ?></strong></div>
                <div><span>Status</span><strong><?php echo h(ucfirst((string) $request['status'])); ?></strong></div>
            </div>
            <div class="report-table-wrap">
                <table class="report-table">
                    <thead>
                    <tr>
                        <th>No.</th>
                        <th>Registration</th>
                        <th>Scout</th>
                        <th>Completed date</th>
                        <th>Age</th>
                        <th>Badge</th>
                        <th>Badge examiner</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($request['lines'] as $line): ?>
                        <tr>
                            <td><?php echo (int) $line['line_no']; ?></td>
                            <td><?php echo h($line['sc_reg_no']); ?></td>
                            <td><?php echo h($line['scout_name']); ?></td>
                            <td><?php echo h(fmt_date($line['complete_date'])); ?></td>
                            <td><?php echo h($line['age_text']); ?></td>
                            <td><?php echo h($line['item_name']); ?></td>
                            <td><?php echo h($line['examiner_name']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="report-footnote">Reference <?php echo h($request['reference_no']); ?>. This sheet is the request. Passes are recorded on the scout profile only after the Badge Secretary approves them. Examiner signatures are checked by the Badge Secretary and are not printed here.</p>
        </section>
    </article>
</div>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); }
