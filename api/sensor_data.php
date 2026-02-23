<?php
/**
 * Ar-Gotchi — Sensor Data Endpoint
 * 
 * POST: Arduino sends light level reading.
 * Logs data, triggers AI processing, updates pet stats.
 * Returns the AI-generated command for immediate actuation.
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

    // Parse input (support both form data and JSON body)
    $input = $_POST;
    if (empty($input)) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $light = intval($input['light'] ?? 500);
    $action = $input['action'] ?? 'idle';

    // 1. Log sensor data
    $stmt = $db->prepare('INSERT INTO sensor_logs (light_level) VALUES (?)');
    $stmt->execute([$light]);

    // 2. Get current pet stats
    $pet = $db->query('SELECT * FROM pet_stats ORDER BY id ASC LIMIT 1')->fetch();
    if (!$pet) {
        throw new Exception('No pet found in database. Run schema.sql first.');
    }

    // 3. Ask Gemini for a response
    $ai = askGemini($light, $action, $pet);

    // 4. Update pet stats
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

    // 5. Log the interaction
    $stmt = $db->prepare('
        INSERT INTO interaction_logs (action, source, sensor_context, ai_response, mood_before, mood_after)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $action,
        'arduino',
        json_encode(['light' => $light]),
        json_encode($ai),
        $pet['mood'],
        $ai['mood'],
    ]);

    // 6. Return command to Arduino
    echo json_encode([
        'success' => true,
        'mood' => $ai['mood'],
        'dialogue' => $ai['dialogue'],
        'led_color' => $ai['led_color'],
        'buzzer_tone' => $ai['buzzer_tone'],
        'happiness' => $newHappiness,
        'hunger' => $newHunger,
        'energy' => $newEnergy,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
