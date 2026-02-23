<?php
/**
 * Ar-Gotchi — Gemini AI Helper
 * 
 * Builds a contextual prompt, calls the Google Gemini API,
 * and returns structured mood/dialogue/command data.
 * 
 * Brightness (photoresistor) is the PRIMARY environmental factor
 * driving mood determination.
 */

require_once __DIR__ . '/../config.php';

/**
 * Ask Gemini to generate a pet response based on light and action context.
 *
 * @param int    $light       Light level (0-1023, higher = brighter)
 * @param string $action      User action (e.g. "pet", "feed", "play", "button_press")
 * @param array  $currentPet  Current pet stats from DB
 * @return array
 */
function askGemini(int $light, string $action, array $currentPet): array
{
    // --- Strict 60-second cooldown between API calls ---
    $lockFile = sys_get_temp_dir() . '/argotchi_gemini_cooldown.txt';
    $now = time();
    if (file_exists($lockFile)) {
        $lastCall = intval(file_get_contents($lockFile));
        $elapsed = $now - $lastCall;
        if ($elapsed < 60) {
            $remaining = 60 - $elapsed;
            error_log("Gemini cooldown active: {$remaining}s remaining (last call {$elapsed}s ago)");
            return getDefaultResponse($action, "Thinking... ask me again in {$remaining}s!");
        }
    }

    // --- Describe environment ---
    $lightDesc = $light > 800 ? 'Very Bright' : ($light > 600 ? 'Bright' : ($light > 400 ? 'Moderate' : ($light > 200 ? 'Dim' : 'Dark')));

    $actionMap = [
        'pet' => 'The user gently petted it.',
        'feed' => 'The user fed it some digital food.',
        'play' => 'The user is playing with it.',
        'talk' => 'The user is talking to it.',
        'button_press' => 'Someone pressed the physical button on the device.',
        'idle' => 'Nothing happened. Time is passing.',
    ];
    $actionDesc = $actionMap[$action] ?? "The user performed an action: {$action}.";

    $prompt = <<<PROMPT
You are the brain of "Ar-Gotchi," a digital pet living on an Arduino with an LCD screen and LEDs.
You are a LIGHT-SENSITIVE creature — brightness is your primary environmental factor.

CURRENT PET STATE:
- Name: {$currentPet['name']}
- Happiness: {$currentPet['happiness']}/100
- Hunger: {$currentPet['hunger']}/100 (higher = hungrier)
- Energy: {$currentPet['energy']}/100
- Current Mood: {$currentPet['mood']}
- Personality: {$currentPet['personality']}

ENVIRONMENT:
- Brightness: {$lightDesc} (raw sensor value: {$light}/1023)

EVENT:
{$actionDesc}

=============================================
BRIGHTNESS MOOD RULES (HIGHEST PRIORITY):
=============================================
Brightness is the STRONGEST factor in determining mood. Apply these rules FIRST:

- 0-150 (Very Dark): MOOD_SCARED or MOOD_SLEEPY. Pet is afraid of the dark or wants to sleep. Energy drops.
- 150-300 (Dark): MOOD_SLEEPY. Pet is drowsy. Energy drops slightly.
- 300-500 (Moderate): MOOD_NEUTRAL or MOOD_HAPPY. Comfortable lighting. No penalty.
- 500-700 (Bright): MOOD_HAPPY or MOOD_EXCITED. Pet loves the light! Happiness boost.
- 700-1023 (Very Bright): MOOD_EXCITED. Pet is super energized! Big happiness and energy boost.

=============================================
SECONDARY FACTORS (applied AFTER brightness):
=============================================
- Being fed reduces hunger (hunger_delta should be -10 to -30)
- Being petted increases happiness (+5 to +15)
- Playing increases happiness but costs energy
- Talking is neutral but emotionally engaging
- If hunger > 80, pet is grumpy regardless of brightness
- If energy < 20, pet is sleepy regardless of brightness

IMPORTANT: The pet's dialogue MUST reference the brightness level. Examples:
- "It's so dark... I'm scared!" (very dark)
- "Getting sleepy... so dim in here..." (dark)
- "Nice and cozy lighting!" (moderate)
- "Ooh, bright and beautiful!" (bright)
- "SO MUCH LIGHT! I feel AMAZING!" (very bright)

Return ONLY valid JSON (no markdown, no code fences) with this exact structure:
{
  "mood": "MOOD_HAPPY|MOOD_SAD|MOOD_ANGRY|MOOD_SCARED|MOOD_SLEEPY|MOOD_EXCITED|MOOD_NEUTRAL|MOOD_LOVING",
  "dialogue": "A short 10-15 word response referencing the brightness, NO emojis",
  "led_color": "#RRGGBB hex color matching the mood",
  "buzzer_tone": 0-5 integer (0=silent, 1=low chirp, 2=melody, 3=alert, 4=happy jingle, 5=sad tone),
  "happiness_delta": -20 to +20 integer,
  "hunger_delta": -30 to +10 integer,
  "energy_delta": -15 to +15 integer
}
PROMPT;

    // --- Call Gemini API ---
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent?key=' . GEMINI_API_KEY;

    $payload = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature' => 0.9,
            'maxOutputTokens' => 300,
            'responseMimeType' => 'application/json',
        ]
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);
    curl_close($ch);

    if ($curlError) {
        error_log("Gemini cURL error #{$curlErrno}: {$curlError}");
        return getDefaultResponse($action, "Hmm... I cant think right now");
    }

    if ($httpCode !== 200) {
        error_log("=== GEMINI API ERROR ===");
        error_log("HTTP Status: {$httpCode}");
        error_log("Response body: {$response}");
        error_log("API Key (first 10 chars): " . substr(GEMINI_API_KEY, 0, 10) . "...");
        error_log("Model: " . GEMINI_MODEL);
        error_log("========================");
        return getDefaultResponse($action, "My brain is fuzzy... try again?");
    }

    $data = json_decode($response, true);

    if (!$data) {
        error_log("Gemini returned non-JSON response: {$response}");
        return getDefaultResponse($action, "Blinks confusedly... what was I saying?");
    }

    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if (empty($text)) {
        $blockReason = $data['candidates'][0]['finishReason'] ?? 'UNKNOWN';
        error_log("Gemini returned empty text. Finish reason: {$blockReason}. Full response: " . json_encode($data));
        return getDefaultResponse($action, "I forgot what I was thinking...");
    }

    // Clean any markdown fences
    $text = preg_replace('/^```json\s*/', '', $text);
    $text = preg_replace('/\s*```$/', '', $text);
    $text = trim($text);

    $result = json_decode($text, true);

    if (!$result || !isset($result['mood'])) {
        error_log("Gemini returned invalid JSON: {$text}");
        return getDefaultResponse($action, "Blinks confusedly... huh?");
    }

    // Record successful API call timestamp for cooldown
    file_put_contents($lockFile, strval(time()));
    error_log("Gemini API call successful — cooldown started (60s)");

    return [
        'mood' => $result['mood'] ?? 'MOOD_NEUTRAL',
        'dialogue' => $result['dialogue'] ?? '...',
        'led_color' => $result['led_color'] ?? '#FFFFFF',
        'buzzer_tone' => intval($result['buzzer_tone'] ?? 0),
        'happiness_delta' => intval($result['happiness_delta'] ?? 0),
        'hunger_delta' => intval($result['hunger_delta'] ?? 0),
        'energy_delta' => intval($result['energy_delta'] ?? 0),
    ];
}

/**
 * Fallback response when Gemini is unavailable.
 * Applies sensible stat deltas based on the action.
 */
function getDefaultResponse(string $action, string $dialogue = ''): array
{
    $defaults = [
        'feed' => [
            'mood' => 'MOOD_HAPPY',
            'dialogue' => $dialogue ?: 'Yum! That was tasty!',
            'happiness_delta' => 5,
            'hunger_delta' => -20,
            'energy_delta' => 5,
            'buzzer_tone' => 2,
            'led_color' => '#00FF00',
        ],
        'pet' => [
            'mood' => 'MOOD_LOVING',
            'dialogue' => $dialogue ?: 'That feels nice...',
            'happiness_delta' => 10,
            'hunger_delta' => 1,
            'energy_delta' => 0,
            'buzzer_tone' => 1,
            'led_color' => '#00FF00',
        ],
        'play' => [
            'mood' => 'MOOD_EXCITED',
            'dialogue' => $dialogue ?: 'Wheee! So fun!',
            'happiness_delta' => 15,
            'hunger_delta' => 5,
            'energy_delta' => -10,
            'buzzer_tone' => 2,
            'led_color' => '#00FF00',
        ],
        'talk' => [
            'mood' => 'MOOD_HAPPY',
            'dialogue' => $dialogue ?: 'Nice chatting with you!',
            'happiness_delta' => 5,
            'hunger_delta' => 1,
            'energy_delta' => -2,
            'buzzer_tone' => 1,
            'led_color' => '#FFFF00',
        ],
    ];

    $d = $defaults[$action] ?? [
        'mood' => 'MOOD_NEUTRAL',
        'dialogue' => $dialogue ?: '...',
        'happiness_delta' => 0,
        'hunger_delta' => 1,
        'energy_delta' => -1,
        'buzzer_tone' => 0,
        'led_color' => '#FFFFFF',
    ];

    return [
        'mood' => $d['mood'],
        'dialogue' => $d['dialogue'],
        'led_color' => $d['led_color'],
        'buzzer_tone' => $d['buzzer_tone'],
        'happiness_delta' => $d['happiness_delta'],
        'hunger_delta' => $d['hunger_delta'],
        'energy_delta' => $d['energy_delta'],
    ];
}
