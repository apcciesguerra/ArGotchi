<?php
/**
 * Ar-Gotchi — Get Command Endpoint
 * 
 * GET: Arduino polls for the latest pet command.
 * Returns mood, dialogue, LED color, and buzzer tone.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../db.php';

try {
    $db = getDB();
    $pet = $db->query('SELECT mood, dialogue, led_color, buzzer_tone FROM pet_stats ORDER BY id ASC LIMIT 1')->fetch();

    if (!$pet) {
        throw new Exception('No pet found.');
    }

    echo json_encode([
        'success' => true,
        'mood' => $pet['mood'],
        'dialogue' => $pet['dialogue'],
        'led_color' => $pet['led_color'],
        'buzzer_tone' => intval($pet['buzzer_tone']),
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
