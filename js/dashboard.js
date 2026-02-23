/**
 * Ar-Gotchi — Dashboard Logic (Revised)
 *
 * - Queued action system: select action on web, press Arduino button to trigger
 * - ASCII pet face display
 * - Arduino connection status tracking
 * - Dark/light mode toggle
 * - Talk = AI communication
 * - Sensors/history hidden when no data
 */

const API_BASE = './api';
const POLL_INTERVAL = 5000;

// --- State ---
let petState = null;
let selectedAction = null;
let isQueuing = false;
let pollTimer = null;
let lastDialogue = '';
let arduinoOnline = false;

// --- Mood Config ---
const MOOD_CONFIG = {
    MOOD_HAPPY: { face: '^___^', label: 'Happy', anim: 'face-happy', color: '#34D399', ledLabel: '🟢 Green' },
    MOOD_SAD: { face: ';___;', label: 'Sad', anim: 'face-sad', color: '#FF6B6B', ledLabel: '🔴 Red' },
    MOOD_ANGRY: { face: '>___<', label: 'Angry', anim: 'face-angry', color: '#FF6B6B', ledLabel: '🔴 Red' },
    MOOD_SCARED: { face: 'O___O', label: 'Scared', anim: 'face-scared', color: '#FF6B6B', ledLabel: '🔴 Red' },
    MOOD_SLEEPY: { face: '-___-', label: 'Sleepy', anim: 'face-sleepy', color: '#FFD93D', ledLabel: '🟡 Yellow' },
    MOOD_EXCITED: { face: '*___*', label: 'Excited', anim: 'face-excited', color: '#34D399', ledLabel: '🟢 Green' },
    MOOD_NEUTRAL: { face: '0___0', label: 'Neutral', anim: 'face-idle', color: '#FFD93D', ledLabel: '🟡 Yellow' },
    MOOD_LOVING: { face: '<3_<3', label: 'Loving', anim: 'face-loving', color: '#34D399', ledLabel: '🟢 Green' },
};

const ACTION_INFO = {
    feed: { icon: '🍕', label: 'Feed', desc: 'Give your pet some yummy food', sound: 'Crunch sound on Arduino' },
    pet: { icon: '✋', label: 'Pet', desc: 'Gently pet your companion', sound: 'Purring chirps on Arduino' },
    play: { icon: '🎮', label: 'Play', desc: 'Play a fun game together', sound: 'Melody on Arduino' },
    talk: { icon: '💬', label: 'Talk', desc: 'Chat with AI — Gotchi responds!', sound: 'Digital beeps on Arduino' },
};

// ============================================
// Init
// ============================================
document.addEventListener('DOMContentLoaded', () => {
    // Load saved theme
    const savedTheme = localStorage.getItem('argotchi-theme') || 'dark';
    document.documentElement.setAttribute('data-theme', savedTheme);
    updateThemeIcon(savedTheme);

    // First fetch
    fetchPetState();
    pollTimer = setInterval(fetchPetState, POLL_INTERVAL);

    // Action buttons
    document.querySelectorAll('.action-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const action = btn.dataset.action;
            if (action) selectAction(action);
        });
    });

    // Theme toggle
    const themeToggle = document.getElementById('theme-toggle');
    if (themeToggle) {
        themeToggle.addEventListener('click', toggleTheme);
    }
});

// ============================================
// Theme
// ============================================
function toggleTheme() {
    const current = document.documentElement.getAttribute('data-theme');
    const next = current === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('argotchi-theme', next);
    updateThemeIcon(next);
}

function updateThemeIcon(theme) {
    const icon = document.getElementById('theme-icon');
    if (icon) icon.textContent = theme === 'dark' ? '🌙' : '☀️';
}

// ============================================
// Action Selection & Queuing
// ============================================
function selectAction(action) {
    if (isQueuing) return;

    // If same action selected, deselect
    if (selectedAction === action) {
        deselectAction();
        return;
    }

    selectedAction = action;
    isQueuing = true;

    // Highlight selected button
    document.querySelectorAll('.action-btn').forEach(b => b.classList.remove('selected'));
    const btn = document.querySelector(`[data-action="${action}"]`);
    if (btn) btn.classList.add('selected');

    // Queue on server
    queueAction(action);
}

function deselectAction() {
    selectedAction = null;
    document.querySelectorAll('.action-btn').forEach(b => b.classList.remove('selected'));
    updateQueuedBanner(null);
}

async function queueAction(action) {
    try {
        const res = await fetch(`${API_BASE}/queue_action.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action }),
        });
        const data = await res.json();

        if (data.success) {
            updateQueuedBanner(action);
            if (arduinoOnline) {
                showToast(`🎯 "${ACTION_INFO[action].label}" queued → Press Arduino button to trigger!`);
            } else {
                showToast(`🎯 "${ACTION_INFO[action].label}" queued (Arduino offline — will trigger when connected)`);
            }
        } else {
            showToast('❌ ' + (data.error || 'Failed to queue'));
            deselectAction();
        }
    } catch (err) {
        showToast('❌ Connection error');
        deselectAction();
    } finally {
        isQueuing = false;
    }
}

function updateQueuedBanner(action) {
    const banner = document.getElementById('queued-banner');
    if (!banner) return;

    if (action) {
        const info = ACTION_INFO[action];
        banner.innerHTML = `
            <span>🎯</span>
            <span><strong>${info.icon} ${info.label}</strong> queued — press the Arduino button to trigger!</span>
        `;
        banner.style.display = 'flex';
    } else {
        banner.style.display = 'none';
    }
}

// ============================================
// API
// ============================================
async function fetchPetState() {
    try {
        const res = await fetch(`${API_BASE}/get_pet.php`);
        const data = await res.json();

        if (!data.success) {
            updateServerStatus(false);
            return;
        }

        updateServerStatus(true);
        petState = data;
        updateUI(data);
    } catch (err) {
        updateServerStatus(false);
    }
}

// ============================================
// UI Updates
// ============================================
function updateUI(data) {
    const pet = data.pet;
    const sensors = data.sensors || [];
    const interactions = data.interactions || [];

    // --- Arduino connection status ---
    const lastSeen = pet.arduino_last_seen;
    if (lastSeen) {
        const seenDate = new Date(lastSeen);
        const diffMs = Date.now() - seenDate.getTime();
        // Consider online if seen in last 30 seconds
        arduinoOnline = diffMs < 30000;
    } else {
        arduinoOnline = false;
    }
    updateArduinoStatus(arduinoOnline);

    // --- Queued action display ---
    if (pet.queued_action) {
        selectedAction = pet.queued_action;
        document.querySelectorAll('.action-btn').forEach(b => b.classList.remove('selected'));
        const btn = document.querySelector(`[data-action="${pet.queued_action}"]`);
        if (btn) btn.classList.add('selected');
        updateQueuedBanner(pet.queued_action);
    } else {
        if (selectedAction) {
            // Action was consumed (button pressed!)
            deselectAction();
        }
    }

    // --- Pet Name ---
    setText('pet-name', pet.name || 'Gotchi');

    // --- Mood Badge ---
    const moodCfg = MOOD_CONFIG[pet.mood] || MOOD_CONFIG.MOOD_NEUTRAL;
    const moodBadge = document.getElementById('mood-badge');
    if (moodBadge) {
        moodBadge.textContent = `${moodCfg.face}  ${moodCfg.label}`;
        moodBadge.style.background = moodCfg.color + '20';
        moodBadge.style.color = moodCfg.color;
        moodBadge.style.border = `1px solid ${moodCfg.color}40`;
    }

    // --- ASCII Pet Face ---
    const faceEl = document.getElementById('ascii-face');
    if (faceEl) {
        faceEl.textContent = moodCfg.face;
        faceEl.style.color = moodCfg.color;
        // Remove old anim, add new
        faceEl.className = 'ascii-pet relative z-10';
        faceEl.classList.add(moodCfg.anim);
    }

    // --- Mood Glow ---
    const glowEl = document.getElementById('mood-glow');
    if (glowEl) {
        glowEl.style.background = moodCfg.color;
    }

    // --- LED Indicator ---
    setText('led-indicator', moodCfg.ledLabel);

    // --- Stat Bars ---
    updateStatBar('happiness', pet.happiness);
    // Hunger: higher value = hungrier, so display as "fullness" (inverted)
    const fullness = 100 - pet.hunger;
    updateStatBar('hunger', fullness);
    updateStatBar('energy', pet.energy);

    // --- Hunger Warning ---
    const hungerWarn = document.getElementById('hunger-warning');
    if (hungerWarn) {
        hungerWarn.style.display = pet.hunger > 80 ? 'block' : 'none';
    }

    // --- Dialogue ---
    if (pet.dialogue && pet.dialogue !== lastDialogue) {
        typewriterEffect(pet.dialogue);
        lastDialogue = pet.dialogue;
    }

    // --- Sensor Section ---
    const sensorSection = document.getElementById('sensor-section');
    if (sensorSection) {
        if (sensors.length > 0) {
            sensorSection.style.display = 'block';
            const latest = sensors[0];
            setText('sensor-light', getLightLabel(parseInt(latest.light_level)));
            setText('sensor-light-raw', `${latest.light_level}/1023`);
        } else {
            sensorSection.style.display = 'none';
        }
    }

    // --- History ---
    updateHistory(interactions);

    // --- Last Updated ---
    if (pet.updated_at) {
        setText('last-updated', `Updated ${timeAgo(new Date(pet.updated_at))}`);
    }
}

function updateArduinoStatus(online) {
    const statusEl = document.getElementById('arduino-status');
    if (!statusEl) return;

    if (online) {
        statusEl.className = 'arduino-status online';
        statusEl.innerHTML = '<span>🔌</span><span>Arduino Connected</span>';
    } else {
        statusEl.className = 'arduino-status offline';
        statusEl.innerHTML = '<span>⚠️</span><span>Arduino Not Connected — Plug in your Arduino R4 WiFi to send sensor data</span>';
    }
}

function updateServerStatus(online) {
    const dot = document.getElementById('status-dot');
    const label = document.getElementById('status-label');
    if (dot) dot.className = `status-dot ${online ? 'online' : 'offline'}`;
    if (label) label.textContent = online ? 'Server Online' : 'Server Offline';
}

function updateStatBar(stat, value) {
    const fill = document.getElementById(`stat-${stat}`);
    const label = document.getElementById(`stat-${stat}-val`);
    if (fill) fill.style.width = `${value}%`;
    if (label) label.textContent = `${value}/100`;
}

function updateHistory(interactions) {
    const container = document.getElementById('history-list');
    if (!container) return;

    if (interactions.length === 0) {
        container.innerHTML = `
            <div class="no-data">
                <div class="no-data-icon">📭</div>
                <p>No interactions yet.</p>
                <p style="font-size: 0.75rem; margin-top: 4px;">Select an action above, then press the Arduino button!</p>
            </div>
        `;
        return;
    }

    container.innerHTML = interactions.map(log => {
        const actionEmoji = ACTION_INFO[log.action]?.icon || '❓';
        const dialogue = log.ai_response?.dialogue || '...';
        const moodAfter = MOOD_CONFIG[log.mood_after] || MOOD_CONFIG.MOOD_NEUTRAL;
        const time = timeAgo(new Date(log.created_at));
        const source = log.source === 'arduino' ? '🔌 HW' : '🌐 Web';

        return `
            <div class="history-item">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <span class="history-action">${actionEmoji} ${capitalize(log.action)}</span>
                    <span class="history-time">${source} · ${time}</span>
                </div>
                <div class="history-dialogue">"${dialogue}"</div>
                <div style="margin-top:6px;">
                    <span class="mood-badge" style="background:${moodAfter.color}15;color:${moodAfter.color};border:1px solid ${moodAfter.color}30;padding:2px 8px;font-size:0.65rem;">
                        ${moodAfter.face} ${moodAfter.label}
                    </span>
                </div>
            </div>
        `;
    }).join('');
}

// ============================================
// Effects
// ============================================
function typewriterEffect(text) {
    const el = document.getElementById('dialogue-text');
    if (!el) return;

    el.textContent = '';
    let i = 0;
    const cursor = document.getElementById('dialogue-cursor');
    if (cursor) cursor.style.display = 'inline-block';

    const interval = setInterval(() => {
        if (i < text.length) {
            el.textContent += text.charAt(i);
            i++;
        } else {
            clearInterval(interval);
            if (cursor) setTimeout(() => { cursor.style.display = 'none'; }, 2000);
        }
    }, 50);
}

function showToast(message) {
    const existing = document.querySelector('.toast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('hide');
        setTimeout(() => toast.remove(), 300);
    }, 4000);
}

// ============================================
// Helpers
// ============================================
function setText(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
}

function getLightLabel(val) {
    if (val > 700) return '☀️ Bright';
    if (val > 300) return '🌤️ Dim';
    return '🌙 Dark';
}

function capitalize(str) {
    return str.charAt(0).toUpperCase() + str.slice(1);
}

function timeAgo(date) {
    const seconds = Math.floor((Date.now() - date.getTime()) / 1000);
    if (isNaN(seconds) || seconds < 0) return 'just now';
    if (seconds < 60) return 'just now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;
    return `${Math.floor(seconds / 86400)}d ago`;
}

