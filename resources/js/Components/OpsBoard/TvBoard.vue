<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import OpsTimeline from '@/Components/OpsBoard/OpsTimeline.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useDownDuration } from '@/composables/useDownDuration.js';
import { useSystemHealth } from '@/composables/useSystemHealth.js';
import { ALERT_SOUNDS, loudestOf, useAlertSounds } from '@/composables/useAlertSounds.js';
import { useNewTimelineEvents } from '@/composables/useNewTimelineEvents.js';
import { useOutageReminder } from '@/composables/useOutageReminder.js';
import { useAppConfig } from '@/composables/useAppConfig.js';
import { useBoardIdle } from '@/composables/useBoardIdle.js';
import { shortAge } from '@/utils/shortAge.js';

const props = defineProps({
    board: { type: Object, required: true },
    // The KPI row as the board page builds it.
    kpis: { type: Array, required: true },
    timeline: { type: Object, default: null },
    // When the board's data last arrived, and how often it reloads.
    refreshedAt: { type: Date, required: true },
    refreshMs: { type: Number, required: true },
    // How each event sounds, by key: { enabled, volume, url }, as Settings > Alert sounds has it.
    sounds: { type: Object, default: null },
    // Environments whose events show but never sound (Settings > Alerts by environment).
    quietEnvironments: { type: Array, default: () => [] },
});

const TICK_MS = 1000;
const MS_PER_SECOND = 1000;

const { formatDateTime } = useDateTime();
const { downFor } = useDownDuration();
const { healthLine, cronLine, outageTicketLabel, tileTone, worstFirst } = useSystemHealth();

// Ticks every second for the countdown.
const now = ref(Date.now());
let ticker = null;
onMounted(() => { ticker = setInterval(() => { now.value = Date.now(); }, TICK_MS); });
onUnmounted(() => clearInterval(ticker));

const refreshedClock = computed(() => props.refreshedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }));
const nextIn = computed(() => Math.max(0, Math.ceil((props.refreshedAt.getTime() + props.refreshMs - now.value) / MS_PER_SECOND)));

const systems = computed(() => worstFirst(props.board.systems));

// The board covers the screen; the page under it (and its footer) must not scroll.
onMounted(() => { document.documentElement.style.overflow = 'hidden'; });
onUnmounted(() => { document.documentElement.style.overflow = ''; });

// The browser only goes full screen on a click; F11 does the same.
const fullscreen = ref(false);
const canFullscreen = typeof document !== 'undefined' && Boolean(document.documentElement.requestFullscreen);
const syncFullscreen = () => { fullscreen.value = document.fullscreenElement !== null; };
const toggleFullscreen = () => (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {});
onMounted(() => document.addEventListener('fullscreenchange', syncFullscreen));
onUnmounted(() => document.removeEventListener('fullscreenchange', syncFullscreen));

// Alert sounds, wanted or not per screen (on unless muted here). Browsers
// only allow sound after a click, so until one comes the button asks for it;
// a kiosk browser that allows autoplay starts with sound on.
const SOUND_KEY = 'ops-board:tv-sound';
const { unlocked, unlock, play, preview, preload } = useAlertSounds();
const soundWanted = ref(localStorage.getItem(SOUND_KEY) !== 'off');
// Settings' master switch silences every screen, whatever its own button says.
const { isEnabled, getConfig } = useAppConfig();
const soundsAllowed = computed(() => isEnabled('ops_board_sounds'));
const soundOn = computed(() => soundsAllowed.value && soundWanted.value && unlocked.value);
const soundLabel = computed(() => {
    if (!soundWanted.value) return '🔇 Sound off';

    return unlocked.value ? '🔊 Sound on' : '🔇 Click to enable sound';
});
const toggleSound = async () => {
    soundWanted.value = !soundOn.value;
    localStorage.setItem(SOUND_KEY, soundWanted.value ? 'on' : 'off');
    if (soundWanted.value) await unlock();
};
// Any click or key on the board unlocks sound when the screen wants it; the
// sound button's own press is left to its click, which would else mute it.
const unlockOnGesture = (event) => {
    if (soundWanted.value && !unlocked.value && !event.target.closest?.('[data-sound-toggle]')) unlock();
};
const GESTURES = ['pointerdown', 'keydown'];
onMounted(() => {
    if (soundWanted.value) unlock();
    GESTURES.forEach((type) => document.addEventListener(type, unlockOnGesture));
});
onUnmounted(() => GESTURES.forEach((type) => document.removeEventListener(type, unlockOnGesture)));

// Each event's setting; one Settings has never saved sounds as before (on, full, its tone).
const settingOf = (key) => props.sounds?.[key] ?? {};
const isOn = (key) => settingOf(key).enabled !== false;
watch(() => props.sounds, (sounds) => preload(Object.values(sounds ?? {}).map((sound) => sound.url)), { immediate: true });

// A quiet environment's systems and events show but never sound; deploys have none and do.
const soundsIn = (environment) => !environment || !props.quietEnvironments.includes(environment);

// The alarm again every 5 minutes while a system is down and unacknowledged
// (unless Settings has the outage sound off).
const { sounded: alarmSounded } = useOutageReminder(() => props.board.systems.filter((system) => soundsIn(system.environment)), () => {
    const sounding = soundOn.value && isOn('outage');
    if (sounding) play('outage', settingOf('outage'));

    return sounding;
});
// Sounds that already tell of an outage, so its repeat counts from them.
const ALARMS = ['outage', 'beacon_silent'];

// Once nothing has changed for Settings' quiet minutes, a clock covers the
// board: no system down, no tile worse, nothing new on the timeline, no click
// or key. Problems that were already showing (a breached SLA, a silent agent)
// let it sleep; an outage keeps it up. Quiet environments neither keep it up
// nor wake it, as they never sound.
const idleUrl = computed(() => getConfig('ops_board_idle_url'));
const audibleSystems = () => props.board.systems.filter((system) => soundsIn(system.environment));
const isCalm = () => audibleSystems().every((system) => system.is_online !== false);
const { idle, wake } = useBoardIdle(() => (idleUrl.value ? getConfig('ops_board_idle_minutes') : null), isCalm);
onMounted(() => GESTURES.forEach((type) => document.addEventListener(type, wake)));
onUnmounted(() => GESTURES.forEach((type) => document.removeEventListener(type, wake)));

// A tile that got worse since the last reload wakes the board (ok → warn →
// critical); one new to the board counts from ok. The first load only notes them.
const TONE_RANK = { ok: 0, warn: 1, critical: 2 };
let lastRanks = null;
watch(() => props.board.systems, () => {
    const ranks = new Map(audibleSystems().map((system) => [system.id, TONE_RANK[tileTone(system)] ?? 0]));
    if (lastRanks && [...ranks].some(([id, rank]) => rank > (lastRanks.get(id) ?? 0))) wake();
    lastRanks = ranks;
}, { immediate: true });

// What arrived since the last reload wakes the board and sounds once, as its most severe event.
useNewTimelineEvents(() => props.timeline, (events) => {
    const audible = events.filter((event) => soundsIn(event.environment));
    if (audible.length) wake();
    const key = loudestOf(audible, isOn);
    if (!key || !soundOn.value) return;
    play(key, settingOf(key));
    if (ALARMS.includes(key)) alarmSounded();
});

// Every alert sound on demand, as Settings has it, to hear them and set the
// screen's volume; one that is off still plays here, marked so.
const testingSounds = ref(false);
const testSound = (key) => preview(key, { url: settingOf(key).url ?? null, volume: settingOf(key).volume });

// How an up system is doing, worded as on the wall.
const stateOf = (system) => healthLine(system) ?? { text: 'Up', tone: 'muted' };

// The outage ticket, else open and pending tickets with the oldest one's age.
const ticketsOf = (system) => {
    const outage = outageTicketLabel(system);
    if (outage) return outage;
    const open = system.counts ? system.counts.open + system.counts.pending : 0;
    if (!open) return null;
    const oldest = shortAge(system.counts.oldest_open_at, now.value);
    return oldest ? `${open} open · oldest ${oldest}` : `${open} open`;
};
</script>

<template>
    <div class="tv">
        <Transition name="tv-idle">
            <div v-if="idle" class="tv-idle" role="status" aria-label="All clear: the Ops Board is quiet. Click to show it." @click="wake">
                <iframe :src="idleUrl" title="Clock" class="tv-idle__frame" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin" allow="screen-wake-lock" tabindex="-1" />
                <span class="tv-idle__cover" aria-hidden="true"></span>
                <span class="tv-idle__badge">
                    <img src="/images/logo-alt.png" alt="" class="tv-idle__logo">
                    <span>WatchTowerX</span>
                    <i aria-hidden="true"></i>All clear · Ops Board live
                </span>
            </div>
        </Transition>

        <header class="tv-top">
            <h1 class="tv-top__title">
                <img src="/images/logo-alt.png" alt="" class="tv-top__logo">
                <span>WatchTowerX</span>
                <span class="tv-top__page">· Ops Board</span>
            </h1>
            <span v-if="board.unreachable_since" class="tv-top__warn" role="status">Resolv unreachable since {{ formatDateTime(board.unreachable_since) }}</span>
            <span class="tv-top__live">
                <i aria-hidden="true"></i>Live · refreshed {{ refreshedClock }} · next in {{ nextIn }}s
            </span>
            <span class="tv-top__actions">
                <span v-if="!soundsAllowed" class="tv-top__muted">Sounds off in Settings</span>
                <button
                    v-else
                    type="button"
                    class="tv-btn"
                    :class="{ 'tv-btn--warn': soundWanted && !unlocked, 'tv-btn--muted': !soundWanted }"
                    :aria-pressed="soundOn"
                    data-sound-toggle
                    @click="toggleSound"
                >{{ soundLabel }}</button>
                <button v-if="soundsAllowed" type="button" class="tv-btn" :aria-expanded="testingSounds" aria-controls="tv-sound-test" @click="testingSounds = !testingSounds">Test sounds</button>
                <button v-if="canFullscreen" type="button" class="tv-btn" @click="toggleFullscreen">{{ fullscreen ? 'Exit full screen' : 'Full screen' }}</button>
                <Link :href="route('ops-board.index')" class="tv-btn">Exit TV</Link>
            </span>
        </header>

        <div v-if="soundsAllowed && testingSounds" id="tv-sound-test" class="tv-sound-test" role="group" aria-label="Test alert sounds" @keydown.esc="testingSounds = false">
            <button v-for="sound in ALERT_SOUNDS" :key="sound.key" type="button" class="tv-btn" @click="testSound(sound.key)">{{ sound.label }}{{ isOn(sound.key) ? '' : ' (off)' }}</button>
            <button type="button" class="tv-btn tv-btn--muted" @click="testingSounds = false">Close</button>
        </div>

        <p v-if="!board.enabled" class="tv-empty">The Resolv integration is off.</p>
        <template v-else>
            <dl class="tv-kpis">
                <div v-for="kpi in kpis" :key="kpi.key" class="tv-kpi" :class="`tv-kpi--${kpi.tone}`">
                    <dt class="tv-kpi__label">{{ kpi.label }}</dt>
                    <dd class="tv-kpi__value">{{ kpi.value }}</dd>
                    <dd v-if="kpi.detail" class="tv-kpi__detail">{{ kpi.detail }}</dd>
                </div>
            </dl>

            <div class="tv-main">
                <ul v-if="systems.length" class="tv-systems" aria-label="Linked systems">
                    <li
                        v-for="system in systems"
                        :key="system.id"
                        class="tv-system"
                        :class="[`tv-system--${tileTone(system)}`, { 'tv-system--down': system.is_online === false }]"
                    >
                        <span class="tv-system__name">
                            <span class="tv-dot" :class="system.is_online === false ? 'tv-dot--down' : 'tv-dot--up'" />
                            <span class="tv-system__label">{{ system.name }}</span>
                            <span class="sr-only">{{ system.is_online === false ? '(down)' : '(up)' }}</span>
                        </span>
                        <span class="tv-system__meta">
                            <span v-if="system.is_online === false" class="tv-system__state tv-tone--critical">
                                Down{{ system.down_since ? ` ${downFor(system.down_since)}` : '' }}
                            </span>
                            <span v-else class="tv-system__state" :class="`tv-tone--${stateOf(system).tone}`">{{ stateOf(system).text }}</span>
                            <span v-if="ticketsOf(system)" class="tv-system__tickets">{{ ticketsOf(system) }}</span>
                        </span>
                        <span v-if="system.is_online === false && system.acknowledged_by" class="tv-system__acked">Acknowledged by {{ system.acknowledged_by }}</span>
                        <span v-if="cronLine(system)" class="tv-system__cron tv-tone--warn">
                            <span aria-hidden="true">⏰</span> {{ cronLine(system).text }}
                        </span>
                    </li>
                </ul>
                <p v-else class="tv-empty">No active monitored system is linked to a Resolv application yet.</p>

                <OpsTimeline :timeline="timeline" class="tv-feed" />
            </div>
        </template>
    </div>
</template>

<style scoped>
/* The app's own theme, sized up to read across a room. */
.tv {
    position: fixed;
    inset: 0;
    z-index: 40;
    box-sizing: border-box;
    display: grid;
    grid-template-rows: auto auto minmax(0, 1fr);
    gap: clamp(0.75rem, 1vw, 1.25rem);
    padding: clamp(0.75rem, 1.5vw, 1.75rem);
    overflow: hidden;
    background: var(--bg-primary);
    color: var(--text-primary);
    font-size: clamp(0.875rem, 0.9vw, 1.25rem);
}

.tv-top { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 1.5rem; color: var(--text-muted); font-size: 0.9em; }
.tv-top__title { display: inline-flex; align-items: center; gap: 0.4em; margin: 0; color: var(--text-primary); font-size: 1.5em; font-weight: 600; }
.tv-top__logo { width: 1.75em; height: 1.75em; flex: none; object-fit: contain; }
.tv-top__page { color: var(--text-muted); font-weight: 500; }
.tv-top__warn { color: var(--status-warning); font-weight: 600; }
.tv-top__live { display: inline-flex; align-items: center; gap: 0.5rem; margin-left: auto; font-variant-numeric: tabular-nums; }
.tv-top__live i {
    width: 0.6em;
    height: 0.6em;
    border-radius: 9999px;
    background: var(--status-success);
    box-shadow: 0 0 0 0.3em color-mix(in srgb, var(--status-success) 25%, transparent);
    animation: tv-pulse 2s ease-in-out infinite;
}
@keyframes tv-pulse { 50% { box-shadow: 0 0 0 0.15em color-mix(in srgb, var(--status-success) 10%, transparent); } }
@media (prefers-reduced-motion: reduce) { .tv-top__live i { animation: none; } }
.tv-top__actions { display: inline-flex; align-items: center; gap: 0.5rem; }
.tv-top__muted { color: var(--text-muted); font-size: 0.9em; }
.tv-btn {
    padding: 0.375rem 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
    color: var(--text-accent);
    font: inherit;
    font-size: 0.9em;
    font-weight: 600;
    cursor: pointer;
}
.tv-btn:hover { border-color: var(--text-accent); }
.tv-btn--muted { color: var(--text-muted); }
.tv-btn--warn { color: var(--status-warning); border-color: var(--status-warning); }

/* Over the board, under the header's buttons. */
.tv-sound-test {
    position: absolute;
    top: clamp(3.5rem, 5vw, 5rem);
    right: clamp(0.75rem, 1.5vw, 1.75rem);
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    max-width: 40em;
    padding: 0.75rem;
    border-radius: 10px;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
    box-shadow: 0 10px 30px rgb(0 0 0 / 0.35);
}

/* As the board's KPI row, larger. */
.tv-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0.75rem; margin: 0; }
.tv-kpi {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    padding: 0.75em 1em;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}
.tv-kpi__value { order: -1; margin: 0; color: var(--text-primary); font-size: 2.25em; font-weight: 700; line-height: 1.15; font-variant-numeric: tabular-nums; }
.tv-kpi__label { color: var(--text-muted); font-size: 0.8em; font-weight: 500; text-transform: uppercase; letter-spacing: 0.04em; }
.tv-kpi__detail { margin: 0; color: var(--text-secondary); font-size: 0.8em; }
.tv-kpi--critical .tv-kpi__value { color: var(--status-error); }
.tv-kpi--warn .tv-kpi__value { color: var(--status-warning); }
.tv-kpi--ok .tv-kpi__value { color: var(--status-success); }

.tv-main { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); gap: 0.75rem; min-height: 0; }

/* As the wall's tiles: status edge, dot, ticket in the accent colour. */
.tv-systems {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(14em, 1fr));
    align-content: start;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    overflow: hidden;
    list-style: none;
}
.tv-system {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.75em 1em;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-left: 4px solid var(--status-success);
}
.tv-system--warn { border-color: color-mix(in srgb, var(--status-warning) 55%, transparent); border-left-color: var(--status-warning); }
.tv-system--critical { border-color: color-mix(in srgb, var(--status-error) 55%, transparent); border-left-color: var(--status-error); }
.tv-system--down { background: color-mix(in srgb, var(--status-error) 10%, var(--bg-card)); }
.tv-system__name { display: flex; align-items: center; gap: 0.5rem; min-width: 0; color: var(--text-primary); font-weight: 600; }
.tv-system__label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tv-system__meta { display: flex; justify-content: space-between; align-items: baseline; gap: 0.5rem; font-size: 0.875em; }
.tv-system__state { font-weight: 600; color: var(--text-secondary); }
.tv-system__tickets { color: var(--text-accent); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9em; white-space: nowrap; }
.tv-system__acked { color: var(--text-secondary); font-size: 0.8em; }
.tv-system__cron { font-size: 0.8em; font-weight: 600; overflow-wrap: anywhere; }
.tv-tone--critical { color: var(--status-error); }
.tv-tone--warn { color: var(--status-warning); }
.tv-tone--muted { color: var(--text-secondary); font-weight: 500; }

.tv-dot { width: 0.55em; height: 0.55em; flex: none; border-radius: 999px; }
.tv-dot--up { background: var(--status-success); }
.tv-dot--down { background: var(--status-error); }

/* The timeline fills its column; what does not fit is cut, not scrolled. */
.tv-feed { min-height: 0; overflow: hidden; }
.tv-feed :deep(.ops-timeline__event) { grid-template-columns: 7.5em minmax(0, 1fr) auto; row-gap: 0.1rem; font-size: 0.9em; }
.tv-feed :deep(.ops-timeline__detail) { grid-row: 2; grid-column: 2 / 4; max-width: none; font-size: 0.85em; }
.tv-feed :deep(.ops-timeline__at) { grid-row: 1; grid-column: 3; }
.tv-feed :deep(.ops-timeline__title a) { pointer-events: none; }

.tv-empty { color: var(--text-muted); }

/* The clock over the whole board. The cover takes every click, which wakes the
   board: Chrome can hand a click to a cross-origin frame despite pointer-events. */
.tv-idle { position: absolute; inset: 0; z-index: 2; background: #000; cursor: pointer; }
.tv-idle__frame { width: 100%; height: 100%; border: 0; pointer-events: none; }
.tv-idle__cover { position: absolute; inset: 0; }
/* Top left: the clock's own caption and buttons take the other corners. */
.tv-idle__badge {
    position: absolute;
    left: clamp(0.75rem, 1.5vw, 1.75rem);
    top: clamp(0.75rem, 1.5vw, 1.75rem);
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.3rem 0.9rem 0.3rem 0.3rem;
    border-radius: 9999px;
    background: rgb(0 0 0 / 0.55);
    color: rgb(255 255 255 / 0.85);
    font-size: 0.95em;
    font-weight: 600;
}
/* The navy logo on a light chip, to read against the dark badge. */
.tv-idle__logo { width: 2em; height: 2em; padding: 0.15em; border-radius: 9999px; background: rgb(255 255 255 / 0.9); object-fit: contain; }
.tv-idle__badge i { width: 0.6em; height: 0.6em; border-radius: 9999px; background: var(--status-success); }
.tv-idle-enter-active, .tv-idle-leave-active { transition: opacity 0.6s ease; }
.tv-idle-enter-from, .tv-idle-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) { .tv-idle-enter-active, .tv-idle-leave-active { transition: none; } }
</style>
