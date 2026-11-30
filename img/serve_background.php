<?php
/**
 * Serve background.png through PHP so CSS can load it even when
 * Apache hotlink rules block direct PNG requests with empty Referer.
 */
$path = __DIR__ . DIRECTORY_SEPARATOR . 'background.png';
if (!is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Background not found';
    exit;
}

$mtime = (int) filemtime($path);
$etag = '"' . dechex($mtime) . '-' . dechex(filesize($path)) . '"';
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

if (
    (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
    || (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime)
) {
    http_response_code(304);
    exit;
}

readfile($path);
