<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$wasScout = ($_SESSION['auth_type'] ?? '') === 'scout';
staff_sign_out();

header('Location: ' . ($wasScout ? '/pages/ScoutLogin.php' : '/pages/Login.php'));
exit();
