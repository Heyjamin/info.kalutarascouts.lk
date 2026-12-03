<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SESSION['auth_type'] ?? '') === 'staff' && isset($_SESSION['user_id'])) {
    header('Location: /index.php');
    exit();
}

$errors = [];
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('login', $guardError)) {
        $errors['login'] = $guardError ?? 'The security check did not finish. Reload the page and try again.';
    } else {
        $username = request_string('username', 60);
        $password = (string) ($_POST['password'] ?? '');
        $fieldErr = null;
        if (!validate_username($username, $fieldErr)) {
            $errors['username'] = $fieldErr;
        }
        if ($password === '' || mb_strlen($password) > 200) {
            $errors['password'] = $password === '' ? 'Enter your password.' : 'That password is not valid. Try again.';
        }
        if (!$errors) {
            if (staff_attempt($conn_wdb, $username, $password)) {
                header('Location: /index.php');
                exit();
            }
            $errors['login'] = 'Those sign-in details were not recognised, or the account is not active. Check the username and password, then try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff sign in · <?php echo h(brand_product_name()); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-auth">
<main class="auth-panel">
        <div class="auth-card">
            <div class="auth-brand">
                <img src="<?php echo h(brand_logo_url('512')); ?>" alt="" width="76" height="76">
                <h2><?php echo h(brand_product_name()); ?></h2>
                <p class="auth-visual-org"><?php echo h(brand_org_name()); ?></p>
                <p class="auth-visual-line">Membership, awards, and scout records for the district.</p>
            </div>
            <p class="auth-switch"><a href="ScoutLogin.php">Scout PIN access →</a></p>
            <h1>Staff sign in</h1>
            <p class="lede">Use the same district account as the Leaders app.</p>
            <form method="post" autocomplete="on" novalidate>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                           maxlength="60" required value="<?php echo h($username); ?>">
                    <?php if (isset($errors['username'])): ?><div class="text-danger"><?php echo h($errors['username']); ?></div><?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" maxlength="200" required>
                    <?php if (isset($errors['password'])): ?><div class="text-danger"><?php echo h($errors['password']); ?></div><?php endif; ?>
                </div>
                <div class="form-security"><?php echo turnstile_widget('login'); ?></div>
                <?php if (isset($errors['login'])): ?>
                    <div class="alert alert-danger py-2"><?php echo h($errors['login']); ?></div>
                <?php endif; ?>
                <div class="auth-actions">
                    <button type="submit" class="btn btn-primary">Sign in</button>
                    <a class="btn btn-secondary" href="ScoutLogin.php">Scout PIN</a>
                </div>
            </form>
            <p class="auth-note">
                Accounts are managed in the
                <a href="<?php echo h(WDB_LEADERS_URL); ?>" target="_blank" rel="noopener">Leaders app</a>.
            </p>
        </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
