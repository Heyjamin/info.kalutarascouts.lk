<?php
// Dual-database configuration
// User kalutar1_scdata has access to both kalutar1_info and kalutar1_wdb.
// Schema (scouts): sql/kalutar1_info.sql
// Spec: scout youth R/W on $conn; WDB bind/auth SELECT-only on $conn_wdb.
//
// Cloudflare Turnstile — prefer .env. Site key is public; secret stays server-side only.
if (!defined('TURNSTILE_SITE_KEY')) {
    $tsSite = getenv('TURNSTILE_SITE_KEY');
    define(
        'TURNSTILE_SITE_KEY',
        ($tsSite === false || trim((string) $tsSite) === '')
            ? '0x4AAAAAAFzvY0eM8a3hYSCL'
            : trim((string) $tsSite)
    );
}
if (!defined('TURNSTILE_SECRET')) {
    $tsSecret = getenv('TURNSTILE_SECRET');
    if ($tsSecret === false || trim((string) $tsSecret) === '') {
        $tsSecret = getenv('TURNSTILE_SECRET_KEY');
    }
    define('TURNSTILE_SECRET', $tsSecret === false ? '' : trim((string) $tsSecret));
}
if (!defined('TURNSTILE_SECRET_KEY')) {
    define('TURNSTILE_SECRET_KEY', TURNSTILE_SECRET);
}

$servername = "localhost";
$username = "kalutar1_scdata";
$password = 'xb-%;$WEoKHcq!oI';

$dbname = "kalutar1_info";      // scout (student) data — read/write
$dbname_wdb = "kalutar1_wdb";   // leaders, groups, staff users — read / auth only

mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    http_response_code(500);
    die("Connection failed (info): " . $conn->connect_error);
}
if (!$conn->set_charset("utf8mb4")) {
    http_response_code(500);
    die("Error loading character set utf8mb4 (info): " . $conn->error);
}

$conn_wdb = new mysqli($servername, $username, $password, $dbname_wdb);
if ($conn_wdb->connect_error) {
    http_response_code(500);
    die("Connection failed (wdb): " . $conn_wdb->connect_error);
}
if (!$conn_wdb->set_charset("utf8mb4")) {
    http_response_code(500);
    die("Error loading character set utf8mb4 (wdb): " . $conn_wdb->error);
}
