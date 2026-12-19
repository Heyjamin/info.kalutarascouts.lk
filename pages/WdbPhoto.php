<?php
/**
 * Serves warrant images from the sibling site folder on this server.
 * Leader portraits: storage/leader-photos.
 * User profile pictures: storage/profiles.
 * Group logos and scarves: storage/groups.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$auth = (string) ($_SESSION['auth_type'] ?? '');
if ($auth !== 'staff' && $auth !== 'scout') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Sign in required.';
    exit();
}

$relative = wdb_media_relative((string) ($_GET['f'] ?? ''));
$file = $relative !== '' ? wdb_storage_file($relative) : '';
if ($file === '' && preg_match('#^storage/(leader-photos|profiles)/([^/]+)$#', $relative, $m)) {
    $other = $m[1] === 'leader-photos' ? 'profiles' : 'leader-photos';
    $file = wdb_storage_file('storage/' . $other . '/' . $m[2]);
}
if ($file === '' || !is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Photo not found.';
    exit();
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$types = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
];
if (!isset($types[$ext])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Photo not found.';
    exit();
}

$mtime = (int) filemtime($file);
$size = (int) filesize($file);
$etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
header('Content-Type: ' . $types[$ext]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
if (
    (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
    || (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime((string) $_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime)
) {
    http_response_code(304);
    exit();
}
header('Content-Length: ' . (string) $size);
readfile($file);
exit();
