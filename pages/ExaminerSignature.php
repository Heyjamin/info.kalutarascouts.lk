<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_staff();
if (!examiner_signature_can_view()) {
    access_deny();
}
$id = request_int('id', 0, 'GET');
$file = examiner_signature_file($conn, $id);
if ($file === null) {
    http_response_code(404);
    echo 'Signature not found.';
    exit();
}
$mime = 'application/octet-stream';
if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detected = (string) $finfo->file($file);
    if (in_array($detected, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $mime = $detected;
    }
}
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string) filesize($file));
readfile($file);
exit();
