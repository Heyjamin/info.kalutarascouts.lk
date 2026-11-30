<?php
session_start();
header('Content-Type: application/json');

// Require an authenticated non-guest session for any API access
if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] === 0 || ($_SESSION['user_role'] ?? '') === 'guest') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// JSON scout CRUD helpers are not implemented yet — keep endpoint closed safely
http_response_code(501);
echo json_encode([
    'error' => 'Not Implemented',
    'message' => 'The scout JSON API is not available. Use the web pages under /pages/ instead.'
]);
