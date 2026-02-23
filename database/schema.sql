-- ============================================
-- Ar-Gotchi Database Schema
-- ============================================

CREATE DATABASE IF NOT EXISTS argotchi_db;
USE argotchi_db;

-- ============================================
-- Pet Stats (single-row — the pet's "soul")
-- ============================================
CREATE TABLE IF NOT EXISTS pet_stats (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(50)  NOT NULL DEFAULT 'Gotchi',
    happiness   INT          NOT NULL DEFAULT 70,
    hunger      INT          NOT NULL DEFAULT 50,
    energy      INT          NOT NULL DEFAULT 80,
    mood        VARCHAR(30)  NOT NULL DEFAULT 'MOOD_NEUTRAL',
    dialogue    TEXT,
    led_color   VARCHAR(20)  NOT NULL DEFAULT '#FFFFFF',
    buzzer_tone INT          NOT NULL DEFAULT 0,
    personality TEXT,
    queued_action    VARCHAR(30)  DEFAULT NULL,
    arduino_last_seen DATETIME   DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Sensor Logs (light level only)
-- ============================================
CREATE TABLE IF NOT EXISTS sensor_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    light_level INT          NOT NULL,
    logged_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Interaction Logs (user actions + AI replies)
-- ============================================
CREATE TABLE IF NOT EXISTS interaction_logs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    action          VARCHAR(30)  NOT NULL,
    source          VARCHAR(20)  NOT NULL DEFAULT 'web',
    sensor_context  TEXT,
    ai_response     TEXT,
    mood_before     VARCHAR(30),
    mood_after      VARCHAR(30),
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================
-- Seed initial pet
-- ============================================
INSERT INTO pet_stats (name, happiness, hunger, energy, mood, dialogue, led_color, personality)
VALUES (
    'Gotchi',
    70,
    50,
    80,
    'MOOD_HAPPY',
    'Hello! I just woke up... where am I?',
    '#00FF00',
    'A curious and cheerful digital pet who loves light and brightness.'
);
