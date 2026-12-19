<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_award_reviewer();
ensure_award_request_schema($conn);

$flash = flash_pull();
$queue = award_request_list($conn, 'queue');
$current = badge_secretary_current($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Award requests</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('badge-check', 'ks-icon', 20); ?> Award requests</h2>
            <p class="lede">Review each request against the examiner signatures, then approve it. Approval writes the passes onto the scout records.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($current): ?>
        <p class="hint">Badge Secretary <?php echo h($current['appointment_year'] . ': ' . $current['full_name']); ?><?php if ($current['contact_number'] !== ''): ?> · <?php echo h($current['contact_number']); ?><?php endif; ?></p>
    <?php endif; ?>
    <div class="ks-sheet p-0">
        <table class="table table-striped mb-0">
            <thead>
            <tr><th>Reference</th><th>Submitted</th><th>From</th><th>Type</th><th>Section</th><th>Group</th><th>Scouts</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$queue): ?>
                <tr><td colspan="8">No requests are waiting.</td></tr>
            <?php else: foreach ($queue as $row):
                $count = 0;
                $cs = $conn->prepare('SELECT COUNT(*) c FROM award_request_line WHERE request_id = ?');
                if ($cs) {
                    $rid = (int) $row['id'];
                    $cs->bind_param('i', $rid);
                    $cs->execute();
                    $count = (int) ($cs->get_result()->fetch_assoc()['c'] ?? 0);
                    $cs->close();
                }
            ?>
                <tr>
                    <td><?php echo h($row['reference_no']); ?></td>
                    <td><?php echo h((string) $row['submitted_at']); ?></td>
                    <td><?php echo h($row['requester_label']); ?> <small class="text-muted"><?php echo h($row['source']); ?></small></td>
                    <td><?php echo h($row['request_kind'] === 'progress' ? 'Progress' : 'Proficiency'); ?></td>
                    <td><?php echo h($row['section_name']); ?></td>
                    <td><?php echo h($row['group_name']); ?></td>
                    <td><?php echo (int) $count; ?></td>
                    <td><a class="btn btn-sm btn-primary" href="AwardRequestReview.php?id=<?php echo (int) $row['id']; ?>">Review</a></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); }
