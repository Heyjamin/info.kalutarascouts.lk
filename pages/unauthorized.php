<?php
session_start();
require_once __DIR__ . '/../includes/portal_assets.php';
require_once __DIR__ . '/../includes/auth.php';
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
        <p class="ks-auth-lead">Your account cannot open this page. Ask an administrator if you need access.</p>
        <a class="btn btn-primary" href="/">Home</a>
    </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
