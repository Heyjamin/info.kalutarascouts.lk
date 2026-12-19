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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout profile access · <?php echo h(brand_product_name()); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-auth">
<aside class="auth-visual" aria-hidden="true">
    <div class="auth-visual-media"></div>
    <div class="auth-visual-scrim"></div>
    <div class="auth-visual-content">
        <img class="auth-visual-emblem" src="<?php echo h(brand_logo_url('512')); ?>" alt="">
        <p class="auth-visual-kicker"><?php echo h(brand_national_line()); ?></p>
        <p class="auth-visual-org"><?php echo h(brand_org_name()); ?></p>
        <h2 class="auth-visual-title"><?php echo h(brand_product_name()); ?></h2>
        <p class="auth-visual-line">View your membership record, awards, and profile details securely.</p>
    </div>
</aside>

<main class="auth-panel">
    <div class="auth-card">
        <div class="auth-brand auth-brand--compact">
            <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="48" height="48">
            <div>
                <strong><?php echo h(brand_product_name()); ?></strong>
                <span><?php echo h(brand_org_name()); ?></span>
            </div>
        </div>

        <p class="auth-switch"><a href="Login.php">Choose another sign in</a></p>

        <header class="auth-intro">
            <h1><?php echo ks_icon('user-round', 'ks-icon', 22); ?> Scout Login</h1>
            <p class="lede">Enter your registration number and access PIN to open your scout profile.</p>
        </header>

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
                <button type="submit" class="btn btn-primary"><?php echo ks_icon('arrow-right', 'ks-icon', 16); ?> View my profile</button>
            </div>
        </form>
        <p class="auth-note">Forgot your PIN or do not have one? Ask your scout leader to contact ADC Admin.</p>
    </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
