<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SESSION['auth_type'] ?? '') === 'scout' && !empty($_SESSION['scout_reg_no'])) {
    header('Location: /pages/MyProfile.php');
    exit();
}
if (($_SESSION['auth_type'] ?? '') === 'staff' && isset($_SESSION['user_id'])) {
    header('Location: /index.php');
    exit();
}

// The first screen offers Scout, Staff, and Leader. The form opens only after that choice.
$requested = (string) ($_POST['mode'] ?? $_GET['mode'] ?? '');
$mode = in_array($requested, ['staff', 'leader'], true) ? $requested : 'choose';

$errors = [];
if (!empty($_SESSION['login_notice'])) {
    $errors['login'] = (string) $_SESSION['login_notice'];
    unset($_SESSION['login_notice']);
}
$username = '';
$nicValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if ($mode === 'leader') {
        if (!form_guard('leader-login', $guardError)) {
            $errors['login'] = $guardError ?? 'The security check did not finish. Reload the page and try again.';
        } else {
            $nicValue = request_string('nic', 20);
            $pin = sanitize_string($_POST['pin'] ?? '', 12);
            $result = leader_attempt($conn, $conn_wdb, $nicValue, $pin);
            if ($result['ok']) {
                header('Location: /index.php');
                exit();
            }
            $errors['login'] = $result['error'];
        }
    } elseif ($mode === 'staff') {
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
                $errors['login'] = trim((string) ($_SESSION['login_notice'] ?? ''));
                unset($_SESSION['login_notice']);
                if ($errors['login'] === '') {
                    $errors['login'] = 'Those sign-in details were not recognised, or the account is not active. Check the username and password, then try again.';
                }
            }
        }
    } else {
        header('Location: Login.php');
        exit();
    }
}

if ($mode === 'leader') {
    $pageTitle = 'Leader sign in';
} elseif ($mode === 'staff') {
    $pageTitle = 'Staff sign in';
} else {
    $pageTitle = 'Sign in';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($pageTitle); ?> · <?php echo h(brand_product_name()); ?></title>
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
        <p class="auth-visual-line">Choose Scout, Staff, or Leader, then sign in.</p>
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

        <?php if ($mode === 'choose'): ?>
        <header class="auth-intro">
            <h1><?php echo ks_icon('log-in', 'ks-icon', 22); ?> Sign in</h1>
            <p class="lede">Choose how you sign in. The login form opens after you pick one.</p>
        </header>
        <?php if (isset($errors['login'])): ?>
            <div class="alert alert-danger py-2"><?php echo h($errors['login']); ?></div>
        <?php endif; ?>
        <div class="auth-roles">
            <a class="auth-role auth-role--scout" href="ScoutLogin.php">
                <span class="auth-role-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M3.5 21 12 4l8.5 17"/><path d="M12 4v17"/><path d="m7.2 14.2 4.8 3.3 4.8-3.3"/><path d="M2 21h20"/></svg>
                </span>
                <span class="auth-role-copy">
                    <strong>Scout Login</strong>
                    <span>Registration number and access PIN</span>
                </span>
                <?php echo ks_icon('arrow-right', 'ks-icon', 18); ?>
            </a>
            <a class="auth-role auth-role--staff" href="Login.php?mode=staff">
                <span class="auth-role-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5.5A2.5 2.5 0 0 1 10.5 3h3A2.5 2.5 0 0 1 16 5.5V7"/><path d="M3 12h18"/></svg>
                </span>
                <span class="auth-role-copy">
                    <strong>Staff Login</strong>
                    <span>Username and password</span>
                </span>
                <?php echo ks_icon('arrow-right', 'ks-icon', 18); ?>
            </a>
            <a class="auth-role auth-role--leader" href="Login.php?mode=leader">
                <span class="auth-role-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M5 21V4"/><path d="M5 4h12l-2.2 4L17 12H5"/></svg>
                </span>
                <span class="auth-role-copy">
                    <strong>Leader Login</strong>
                    <span>NIC and warrant PIN</span>
                </span>
                <?php echo ks_icon('arrow-right', 'ks-icon', 18); ?>
            </a>
        </div>
        <?php elseif ($mode === 'leader'): ?>
        <p class="auth-switch"><a href="Login.php">Choose another sign in</a></p>
        <header class="auth-intro">
            <h1><?php echo ks_icon('id-card', 'ks-icon', 22); ?> Leader Login</h1>
            <p class="lede">Use your NIC and warrant PIN — the same credentials as the Leaders app.</p>
        </header>
        <form method="post" action="Login.php?mode=leader" autocomplete="off" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="mode" value="leader">
            <div class="mb-3">
                <label for="nic" class="form-label">NIC number</label>
                <input type="text" class="form-control" id="nic" name="nic" maxlength="20" required
                       autocomplete="username" autocapitalize="characters" autocorrect="off" spellcheck="false"
                       placeholder="e.g. 901234567V or 199012345678" value="<?php echo h($nicValue); ?>">
            </div>
            <div class="mb-3">
                <label for="pin" class="form-label">Warrant PIN</label>
                <input type="password" class="form-control" id="pin" name="pin" maxlength="12" required
                       autocomplete="current-password" autocapitalize="none" autocorrect="off" spellcheck="false">
            </div>
            <div class="form-security"><?php echo turnstile_widget('leader-login'); ?></div>
            <?php if (isset($errors['login'])): ?>
                <div class="alert alert-danger py-2"><?php echo h($errors['login']); ?></div>
            <?php endif; ?>
            <div class="auth-actions">
                <button type="submit" class="btn btn-primary"><?php echo ks_icon('log-in', 'ks-icon', 16); ?> Sign in</button>
            </div>
        </form>
        <p class="auth-note">Forgot your PIN? Ask ADC Admin. Only leaders with a current warrant can sign in.</p>
        <?php else: ?>
        <p class="auth-switch"><a href="Login.php">Choose another sign in</a></p>
        <header class="auth-intro">
            <h1><?php echo ks_icon('lock-keyhole', 'ks-icon', 22); ?> Staff Login</h1>
            <p class="lede">Sign in with your district staff account from the Leaders app.</p>
        </header>
        <form method="post" action="Login.php?mode=staff" autocomplete="on" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="mode" value="staff">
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
                <button type="submit" class="btn btn-primary"><?php echo ks_icon('log-in', 'ks-icon', 16); ?> Sign in</button>
            </div>
        </form>
        <p class="auth-note">
            Accounts are managed in the
            <a href="<?php echo h(WDB_LEADERS_URL); ?>" target="_blank" rel="noopener">Leaders app</a>.
        </p>
        <?php endif; ?>
    </div>
</main>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
