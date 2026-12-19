<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Who assigned, changed or removed an award or proficiency badge, and when.
require_staff();
if (!access_can_view_progress_log()) {
    access_deny();
}

$filterKind = request_enum('kind', ['all', 'award', 'proficiency'], 'all', 'GET');
$filterReg = request_string('reg', 50, 'GET');
$actions = [
    'award' => ['award.add', 'award.edit', 'award.remove'],
    'proficiency' => ['prof.add', 'proficiency.edit', 'proficiency.remove'],
];
$use = $filterKind === 'all' ? array_merge($actions['award'], $actions['proficiency']) : $actions[$filterKind];
$in = "'" . implode("','", $use) . "'";

$where = "l.action IN ($in)";
$types = '';
$params = [];
if ($filterReg !== '') {
    $where .= ' AND l.sc_RegNo LIKE ?';
    $types .= 's';
    $params[] = '%' . $filterReg . '%';
}
$sql = "SELECT l.created_at, l.sc_RegNo, l.actor_name, l.action, l.summary, l.meta_json,
               CONCAT_WS(' ', s.sc_firstName, s.sc_lastName) AS scout_name
        FROM scout_activity_log l
        LEFT JOIN scout s ON s.sc_RegNo = l.sc_RegNo
        WHERE $where
        ORDER BY l.created_at DESC, l.id DESC
        LIMIT 5000";
$rows = [];
$stmt = @$conn->prepare($sql);
if ($stmt) {
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
}

$actionLabels = [
    'award.add' => 'Award assigned', 'award.edit' => 'Award changed', 'award.remove' => 'Award removed',
    'prof.add' => 'Proficiency assigned', 'proficiency.edit' => 'Proficiency changed', 'proficiency.remove' => 'Proficiency removed',
];
$levelLabels = ['district' => 'District', 'badge_secretary' => 'Badge Secretary', 'leader' => 'Scout leader', 'none' => '—'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress log</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('scroll-text', 'ks-icon', 20); ?> Progress log</h2>
            <p class="lede">Awards and proficiency badges recorded across the district register.</p>
        </div>
    </div>
    <form method="get" class="ks-sheet ks-filterbar">
        <div class="ks-filter-field">
            <label class="form-label" for="kind">Show</label>
            <select class="form-select" id="kind" name="kind">
                <option value="all" <?php echo $filterKind === 'all' ? 'selected' : ''; ?>>Awards and proficiencies</option>
                <option value="award" <?php echo $filterKind === 'award' ? 'selected' : ''; ?>>Awards only</option>
                <option value="proficiency" <?php echo $filterKind === 'proficiency' ? 'selected' : ''; ?>>Proficiencies only</option>
            </select>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="reg">Registration number</label>
            <input class="form-control" id="reg" name="reg" maxlength="50" value="<?php echo h($filterReg); ?>" placeholder="Part of a registration number">
        </div>
        <div class="ks-filter-actions">
            <button class="btn btn-primary" type="submit"><?php echo ks_icon('funnel', 'ks-icon', 16); ?> Filter</button>
            <a class="btn btn-secondary" href="ProgressLog.php"><?php echo ks_icon('rotate-ccw', 'ks-icon', 16); ?> Reset</a>
        </div>
    </form>
    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Progress log" data-page-length="25" data-order-col="1" data-order-dir="desc">
            <thead>
            <tr>
                <th>When</th>
                <th>Scout</th>
                <th>Change</th>
                <th>Details</th>
                <th>By</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
                $meta = json_decode((string) ($r['meta_json'] ?? ''), true);
                $meta = is_array($meta) ? $meta : [];
                $detail = [];
                if (!empty($meta['passed'])) {
                    $detail[] = 'Passed ' . $meta['passed'];
                }
                if (!empty($meta['examiner'])) {
                    $detail[] = 'Examiner ' . $meta['examiner'];
                }
                if (!empty($meta['previous_passed']) && ($meta['previous_passed'] !== ($meta['passed'] ?? ''))) {
                    $detail[] = 'was ' . $meta['previous_passed'];
                }
                if (!empty($meta['previous_examiner']) && ($meta['previous_examiner'] !== ($meta['examiner'] ?? ''))) {
                    $detail[] = 'was examiner ' . $meta['previous_examiner'];
                }
                $level = (string) ($meta['acting_as'] ?? '');
                ?>
                <tr>
                    <td class="text-nowrap" data-order="<?php echo h((string) strtotime((string) $r['created_at'])); ?>"><?php echo h(date('d M Y H:i', strtotime((string) $r['created_at']))); ?></td>
                    <td>
                        <a href="ScoutReport.php?reg=<?php echo urlencode((string) $r['sc_RegNo']); ?>"><?php echo h((string) $r['sc_RegNo']); ?></a>
                        <?php if (trim((string) $r['scout_name']) !== ''): ?><br><small class="text-muted"><?php echo h_upper($r['scout_name']); ?></small><?php endif; ?>
                    </td>
                    <td>
                        <strong><?php echo h($actionLabels[$r['action']] ?? $r['action']); ?></strong><br>
                        <small class="text-muted"><?php echo h(preg_replace('/^[^:]+:\s*/', '', (string) $r['summary'])); ?></small>
                    </td>
                    <td><small><?php echo h(implode(' · ', $detail)); ?></small></td>
                    <td>
                        <?php echo h((string) $r['actor_name']); ?>
                        <?php if ($level !== ''): ?><br><small class="text-muted"><?php echo h($levelLabels[$level] ?? $level); ?></small><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
