import { ref } from 'vue';

const MASTER_GAIN = 1;
// Sound files play at full level, as the tones do.
const FILE_VOLUME = 1;
const ATTACK_S = 0.01;
const SILENT_GAIN = 0.0001;
// A limiter on the way out: loud tones that overlap are held down, not clipped.
const LIMITER = { threshold: -3, knee: 0, ratio: 20, attack: 0.002, release: 0.2 };
// Settings' volumes run 0-100.
const FULL_VOLUME = 100;

// Notes: hz, start (s), length (s), wave, gain (0-1), optional glide-to hz.
const n = (hz, at, length, wave = 'sine', gain = 1, to = null) => ({ hz, at, length, wave, gain, to });

/**
 * Every sound the board makes, most severe first: when several events arrive
 * together, only the first of them in this list plays. Each is a short tone
 * pattern, played unless Settings > Alert sounds gives the event a file.
 */
export const ALERT_SOUNDS = [
    { key: 'outage', label: 'System down', notes: [0, 1, 2].flatMap((i) => [n(880, i * 0.4, 0.18, 'square', 0.6), n(660, i * 0.4 + 0.2, 0.18, 'square', 0.6)]) },
    { key: 'beacon_silent', label: 'Beacon silent', notes: [n(660, 0, 0.45, 'triangle', 1, 330), n(660, 0.5, 0.45, 'triangle', 1, 330)] },
    { key: 'failed_build', label: 'Build failed', notes: [n(110, 0, 0.3, 'sawtooth', 0.7), n(98, 0.35, 0.45, 'sawtooth', 0.7)] },
    { key: 'cron_failed', label: 'Cron job failed', notes: [n(587, 0, 0.18, 'triangle', 0.8), n(440, 0.22, 0.18, 'triangle', 0.8), n(349, 0.44, 0.35, 'triangle', 0.8)] },
    { key: 'ticket_urgent', label: 'Urgent / high ticket', notes: [0, 1, 2].map((i) => n(1320, i * 0.14, 0.1, 'sine', 0.9)) },
    { key: 'ticket_opened', label: 'New ticket', notes: [n(659, 0, 0.3), n(523, 0.3, 0.45)] },
    { key: 'recovered', label: 'System recovered', notes: [n(523, 0, 0.15), n(659, 0.13, 0.15), n(784, 0.26, 0.35)] },
    { key: 'beacon_back', label: 'Beacon back', notes: [n(392, 0, 0.15, 'triangle'), n(523, 0.15, 0.3, 'triangle')] },
    { key: 'cron_recovered', label: 'Cron job recovered', notes: [n(440, 0, 0.12, 'triangle', 0.8), n(587, 0.12, 0.25, 'triangle', 0.8)] },
    { key: 'deploy', label: 'Deploy', notes: [n(300, 0, 0.45, 'sine', 0.8, 1200)] },
    { key: 'release', label: 'Release', notes: [n(523, 0, 0.12, 'triangle'), n(659, 0.12, 0.12, 'triangle'), n(784, 0.24, 0.12, 'triangle'), n(1047, 0.36, 0.5, 'triangle')] },
    { key: 'merge', label: 'Merged', notes: [n(1000, 0, 0.05, 'triangle', 0.7), n(1250, 0.09, 0.06, 'triangle', 0.7)] },
    { key: 'push', label: 'Push', notes: [n(1500, 0, 0.04, 'sine', 0.6)] },
];

const SOUNDS = Object.fromEntries(ALERT_SOUNDS.map((sound) => [sound.key, sound]));
const SEVERITY = ALERT_SOUNDS.map((sound) => sound.key);

// Ticket priorities loud enough to sound as urgent.
const URGENT_PRIORITIES = ['urgent', 'high'];

// Timeline event types that sound as themselves; the rest are decided below or stay silent.
const DIRECT = ['outage', 'beacon_silent', 'failed_build', 'cron_failed', 'recovered', 'beacon_back', 'cron_recovered', 'deploy', 'release', 'merge', 'push'];

/**
 * The sound a timeline event makes, or null for none: new tickets ding
 * (urgent and high ones ping), a priority raised to urgent or high pings,
 * and assignments and status changes stay quiet.
 */
export function soundFor(event) {
    if (DIRECT.includes(event.type)) return event.type;
    const urgent = URGENT_PRIORITIES.includes(event.priority);
    if (event.type === 'ticket_opened') return urgent ? 'ticket_urgent' : 'ticket_opened';
    if (event.type === 'ticket_priority' && urgent) return 'ticket_urgent';

    return null;
}

// The most severe sound among some events that is on (isOn, by sound key),
// or null when none of them sounds.
export function loudestOf(events, isOn = () => true) {
    const keys = events.map(soundFor).filter((key) => key && isOn(key));

    return SEVERITY.find((key) => keys.includes(key)) ?? null;
}

// One audio context and file cache for the page; browsers cap the number of contexts.
let context = null;
let output = null;
const unlocked = ref(false);
const files = new Map();

// The file at a URL, ready to play, or null when it will not load (cached either way).
function fileAt(url) {
    if (!files.has(url)) {
        files.set(url, new Promise((resolve) => {
            const audio = new Audio(url);
            audio.preload = 'auto';
            audio.addEventListener('canplaythrough', () => resolve(audio), { once: true });
            audio.addEventListener('error', () => resolve(null), { once: true });
        }));
    }

    return files.get(url);
}

// level scales the tones' loudness (0-1).
function playNotes(notes, level = 1) {
    const start = context.currentTime;
    for (const note of notes) {
        const osc = context.createOscillator();
        const gain = context.createGain();
        const from = start + note.at;
        const until = from + note.length;
        osc.type = note.wave;
        osc.frequency.setValueAtTime(note.hz, from);
        if (note.to) osc.frequency.exponentialRampToValueAtTime(note.to, until);
        gain.gain.setValueAtTime(SILENT_GAIN, from);
        gain.gain.exponentialRampToValueAtTime(MASTER_GAIN * note.gain * level, from + ATTACK_S);
        gain.gain.exponentialRampToValueAtTime(SILENT_GAIN, until);
        osc.connect(gain).connect(output);
        osc.start(from);
        osc.stop(until);
    }
}

// Plays the file at url at level (0-1); false when it would not play.
async function playFile(url, level) {
    const audio = await fileAt(url);
    if (!audio) return false;
    audio.currentTime = 0;
    audio.volume = FILE_VOLUME * level;

    return audio.play().then(() => true, () => false);
}

/**
 * The board's alert sounds. Browsers only let a page make sound after a
 * click on it, so unlock() must run from one; until then play() is silent.
 */
export function useAlertSounds() {
    async function unlock() {
        const AudioContext = window.AudioContext ?? window.webkitAudioContext;
        if (!AudioContext) return false;
        if (!context) {
            context = new AudioContext();
            output = context.createDynamicsCompressor();
            Object.entries(LIMITER).forEach(([param, value]) => output[param].setValueAtTime(value, context.currentTime));
            output.connect(context.destination);
        }
        await context.resume().catch(() => {});
        unlocked.value = context.state === 'running';

        return unlocked.value;
    }

    /**
     * Plays a sound as Settings has it: nothing while it is off, else its file
     * (url) or else its built-in tone, at volume (0-100).
     */
    async function play(key, { enabled = true, volume = FULL_VOLUME, url = null } = {}) {
        const sound = SOUNDS[key];
        const level = volume / FULL_VOLUME;
        if (!unlocked.value || !enabled || level <= 0) return;
        if (url && await playFile(url, level)) return;
        if (sound) playNotes(sound.notes, level);
    }

    /**
     * play() for Settings' preview buttons: it runs from a click, so it
     * unlocks sound first, and plays even a sound that is switched off.
     */
    async function preview(key, { url = null, volume = FULL_VOLUME } = {}) {
        if (!(await unlock())) return;
        await play(key, { url, volume });
    }

    // Fetches files ahead, so the first alert that plays one does not wait on it.
    const preload = (urls) => urls.filter(Boolean).forEach(fileAt);

    return { unlocked, unlock, play, preview, preload };
}
