<?php
require_once __DIR__ . '/../includes/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Not authorised</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<main class="ks-auth">
    <div class="ks-auth-card text-center">
        <h1>Not authorised</h1>
        <?php $unlinked = ($_SESSION['auth_type'] ?? '') === 'staff' && access_level() === ACCESS_NONE; ?>
        <p class="ks-auth-lead">
            <?php if ($unlinked): ?>
                Your account is not linked to a scout leader or district post, so it has no access to scout records yet. Ask an administrator to link your email in the Leaders app or to set your access in Staff access.
            <?php else: ?>
                Your account cannot open this page. Ask an administrator if you need access.
            <?php endif; ?>
        </p>
        <?php if ($unlinked): ?>
            <a class="btn btn-primary" href="/pages/Logout.php">Sign out</a>
        <?php else: ?>
            <a class="btn btn-primary" href="/">Home</a>
        <?php endif; ?>
    </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
