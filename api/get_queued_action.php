<?php
/**
 * Ar-Gotchi — Get Queued Action Endpoint
 * 
 * GET: Arduino polls to check if a user queued an action from the web UI.
 * Returns the queued action and clears it from the database.
 * Also updates arduino_last_seen timestamp.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../db.php';

try {
    $db = getDB();

    // Update last seen timestamp
    $db->exec('UPDATE pet_stats SET arduino_last_seen = NOW() WHERE id = 1');

    // Get and clear the queued action
    $pet = $db->query('SELECT queued_action, happiness, hunger, energy, mood FROM pet_stats WHERE id = 1')->fetch();

    if (!$pet) {
        throw new Exception('No pet found.');
    }

    $queuedAction = $pet['queued_action'];

    // Clear the queued action so it's only triggered once
    if ($queuedAction) {
        $db->exec("UPDATE pet_stats SET queued_action = NULL WHERE id = 1");
    }

    echo json_encode([
        'success' => true,
        'queued_action' => $queuedAction,
        'hunger' => intval($pet['hunger']),
        'happiness' => intval($pet['happiness']),
        'energy' => intval($pet['energy']),
        'mood' => $pet['mood'],
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
