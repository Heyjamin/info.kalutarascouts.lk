<?php
/**
 * Serve the portal scene background in the smallest format the browser accepts.
 * WebP is about 345 KB; the original PNG is about 3 MB.
 */

function portal_background_source(): array
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR;
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

    if (str_contains($accept, 'image/webp') && is_file($dir . 'background.webp')) {
        return [$dir . 'background.webp', 'image/webp'];
    }
    if (is_file($dir . 'background.jpg')) {
        return [$dir . 'background.jpg', 'image/jpeg'];
    }
    return [$dir . 'background.png', 'image/png'];
}

function portal_serve_background(): void
{
    [$path, $type] = portal_background_source();
    if (!is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Background not found';
        exit;
    }

    $mtime = (int) filemtime($path);
    $size = (int) filesize($path);
    $etag = '"' . dechex($mtime) . '-' . dechex($size) . '-' . substr(sha1($type), 0, 8) . '"';

    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=2592000, stale-while-revalidate=86400');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Vary: Accept');

    $noneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    $modifiedSince = strtotime((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
    if ($noneMatch === $etag || ($modifiedSince !== false && $modifiedSince >= $mtime)) {
        http_response_code(304);
        exit;
    }

    header('Content-Length: ' . (string) $size);
    readfile($path);
    exit;
}
