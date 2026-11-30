<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (($_SESSION['auth_type'] ?? '') !== 'staff' || empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

http_response_code(501);
echo json_encode([
    'error' => 'Not Implemented',
    'message' => 'The scout JSON API is not available. Use the web pages under /pages/ instead.',
]);
