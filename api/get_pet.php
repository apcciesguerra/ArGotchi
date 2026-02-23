<?php
/**
 * Ar-Gotchi — Get Pet State Endpoint
 * 
 * GET: Dashboard fetches full pet state, recent light readings, and recent interactions.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../db.php';

try {
    $db = getDB();

    // Pet stats
    $pet = $db->query('SELECT * FROM pet_stats ORDER BY id ASC LIMIT 1')->fetch();
    if (!$pet) {
        throw new Exception('No pet found. Run schema.sql first.');
    }

    // Recent sensor readings (last 20)
    $sensors = $db->query('
        SELECT light_level, logged_at
        FROM sensor_logs
        ORDER BY logged_at DESC
        LIMIT 20
    ')->fetchAll();

    // Recent interactions (last 15)
    $interactions = $db->query('
        SELECT action, source, ai_response, mood_before, mood_after, created_at
        FROM interaction_logs
        ORDER BY created_at DESC
        LIMIT 15
    ')->fetchAll();

    // Decode AI response JSON in interactions
    foreach ($interactions as &$log) {
        $log['ai_response'] = json_decode($log['ai_response'], true);
    }

    echo json_encode([
        'success' => true,
        'pet' => $pet,
        'sensors' => $sensors,
        'interactions' => $interactions,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
