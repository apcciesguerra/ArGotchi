<?php
/**
 * Ar-Gotchi — Queue Action Endpoint
 * 
 * POST: Web UI queues an action for the Arduino button to trigger.
 * Only one action can be queued at a time.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    exit;
}

require_once __DIR__ . '/../db.php';

try {
    $db = getDB();

    $input = $_POST;
    if (empty($input)) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $action = $input['action'] ?? null;
    $validActions = ['feed', 'pet', 'play', 'talk', 'led_red', 'led_green', 'led_yellow', 'led_off'];

    if (!$action || !in_array($action, $validActions)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action. Use: feed, pet, play, talk, led_red, led_green, led_yellow, led_off']);
        exit;
    }

    // Set the queued action
    $stmt = $db->prepare('UPDATE pet_stats SET queued_action = ? WHERE id = 1');
    $stmt->execute([$action]);

    echo json_encode([
        'success' => true,
        'queued_action' => $action,
        'message' => "Action '{$action}' queued! Press the button on Arduino to trigger it."
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
