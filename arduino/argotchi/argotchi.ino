/*
 * ============================================
 *  Ar-Gotchi — Arduino Firmware
 *  Arduino Uno R4 WiFi
 * ============================================
 *
 *  DEBUG_MODE (below): Set to true to enter hardware test mode.
 *    - Disables WiFi, polling, sensor sends
 *    - Button press cycles through each component test:
 *      Red LED, Green LED, Yellow LED, Buzzer tones, LCD, Photoresistor
 *    - Zero delays, instant feedback
 *
 *  Set DEBUG_MODE to false for normal operation.
 */

// =============================================
// >>> TOGGLE THIS TO ENTER DEBUG MODE <<<
// =============================================
#define DEBUG_MODE false

#include "arduino_secrets.h"
#include <ArduinoHttpClient.h>
#include <ArduinoJson.h>
#include <LiquidCrystal_I2C.h>
#include <WiFiS3.h>

// Pin Definitions
#define PHOTO_PIN A0
#define BUTTON_PIN 4
#define LED_RED_PIN 9
#define LED_GREEN_PIN 10
#define LED_YELLOW_PIN 11
#define BUZZER_PIN 5

// Timing (normal mode)
#define SENSOR_INTERVAL 30000
#define POLL_INTERVAL 5000
#define HUNGER_CHECK 15000
#define LCD_SCROLL_DELAY 400
#define DEBOUNCE_DELAY 300

// Objects
LiquidCrystal_I2C lcd(0x27, 16, 2);
WiFiClient wifiClient;
HttpClient http(wifiClient, SERVER_IP, SERVER_PORT);

// State
unsigned long lastSensorRead = 0;
unsigned long lastPoll = 0;
unsigned long lastHungerCheck = 0;
unsigned long lastButtonPress = 0;
volatile bool buttonPressed = false;
int lastButtonState = HIGH;

String currentDialogue = "";
String currentMood = "MOOD_NEUTRAL";
String queuedAction = "";
int currentHunger = 50;
int scrollPos = 0;
unsigned long lastScroll = 0;

// Debug state
int debugStep = -1;
#define DEBUG_STEPS 11

// Strip non-ASCII for LCD
String stripNonAscii(String input) {
  String output = "";
  for (unsigned int i = 0; i < input.length(); i++) {
    char c = input.charAt(i);
    if (c >= 32 && c <= 126) {
      output += c;
    } else if ((c & 0xC0) == 0xC0) {
      while (i + 1 < input.length() && (input.charAt(i + 1) & 0xC0) == 0x80)
        i++;
    }
  }
  output.trim();
  return output;
}

// ============================================
// DEBUG MODE
// ============================================

void debugSetup() {
  Serial.begin(115200);
  Serial.println(F("=== DEBUG MODE ==="));

  pinMode(BUTTON_PIN, INPUT_PULLUP);
  pinMode(LED_RED_PIN, OUTPUT);
  pinMode(LED_GREEN_PIN, OUTPUT);
  pinMode(LED_YELLOW_PIN, OUTPUT);
  pinMode(BUZZER_PIN, OUTPUT);

  lcd.init();
  lcd.backlight();
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("DEBUG MODE");
  lcd.setCursor(0, 1);
  lcd.print("Press btn...");

  Serial.println(F("Press button to cycle through tests."));
}

void debugAllOff() {
  analogWrite(LED_RED_PIN, 0);
  analogWrite(LED_GREEN_PIN, 0);
  analogWrite(LED_YELLOW_PIN, 0);
  noTone(BUZZER_PIN);
}

void debugRunStep(int step) {
  debugAllOff();
  lcd.clear();
  lcd.setCursor(0, 0);

  switch (step) {
  case 0:
    lcd.print("1: RED LED");
    analogWrite(LED_RED_PIN, 255);
    Serial.println(F("TEST: RED LED (D9)"));
    break;

  case 1:
    lcd.print("2: GREEN LED");
    analogWrite(LED_GREEN_PIN, 255);
    Serial.println(F("TEST: GREEN LED (D10)"));
    break;

  case 2:
    lcd.print("3: YELLOW LED");
    analogWrite(LED_YELLOW_PIN, 255);
    Serial.println(F("TEST: YELLOW LED (D11)"));
    break;

  case 3:
    lcd.print("4: ALL LEDs");
    analogWrite(LED_RED_PIN, 255);
    analogWrite(LED_GREEN_PIN, 255);
    analogWrite(LED_YELLOW_PIN, 255);
    Serial.println(F("TEST: ALL LEDs ON"));
    break;

  case 4:
    lcd.print("5: Buzzer 262Hz");
    lcd.setCursor(0, 1);
    lcd.print("Low C tone");
    tone(BUZZER_PIN, 262);
    Serial.println(F("TEST: BUZZER 262Hz (C4)"));
    break;

  case 5:
    lcd.print("6: Buzzer 523Hz");
    lcd.setCursor(0, 1);
    lcd.print("Mid C tone");
    tone(BUZZER_PIN, 523);
    Serial.println(F("TEST: BUZZER 523Hz (C5)"));
    break;

  case 6:
    lcd.print("7: Buzzer 1047Hz");
    lcd.setCursor(0, 1);
    lcd.print("High C tone");
    tone(BUZZER_PIN, 1047);
    Serial.println(F("TEST: BUZZER 1047Hz (C6)"));
    break;

  case 7:
    lcd.print("8: Buzzer 2093Hz");
    lcd.setCursor(0, 1);
    lcd.print("Very high C");
    tone(BUZZER_PIN, 2093);
    Serial.println(F("TEST: BUZZER 2093Hz (C7)"));
    break;

  case 8:
    lcd.print("9: Buzzer sweep");
    lcd.setCursor(0, 1);
    lcd.print("100-3000Hz...");
    Serial.println(F("TEST: BUZZER SWEEP 100-3000Hz"));
    for (int f = 100; f <= 3000; f += 50) {
      tone(BUZZER_PIN, f);
      delay(30);
    }
    noTone(BUZZER_PIN);
    lcd.setCursor(0, 1);
    lcd.print("Sweep done      ");
    break;

  case 9: {
    lcd.print("10: Photoresist");
    int light = analogRead(PHOTO_PIN);
    lcd.setCursor(0, 1);
    lcd.print("Val: ");
    lcd.print(light);
    lcd.print("/1023");
    Serial.print(F("TEST: PHOTO = "));
    Serial.println(light);
    break;
  }

  case 10:
    lcd.print("11: LCD test");
    lcd.setCursor(0, 1);
    lcd.print("ABCDEF0123456789");
    Serial.println(F("TEST: LCD full charset"));
    break;

  default:
    debugStep = -1;
    lcd.print("DEBUG MODE");
    lcd.setCursor(0, 1);
    lcd.print("Press btn...");
    Serial.println(F("--- All tests done, restarting ---"));
    break;
  }
}

void debugLoop() {
  int currentButtonState = digitalRead(BUTTON_PIN);
  if (currentButtonState == LOW && lastButtonState == HIGH) {
    unsigned long now = millis();
    if (now - lastButtonPress > DEBOUNCE_DELAY) {
      lastButtonPress = now;
      debugStep++;
      if (debugStep >= DEBUG_STEPS)
        debugStep = 0;
      debugRunStep(debugStep);
    }
  }
  lastButtonState = currentButtonState;
}

// ============================================
// NORMAL MODE
// ============================================

void normalSetup() {
  pinMode(BUTTON_PIN, INPUT_PULLUP);
  attachInterrupt(digitalPinToInterrupt(BUTTON_PIN), onButtonPress, FALLING);
  pinMode(LED_RED_PIN, OUTPUT);
  pinMode(LED_GREEN_PIN, OUTPUT);
  pinMode(LED_YELLOW_PIN, OUTPUT);
  pinMode(BUZZER_PIN, OUTPUT);

  lcd.init();
  lcd.backlight();
  showLCDFace("BOOT", "Connecting...");
  setMoodLED("MOOD_NEUTRAL");

  // WiFi
  int status = WL_IDLE_STATUS;
  int attempts = 0;
  while (status != WL_CONNECTED && attempts < 20) {
    status = WiFi.begin(WIFI_SSID, WIFI_PASS);
    delay(1000);
    attempts++;
  }

  if (status == WL_CONNECTED) {
    showLCDFace("MOOD_HAPPY", "Online!");
    setMoodLED("MOOD_HAPPY");
    playActionSound("boot");
  } else {
    showLCDFace("MOOD_SAD", "No WiFi :(");
    setMoodLED("MOOD_SAD");
  }

  delay(2000);
  readAndSendSensors("idle");
}

void normalLoop() {
  unsigned long now = millis();

  // Button via interrupt
  if (buttonPressed) {
    buttonPressed = false;
    handleButtonPress();
  }

  // Button polling fallback
  int currentButtonState = digitalRead(BUTTON_PIN);
  if (currentButtonState == LOW && lastButtonState == HIGH) {
    if (now - lastButtonPress > DEBOUNCE_DELAY) {
      lastButtonPress = now;
      handleButtonPress();
    }
  }
  lastButtonState = currentButtonState;

  // Periodic sensor read
  if (now - lastSensorRead >= SENSOR_INTERVAL) {
    lastSensorRead = now;
    readAndSendSensors("idle");
  }

  // Poll for queued action
  if (now - lastPoll >= POLL_INTERVAL) {
    lastPoll = now;
    pollQueuedAction();
  }

  // Hunger alarm
  if (now - lastHungerCheck >= HUNGER_CHECK) {
    lastHungerCheck = now;
    if (currentHunger > 80) {
      playHungerAlarm();
      showLCDFace("MOOD_ANGRY", "I'm starving!");
    }
  }

  // Scroll long dialogue
  if (currentDialogue.length() > 16 && now - lastScroll >= LCD_SCROLL_DELAY) {
    lastScroll = now;
    lcd.setCursor(0, 1);
    String padded = "                " + currentDialogue + "                ";
    lcd.print(padded.substring(scrollPos, scrollPos + 16));
    scrollPos++;
    if (scrollPos > (int)padded.length() - 16)
      scrollPos = 0;
  }
}

// ============================================
// BUTTON HANDLER
// ============================================
void handleButtonPress() {
  if (queuedAction.length() > 0 && queuedAction != "null") {
    String actionLabel = queuedAction;
    actionLabel[0] = toupper(actionLabel[0]);
    showLCDFace("BUSY", actionLabel + "...");
    playActionSound(queuedAction);
    readAndSendSensors(queuedAction.c_str());
    queuedAction = "";
  } else {
    showLCDFace("BUSY", "Petting...");
    playActionSound("pet");
    readAndSendSensors("pet");
  }
}

// ============================================
// POLL FOR QUEUED ACTION
// ============================================
void pollQueuedAction() {
  String path = String(SERVER_PATH) + "/api/get_queued_action.php";
  http.get(path);
  int statusCode = http.responseStatusCode();
  String response = http.responseBody();

  if (statusCode == 200) {
    JsonDocument doc;
    DeserializationError error = deserializeJson(doc, response);

    if (!error && doc["success"].as<bool>()) {
      const char *action = doc["queued_action"] | "null";
      int hunger = doc["hunger"] | 50;
      const char *mood = doc["mood"] | "MOOD_NEUTRAL";
      currentHunger = hunger;

      if (strcmp(action, "null") != 0 && strlen(action) > 0) {
        String actionStr = String(action);

        // LED debug commands: execute immediately
        if (actionStr.startsWith("led_")) {
          if (actionStr == "led_red") {
            analogWrite(LED_RED_PIN, 255);
            analogWrite(LED_GREEN_PIN, 0);
            analogWrite(LED_YELLOW_PIN, 0);
            showLCDFace("BOOT", "DBG: Red LED");
          } else if (actionStr == "led_green") {
            analogWrite(LED_RED_PIN, 0);
            analogWrite(LED_GREEN_PIN, 255);
            analogWrite(LED_YELLOW_PIN, 0);
            showLCDFace("BOOT", "DBG: Green LED");
          } else if (actionStr == "led_yellow") {
            analogWrite(LED_RED_PIN, 0);
            analogWrite(LED_GREEN_PIN, 0);
            analogWrite(LED_YELLOW_PIN, 255);
            showLCDFace("BOOT", "DBG: Yellow LED");
          } else if (actionStr == "led_off") {
            analogWrite(LED_RED_PIN, 0);
            analogWrite(LED_GREEN_PIN, 0);
            analogWrite(LED_YELLOW_PIN, 0);
            showLCDFace("BOOT", "DBG: LEDs Off");
          }
          tone(BUZZER_PIN, 1000, 50);
        } else {
          queuedAction = actionStr;
          String label = queuedAction;
          label[0] = toupper(label[0]);
          showLCDFace(currentMood, "Btn->" + label);
        }
      }
    }
  }
}

// ============================================
// SENSOR READ & SEND
// ============================================
void readAndSendSensors(const char *action) {
  int light = analogRead(PHOTO_PIN);
  String postData = "light=" + String(light) + "&action=" + String(action);
  String path = String(SERVER_PATH) + "/api/sensor_data.php";

  http.beginRequest();
  http.post(path);
  http.sendHeader("Content-Type", "application/x-www-form-urlencoded");
  http.sendHeader("Content-Length", postData.length());
  http.beginBody();
  http.print(postData);
  http.endRequest();

  int statusCode = http.responseStatusCode();
  String response = http.responseBody();

  if (statusCode == 200) {
    parseResponse(response);
  } else {
    showLCDFace("MOOD_SAD", "Server err");
  }
}

// ============================================
// PARSE RESPONSE
// ============================================
void parseResponse(String json) {
  JsonDocument doc;
  DeserializationError error = deserializeJson(doc, json);
  if (error || !doc["success"].as<bool>())
    return;

  const char *mood = doc["mood"] | "MOOD_NEUTRAL";
  const char *dialogue = doc["dialogue"] | "...";
  int hunger = doc["hunger"] | 50;

  currentMood = String(mood);
  currentDialogue = stripNonAscii(String(dialogue));
  currentHunger = hunger;
  scrollPos = 0;

  showLCDFace(currentMood, currentDialogue);
  setMoodLED(currentMood);
}

// ============================================
// LCD FACES
// ============================================
void showLCDFace(String mood, String text) {
  lcd.clear();
  lcd.setCursor(0, 0);
  String faceLine = "";
  if (mood == "MOOD_HAPPY")
    faceLine = "  ^___^  Happy ";
  else if (mood == "MOOD_SAD")
    faceLine = "  ;___;  Sad   ";
  else if (mood == "MOOD_ANGRY")
    faceLine = "  >___<  Angry ";
  else if (mood == "MOOD_SCARED")
    faceLine = "  O___O  Scared";
  else if (mood == "MOOD_SLEEPY")
    faceLine = "  -___-  Zzz   ";
  else if (mood == "MOOD_EXCITED")
    faceLine = "  *___*  Yay!  ";
  else if (mood == "MOOD_LOVING")
    faceLine = "  <3_<3  Love! ";
  else if (mood == "MOOD_NEUTRAL")
    faceLine = "  0___0  Hmm   ";
  else if (mood == "BUSY")
    faceLine = "  @___@  Busy  ";
  else if (mood == "BOOT")
    faceLine = "  AR-GOTCHI    ";
  else
    faceLine = "  0___0        ";
  lcd.print(faceLine);

  String cleanText = stripNonAscii(text);
  lcd.setCursor(0, 1);
  if (cleanText.length() <= 16)
    lcd.print(cleanText);
  else
    lcd.print(cleanText.substring(0, 16));
}

// ============================================
// LED — Mood Colors
// ============================================
void setMoodLED(String mood) {
  analogWrite(LED_RED_PIN, 0);
  analogWrite(LED_GREEN_PIN, 0);
  analogWrite(LED_YELLOW_PIN, 0);

  if (mood == "MOOD_HAPPY" || mood == "MOOD_EXCITED" || mood == "MOOD_LOVING") {
    analogWrite(LED_GREEN_PIN, 255);
  } else if (mood == "MOOD_NEUTRAL" || mood == "MOOD_SLEEPY") {
    analogWrite(LED_YELLOW_PIN, 255);
  } else {
    analogWrite(LED_RED_PIN, 255);
  }
}

// ============================================
// BUZZER — Action Sounds
// ============================================
void playActionSound(String action) {
  if (action == "feed") {
    for (int i = 0; i < 4; i++) {
      tone(BUZZER_PIN, 200 + random(100), 80);
      delay(100);
      noTone(BUZZER_PIN);
      delay(30);
    }
    tone(BUZZER_PIN, 523, 100);
    delay(120);
    tone(BUZZER_PIN, 659, 150);
    delay(200);
    noTone(BUZZER_PIN);
  } else if (action == "pet") {
    tone(BUZZER_PIN, 440, 80);
    delay(100);
    tone(BUZZER_PIN, 494, 80);
    delay(100);
    tone(BUZZER_PIN, 523, 120);
    delay(150);
    tone(BUZZER_PIN, 494, 80);
    delay(100);
    tone(BUZZER_PIN, 440, 150);
    delay(200);
    noTone(BUZZER_PIN);
  } else if (action == "play") {
    // Quick, upbeat 4-note game melody (C5, E5, G5, C6)
    int melody[] = {523, 659, 784, 1047};
    int durations[] = {80, 80, 80, 200};
    for (int i = 0; i < 4; i++) {
      tone(BUZZER_PIN, melody[i], durations[i]);
      delay(durations[i] + 20);
    }
    noTone(BUZZER_PIN);
  } else if (action == "talk") {
    for (int i = 0; i < 6; i++) {
      tone(BUZZER_PIN, 300 + random(400), 60);
      delay(80);
      noTone(BUZZER_PIN);
      delay(20);
    }
    tone(BUZZER_PIN, 800, 150);
    delay(200);
    noTone(BUZZER_PIN);
  } else if (action == "boot") {
    tone(BUZZER_PIN, 523, 100);
    delay(120);
    tone(BUZZER_PIN, 659, 100);
    delay(120);
    tone(BUZZER_PIN, 784, 100);
    delay(120);
    tone(BUZZER_PIN, 1047, 300);
    delay(350);
    noTone(BUZZER_PIN);
  }
}

// ============================================
// HUNGER ALARM
// ============================================
void playHungerAlarm() {
  for (int rep = 0; rep < 3; rep++) {
    for (int f = 400; f > 150; f -= 30) {
      tone(BUZZER_PIN, f, 40);
      delay(50);
    }
    noTone(BUZZER_PIN);
    delay(200);
  }
}

// ============================================
// BUTTON INTERRUPT
// ============================================
void onButtonPress() {
  unsigned long now = millis();
  if (now - lastButtonPress > DEBOUNCE_DELAY) {
    lastButtonPress = now;
    buttonPressed = true;
  }
}

// ============================================
// SETUP & LOOP (routes to debug or normal)
// ============================================
void setup() {
  if (DEBUG_MODE) {
    debugSetup();
  } else {
    normalSetup();
  }
}

void loop() {
  if (DEBUG_MODE) {
    debugLoop();
  } else {
    normalLoop();
  }
}
