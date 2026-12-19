<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_award_reviewer();
ensure_award_request_schema($conn);

$id = request_int('id', 0, 'GET');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = request_int('id', 0);
}
$request = $id > 0 ? award_request_get($conn, $id) : null;
$flash = flash_pull();
$error = '';

if ($request && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['approve', 'return'], '');
    if (!form_guard('award-request-review', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($do === 'approve') {
        $result = award_request_approve($conn, $id);
        if (!empty($result['ok'])) {
            flash_set('success', 'Request ' . $request['reference_no'] . ' approved. The scout records are updated.');
            header('Location: AwardRequests.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not approve the request.';
        $request = award_request_get($conn, $id);
    } elseif ($do === 'return') {
        $result = award_request_return($conn, $id, request_string('secretary_note', 500));
        if (!empty($result['ok'])) {
            flash_set('success', 'Request ' . $request['reference_no'] . ' returned to the requester.');
            header('Location: AwardRequests.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not return the request.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review award request</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('badge-check', 'ks-icon', 20); ?> Review request</h2>
            <p class="lede">Compare each examiner signature on this screen with the signature on the scout’s paper. Leaders and scouts do not see these signatures.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="AwardRequests.php">Back to queue</a>
            <?php if ($request): ?><a class="btn btn-secondary" href="AwardRequestPrint.php?id=<?php echo (int) $request['id']; ?>">Print</a><?php endif; ?>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php if (!$request): ?>
        <div class="alert alert-warning">That request was not found.</div>
    <?php else: ?>
        <div class="ks-sheet mb-3">
            <p class="mb-1"><strong><?php echo h($request['reference_no']); ?></strong> · <?php echo h(ucfirst((string) $request['status'])); ?></p>
            <p class="mb-0"><?php echo h($request['request_kind'] === 'progress' ? 'Progress award' : 'Proficiency badge'); ?> · <?php echo h($request['section_name']); ?> · <?php echo h($request['group_name']); ?></p>
            <p class="hint mb-0">Requested by <?php echo h($request['requester_label']); ?> (<?php echo h($request['source']); ?>) on <?php echo h((string) $request['submitted_at']); ?>.</p>
            <?php if ($request['secretary_note'] !== ''): ?><p class="mb-0">Note: <?php echo h($request['secretary_note']); ?></p><?php endif; ?>
        </div>
        <div class="ks-sheet p-0 mb-3">
            <table class="table table-sm mb-0">
                <thead>
                <tr>
                    <th>Scout</th>
                    <th>Completed</th>
                    <th>Age</th>
                    <th>Badge</th>
                    <th>Examiner</th>
                    <th>Stored signature</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($request['lines'] as $line): ?>
                    <tr>
                        <td><?php echo h($line['scout_name']); ?><br><small><?php echo h($line['sc_reg_no']); ?></small></td>
                        <td><?php echo h(fmt_date($line['complete_date'])); ?></td>
                        <td><?php echo h($line['age_text']); ?></td>
                        <td><?php echo h($line['item_name']); ?></td>
                        <td><?php echo h($line['examiner_name']); ?></td>
                        <td>
                            <?php if (examiner_signature_file($conn, (int) $line['examiner_id'])): ?>
                                <img src="ExaminerSignature.php?id=<?php echo (int) $line['examiner_id']; ?>" alt="Signature of <?php echo h($line['examiner_name']); ?>" style="max-height:64px;max-width:180px;background:#fff;border:1px solid #ddd;padding:4px;">
                            <?php else: ?>
                                <span class="text-muted">No signature on file</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($request['status'] === 'submitted'): ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <form method="post" class="ks-sheet">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $request['id']; ?>">
                        <input type="hidden" name="do" value="approve">
                        <h3 class="mt-0">Approve</h3>
                        <p class="hint">This writes every row onto the scout profiles. If one row fails the age or pathway check, nothing is written.</p>
                        <button class="btn btn-primary" type="submit">Approve request</button>
                    </form>
                </div>
                <div class="col-md-6">
                    <form method="post" class="ks-sheet">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int) $request['id']; ?>">
                        <input type="hidden" name="do" value="return">
                        <h3 class="mt-0">Return</h3>
                        <label class="form-label" for="secretary_note">What must be corrected</label>
                        <textarea class="form-control" id="secretary_note" name="secretary_note" rows="3" maxlength="500" required></textarea>
                        <button class="btn btn-outline-danger mt-3" type="submit">Return to requester</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); }
