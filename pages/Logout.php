<?php
require_once __DIR__ . '/../includes/bootstrap.php';

staff_sign_out();

header('Location: /pages/Login.php');
exit();
