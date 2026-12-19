<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('scouts_manage');

$id = request_int('id', 0);
if ($id <= 0) {
    $id = request_int('id', 0, 'GET');
}
$stmt = $conn->prepare('SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, pin_issued_at, pin_issued_by FROM scout WHERE sc_Id = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$scout = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$scout) {
    flash_set('danger', 'Scout not found.');
    header('Location: Scout.php');
    exit();
}

$plainPin = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('issue-pin', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (!column_exists($conn, 'scout', 'access_pin')) {
        $error = 'PIN columns are missing. Run sql/kalutar1_info.sql on kalutar1_info first.';
    } else {
        $plainPin = issue_scout_pin($conn, $scout['sc_RegNo']);
        if ($plainPin === null) {
            $error = 'Could not issue PIN.';
        } else {
            flash_set('success', 'PIN issued. Copy it now — it will not be shown again.');
        }
    }
}
$flash = flash_pull();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Issue Scout PIN</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:520px;">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('key-round', 'ks-icon', 20); ?> Issue access PIN</h2>
        </div>
        <a class="btn btn-secondary" href="UpdateScout.php?id=<?php echo $id; ?>"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back</a>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <div class="ks-sheet">
        <p><strong><?php echo h_upper($scout['sc_firstName'] . ' ' . $scout['sc_lastName']); ?></strong><br>
            <?php echo h($scout['sc_RegNo']); ?></p>
        <?php if ($scout['pin_issued_at']): ?>
            <p class="text-muted mb-3">Last issued <?php echo h($scout['pin_issued_at']); ?> by <?php echo h($scout['pin_issued_by'] ?? ''); ?></p>
        <?php endif; ?>
        <?php if ($plainPin !== null): ?>
            <div class="alert alert-success">
                <div>New access PIN (show once):</div>
                <div class="pin-once"><?php echo h($plainPin); ?></div>
                <div class="mt-2">Give this to the scout. They sign in at <strong>Scout PIN access</strong>.</div>
            </div>
        <?php endif; ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
            <div class="form-security"><?php echo turnstile_widget('issue-pin'); ?></div>
            <button type="submit" class="btn btn-warning" <?php echo $plainPin !== null ? 'disabled' : ''; ?>>
                <?php if ($plainPin !== null): ?>
                    <?php echo ks_icon('check', 'ks-icon', 16); ?> PIN issued
                <?php else: ?>
                    <?php echo ks_icon('key-round', 'ks-icon', 16); ?> Generate / reset PIN
                <?php endif; ?>
            </button>
        </form>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
