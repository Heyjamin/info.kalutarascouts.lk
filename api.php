<?php
header('Content-Type: application/json');
require 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        if (isset($_GET['total'])) {
            $total = fetchTotalScouts();
            echo json_encode(['total' => $total]);
        } else {
            $limit = $_GET['limit'] ?? 10;
            $offset = $_GET['offset'] ?? 0;
            $scouts = fetchScouts($limit, $offset);
            echo json_encode($scouts);
        }
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $result = createScout($data);
        echo json_encode(['success' => $result]);
        break;

    case 'PUT':
        parse_str(file_get_contents('php://input'), $data);
        $scout_id = $_GET['scout_id'];
        $result = updateScout($scout_id, $data);
        echo json_encode(['success' => $result]);
        break;

    case 'DELETE':
        $scout_id = $_GET['scout_id'];
        $result = deleteScout($scout_id);
        echo json_encode(['success' => $result]);
        break;

    default:
        echo json_encode(['error' => 'Invalid Request']);
        break;
}
?>
