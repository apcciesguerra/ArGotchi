# 🥚 Ar-Gotchi — Arduino Tamagotchi

> An AI-powered digital pet that "lives" on an LCD screen and reacts to its physical surroundings through embedded sensors.

**Team: WASD Better Edition** | Theme: Health (AI Companionship)
**Members:** Christian Luis Esguerra (Frontend/Backend/AI), John Michael Maala (Hardware/Backend/AI)

---

## 🏗️ Architecture

```
┌──────────────────┐     HTTP POST/GET     ┌─────────────────┐
│   Arduino R4     │ ◄──────────────────►  │   PHP Backend   │
│   WiFi           │   sensor data +       │   (XAMPP)       │
│                  │   AI commands         │                  │
│  • Photoresistor │                       │  • queue_action  │
│  • Button        │                       │  • sensor_data   │
│  • 3x LEDs       │                       │  • interact      │
│  • Buzzer        │                       │  • gemini.php    │
│  • 16x2 LCD      │                       └──────┬──────────┘
└──────────────────┘                              │
                                                  │ cURL
                          ┌───────────┐           │
                          │ Dashboard │      ┌────▼──────────┐
                          │ (Browser) │      │ Google Gemini  │
                          │           │      │ API            │
                          └─────┬─────┘      └───────────────┘
                                │ fetch()
                          ┌─────▼─────┐
                          │  MySQL DB  │
                          │ argotchi_db│
                          └───────────┘
```

## 🔌 Wiring Guide (Arduino Uno R4 WiFi)

Here is the complete pinout and wiring diagram based on `arduino/argotchi.ino`.

### 1. Photoresistor (Light Level)
Use a voltage divider circuit.
- **Leg 1**: 5V
- **Leg 2**: Connect to **A0** AND to a 10k resistor that goes to GND.
*(When light increases, voltage at A0 increases)*

### 2. Push Button (Action Trigger)
Wired with internal pull-up (connects pin to ground when pressed).
If you have a **4-leg tactile button**, wire the **diagonal** legs to guarantee it works:
- **Top-Left Leg**: **D4**
- **Bottom-Right Leg**: **GND**
*(The other two legs can remain unconnected.)*

### 3. Passive Buzzer
- **+ (Long Leg)**: **D5** *(PWM capable pin)*
- **- (Short Leg)**: GND

### 4. 3 Separate LEDs (Red, Green, Yellow)
Use 220Ω or 330Ω resistors for all LEDs!
- **Red LED (+)**: Resistor → **D9**
- **Green LED (+)**: Resistor → **D10**
- **Yellow LED (+)**: Resistor → **D11**
- **All LEDs (-/Short Legs)**: GND

### 5. 16x2 LCD (with I2C Backpack)
The Arduino R4 WiFi has dedicated I2C pins near the AREF pin or you can use A4/A5 depending on your board revision.
- **VCC**: 5V
- **GND**: GND
- **SDA**: **SDA Pin** (or A4)
- **SCL**: **SCL Pin** (or A5)

---

## 🚀 Setup

### 1. Database
```bash
# Open XAMPP, start Apache + MySQL
# In phpMyAdmin or terminal:
mysql -u root < database/schema.sql
```

### 2. Configuration
1. Copy the config template: `cp config.example.php config.php`
2. Fill in your Gemini API key inside `config.php`

### 3. Web Dashboard
Open `http://localhost/argotchi/` in your browser.

### 4. Arduino
1. Open `arduino/argotchi.ino` in Arduino IDE
2. Edit `arduino/arduino_secrets.h` with your WiFi credentials and your PC's local IP address (find using `ipconfig` on Windows)
3. Install libraries via Library Manager:
   - `LiquidCrystal I2C` by Frank de Brabander
   - `ArduinoHttpClient` by Arduino
   - `ArduinoJson` by Benoit Blanchon
4. Select board: **Arduino UNO R4 WiFi**
5. Upload the sketch!

## 🎮 How to Play

1. **Dashboard Actions**: Click "Feed", "Pet", "Play", or "Talk" on the web dashboard.
2. **Triggering**: The action is now *queued*. Press the **physical button** on the Arduino to trigger it.
3. **AI Brain**: The action + environment sensors are sent to Google Gemini, which generates a unique response and mood.
4. **Hardware Reaction**: The Arduino LCD changes face (`^___^`, `;___;`, `0___0`, etc.), the mood LED lights up (Green/Yellow/Red), and the buzzer plays an action-specific melody.
