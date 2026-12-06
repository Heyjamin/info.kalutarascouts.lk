<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_collect($conn);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$type = request_enum('type', ['scout', 'leader'], 'scout', 'GET');
$q = request_string('q', 80, 'GET');
$results = [];

if ($type === 'scout') {
    foreach (finance_search_scouts($conn, $q) as $row) {
        $results[] = [
            'id' => (string) $row['id'],
            'value' => (string) $row['id'],
            'text' => $row['label'],
            'label' => $row['label'],
            'name' => $row['name'],
            'reg' => $row['reg'],
            'group' => $row['group'],
            'section' => $row['section'],
            'phone' => $row['phone'],
        ];
    }
} else {
    global $conn_wdb;
    if ($conn_wdb instanceof mysqli) {
        foreach (finance_search_leaders($conn_wdb, $q) as $row) {
            $results[] = [
                'id' => (string) $row['id'],
                'value' => (string) $row['id'],
                'text' => $row['label'],
                'label' => $row['label'],
                'name' => $row['name'],
                'reg' => $row['reg'],
                'group' => $row['group'],
                'group_id' => (string) $row['group_id'],
                'nic' => (string) ($row['nic'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
            ];
        }
    }
}

echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE);
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
    $conn_wdb->close();
}
