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
        $errors['login'] = $guardError ?? 'The security check did not finish. Reload the page and try again.';
    } else {
        $regNo = request_string('sc_RegNo', 80);
        $pin = sanitize_string($_POST['access_pin'] ?? '', 12);
        if ($regNo === '') {
            $errors['sc_RegNo'] = 'Enter the registration number.';
        } elseif (!preg_match('/^[0-9A-Za-z\/\-]+$/', $regNo)) {
            $errors['sc_RegNo'] = 'Use only letters, numbers, slashes, and dashes in the registration number.';
        }
        if ($pin === '') {
            $errors['access_pin'] = 'Enter the access PIN.';
        } elseif (!preg_match('/^\d{4,6}$/', $pin)) {
            $errors['access_pin'] = 'The access PIN is 4 to 6 digits.';
        }
        if (!$errors) {
            if (scout_attempt($conn, $regNo, $pin)) {
                header('Location: /pages/MyProfile.php');
                exit();
            }
            $errors['login'] = 'Those details do not match a scout record, or access is not available. Check the registration number and PIN.';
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
<main class="auth-panel">
        <div class="auth-card">
            <div class="auth-brand">
                <img src="<?php echo h(brand_logo_url('512')); ?>" alt="" width="76" height="76">
                <h2><?php echo h(brand_product_name()); ?></h2>
                <p class="auth-visual-org"><?php echo h(brand_org_name()); ?></p>
                <p class="auth-visual-line">Membership, awards, and scout records for the district.</p>
            </div>
            <p class="auth-switch"><a href="Login.php">← Staff sign in</a></p>
            <h1>View my record</h1>
            <p class="lede">Enter your registration number (current or previous) and your access PIN to view your record and update your details.</p>
            <form method="post" autocomplete="off" novalidate>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label for="sc_RegNo" class="form-label">Registration number</label>
                    <input type="text" class="form-control" id="sc_RegNo" name="sc_RegNo" maxlength="80" required autocapitalize="characters" autocorrect="off" spellcheck="false"
                           value="<?php echo h($regNo); ?>" placeholder="Current or previous register number">
                    <div class="form-text">You can use either your new register number or the previous one kept after a format update.</div>
                    <?php if (isset($errors['sc_RegNo'])): ?><div class="text-danger"><?php echo h($errors['sc_RegNo']); ?></div><?php endif; ?>
                </div>
                <div class="mb-3">
                    <label for="access_pin" class="form-label">Access PIN</label>
                    <input type="password" class="form-control" id="access_pin" name="access_pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" required>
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
            <p class="auth-note">Forgot your PIN or do not have one? Ask your scout leader to contact ADC Admin. You cannot reset a PIN yourself.</p>
        </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
