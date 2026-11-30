<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SESSION['auth_type'] ?? '') === 'scout' && !empty($_SESSION['scout_reg_no'])) {
    header('Location: /pages/MyProfile.php');
    exit();
}

$errors = [];
$regNo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('scout-login', $guardError)) {
        $errors['login'] = $guardError ?? 'Security check failed.';
    } else {
        $regNo = request_string('sc_RegNo', 80);
        $pin = sanitize_string($_POST['access_pin'] ?? '', 12);
        if ($regNo === '') {
            $errors['sc_RegNo'] = 'Registration number is required.';
        } elseif (!preg_match('/^[0-9A-Za-z\/\-]+$/', $regNo)) {
            $errors['sc_RegNo'] = 'Registration number format is invalid.';
        }
        if ($pin === '') {
            $errors['access_pin'] = 'Access PIN is required.';
        } elseif (!preg_match('/^\d{4,6}$/', $pin)) {
            $errors['access_pin'] = 'Access PIN must be 4–6 digits.';
        }
        if (!$errors) {
            if (scout_attempt($conn, $regNo, $pin)) {
                header('Location: /pages/MyProfile.php');
                exit();
            }
            $errors['login'] = 'Registration number or PIN is incorrect, or access is not available.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout profile access · <?php echo h(brand_product_name()); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-auth">
<header class="auth-top">
    <span></span>
    <a href="Login.php">← Staff sign in</a>
</header>
<main class="auth-stage">
    <div class="auth-card">
        <div class="brand-mark">
            <img src="<?php echo h(brand_logo_url('512')); ?>" alt="Kalutara District" width="88" height="88">
            <span class="brand-mark-text">
                <strong>Scout profile access</strong>
                <small><?php echo h(brand_org_name()); ?></small>
            </span>
        </div>
        <h1>View my record</h1>
        <p class="lede">Enter your registration number and the access PIN given by ADC Admin.</p>
        <form method="post" autocomplete="off" novalidate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label for="sc_RegNo" class="form-label">Registration number</label>
                <input type="text" class="form-control" id="sc_RegNo" name="sc_RegNo" maxlength="80" required
                       value="<?php echo h($regNo); ?>" placeholder="e.g. 14/10/001/2026/SC/M">
                <?php if (isset($errors['sc_RegNo'])): ?><div class="text-danger"><?php echo h($errors['sc_RegNo']); ?></div><?php endif; ?>
            </div>
            <div class="mb-3">
                <label for="access_pin" class="form-label">Access PIN</label>
                <input type="password" class="form-control" id="access_pin" name="access_pin" inputmode="numeric" maxlength="6" required>
                <?php if (isset($errors['access_pin'])): ?><div class="text-danger"><?php echo h($errors['access_pin']); ?></div><?php endif; ?>
            </div>
            <div class="form-security"><?php echo turnstile_widget('scout-login'); ?></div>
            <?php if (isset($errors['login'])): ?>
                <div class="alert alert-danger py-2"><?php echo h($errors['login']); ?></div>
            <?php endif; ?>
            <div class="auth-actions">
                <button type="submit" class="btn btn-primary">View my profile</button>
                <a class="btn btn-secondary" href="Login.php">Staff</a>
            </div>
        </form>
        <p class="mt-3 mb-0" style="color:var(--muted);font-size:0.8rem;">
            If you do not have a PIN, contact your Group Leader or ADC Admin.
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
