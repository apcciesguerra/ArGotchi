<?php
/**
 * Ar-Gotchi — Web Interaction Endpoint
 * 
 * POST: Dashboard sends a user interaction (feed, pet, play, talk).
 * Uses the most recent light level as context.
 * Triggers AI, updates pet, returns new state.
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
require_once __DIR__ . '/gemini.php';

try {
    $db = getDB();

    // Parse input
    $input = $_POST;
    if (empty($input)) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $action = $input['action'] ?? 'pet';
    if (!in_array($action, ['pet', 'feed', 'play', 'talk'])) {
        $action = 'pet';
    }

    // Get current pet
    $pet = $db->query('SELECT * FROM pet_stats ORDER BY id ASC LIMIT 1')->fetch();
    if (!$pet) {
        throw new Exception('No pet found.');
    }

    // Get most recent light level (or use default)
    $sensor = $db->query('SELECT * FROM sensor_logs ORDER BY logged_at DESC LIMIT 1')->fetch();
    $light = $sensor ? $sensor['light_level'] : 500;

    // Ask Gemini
    $ai = askGemini($light, $action, $pet);

    // Update pet stats
    $newHappiness = max(0, min(100, $pet['happiness'] + $ai['happiness_delta']));
    $newHunger = max(0, min(100, $pet['hunger'] + $ai['hunger_delta']));
    $newEnergy = max(0, min(100, $pet['energy'] + $ai['energy_delta']));

    $stmt = $db->prepare('
        UPDATE pet_stats SET
            happiness   = ?,
            hunger      = ?,
            energy      = ?,
            mood        = ?,
            dialogue    = ?,
            led_color   = ?,
            buzzer_tone = ?,
            updated_at  = NOW()
        WHERE id = ?
    ');
    $stmt->execute([
        $newHappiness,
        $newHunger,
        $newEnergy,
        $ai['mood'],
        $ai['dialogue'],
        $ai['led_color'],
        $ai['buzzer_tone'],
        $pet['id'],
    ]);

    // Log interaction
    $stmt = $db->prepare('
        INSERT INTO interaction_logs (action, source, sensor_context, ai_response, mood_before, mood_after)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $action,
        'web',
        json_encode(['light' => $light]),
        json_encode($ai),
        $pet['mood'],
        $ai['mood'],
    ]);

    // Return updated pet state
    $updatedPet = $db->query('SELECT * FROM pet_stats ORDER BY id ASC LIMIT 1')->fetch();

    echo json_encode([
        'success' => true,
        'pet' => $updatedPet,
        'response' => $ai,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
