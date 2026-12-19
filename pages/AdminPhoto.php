<?php
/**
 * Profile picture of the signed-in staff member.
 * Loaded from Microsoft 365 (Microsoft Graph, by the staff email address) and cached on disk.
 * When Graph has no picture, redirects to the warrant profile picture, if there is one.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if (($_SESSION['auth_type'] ?? '') !== 'staff') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Sign in required.';
    exit();
}

$email = trim((string) ($_SESSION['staff_email'] ?? ''));
$fallback = function_exists('wdb_profile_media_url')
    ? wdb_profile_media_url((string) ($_SESSION['staff_photo'] ?? ''))
    : '';

// Release the session lock: the Graph call can take a few seconds.
session_write_close();

$photo = ($email !== '' && function_exists('graph_cached_photo')) ? graph_cached_photo($email) : null;

if ($photo !== null) {
    $etag = '"' . md5($photo['bytes']) . '"';
    header('Content-Type: ' . $photo['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    header('ETag: ' . $etag);
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        http_response_code(304);
        exit();
    }
    header('Content-Length: ' . (string) strlen($photo['bytes']));
    echo $photo['bytes'];
    exit();
}

if ($fallback !== '') {
    header('Location: ' . $fallback, true, 302);
    exit();
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Photo not found.';
