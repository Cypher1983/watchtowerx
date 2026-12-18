<script setup>
import { computed } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// The Agent tab: how the site's BeaconX agent is reporting (AgentHealthService).
const props = defineProps({
    // { enabled, last_beacon_at, beacon_online, silence_threshold_minutes, version, version_rating, environment,
    //   cadence: { hours, reports, median_interval_seconds, longest_gap_seconds }, history_days,
    //   silences: { total, confirmed, items: [{ id, started_at, ended_at, seconds, confirmed, misses }] },
    //   rejected: { total, by_type, items: [{ id, type, message, at }] } }
    agent: { type: Object, required: true },
});

const { formatDateTime, formatRelative } = useDateTime();

const duration = (seconds) => {
    if (seconds === null || seconds === undefined) return '—';
    if (seconds < 60) return `${seconds} s`;
    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 48) return `${hours} h ${minutes % 60} min`;
    return `${Math.floor(hours / 24)} d ${hours % 24} h`;
};

const status = computed(() => {
    if (!props.agent.enabled) return { label: 'Off', tone: 'neutral' };
    if (!props.agent.last_beacon_at) return { label: 'Never reported', tone: 'neutral' };
    if (props.agent.beacon_online === false) return { label: 'Silent', tone: 'error' };
    return { label: 'Reporting', tone: 'ok' };
});

const VERSION_TONES = { current: 'ok', outdated: 'warning', security_only: 'warning', eol: 'error' };
const VERSION_LABELS = { current: 'Up to date', outdated: 'Update available', security_only: 'Security fixes only', eol: 'Unsupported' };
const versionStatus = computed(() => props.agent.version_rating?.status ?? null);

const REJECTED_LABELS = { validation_failure: 'Invalid report', ingestion_failure: 'Not stored' };
</script>

<template>
    <div class="agent-health">
        <dl class="agent-facts">
            <div class="agent-fact">
                <dt>Status</dt>
                <dd><AppBadge :tone="status.tone" dot>{{ status.label }}</AppBadge></dd>
            </div>
            <div class="agent-fact">
                <dt>Last report</dt>
                <dd :title="formatDateTime(agent.last_beacon_at)">{{ agent.last_beacon_at ? formatRelative(agent.last_beacon_at) : '—' }}</dd>
            </div>
            <div class="agent-fact">
                <dt>Version</dt>
                <dd>
                    {{ agent.version ?? '—' }}
                    <AppBadge v-if="versionStatus" :tone="VERSION_TONES[versionStatus] ?? 'neutral'" size="sm">{{ VERSION_LABELS[versionStatus] ?? versionStatus }}</AppBadge>
                    <span v-if="versionStatus === 'outdated' && agent.version_rating?.latest" class="agent-hint">latest {{ agent.version_rating.latest }}</span>
                </dd>
            </div>
            <div class="agent-fact">
                <dt>Reports in {{ agent.cadence.hours }} h</dt>
                <dd>
                    {{ agent.cadence.reports }}
                    <span v-if="agent.cadence.median_interval_seconds !== null" class="agent-hint">every {{ duration(agent.cadence.median_interval_seconds) }}</span>
                </dd>
            </div>
            <div class="agent-fact">
                <dt>Longest gap</dt>
                <dd>
                    {{ duration(agent.cadence.longest_gap_seconds) }}
                    <span class="agent-hint">silent after {{ agent.silence_threshold_minutes }} min</span>
                </dd>
            </div>
            <div v-if="agent.environment" class="agent-fact">
                <dt>App environment</dt>
                <dd>{{ agent.environment }}</dd>
            </div>
        </dl>

        <section class="agent-section">
            <h3 class="agent-title">
                Silences
                <span class="agent-hint">
                    {{ agent.silences.total }} in {{ agent.history_days }} days, {{ agent.silences.confirmed }} counted as outages
                </span>
            </h3>
            <p v-if="!agent.silences.items.length" class="agent-empty">The agent has not gone silent in the last {{ agent.history_days }} days.</p>
            <ul v-else class="agent-list">
                <li v-for="silence in agent.silences.items" :key="silence.id" class="agent-row">
                    <AppBadge :tone="silence.ended_at ? (silence.confirmed ? 'warning' : 'neutral') : 'error'" size="sm">
                        {{ silence.ended_at ? (silence.confirmed ? 'Outage' : 'Brief') : 'Silent now' }}
                    </AppBadge>
                    <span :title="formatDateTime(silence.started_at)">{{ formatDateTime(silence.started_at) }}</span>
                    <span class="agent-hint">{{ duration(silence.seconds) }}<template v-if="!silence.ended_at"> so far</template></span>
                </li>
            </ul>
        </section>

        <section class="agent-section">
            <h3 class="agent-title">
                Rejected reports
                <span class="agent-hint">{{ agent.rejected.total }} in {{ agent.history_days }} days</span>
            </h3>
            <p v-if="!agent.rejected.items.length" class="agent-empty">Every report in the last {{ agent.history_days }} days was accepted.</p>
            <ul v-else class="agent-list">
                <li v-for="report in agent.rejected.items" :key="report.id" class="agent-row agent-row--stacked">
                    <div class="agent-row__head">
                        <AppBadge :tone="report.type === 'ingestion_failure' ? 'error' : 'warning'" size="sm">{{ REJECTED_LABELS[report.type] ?? report.type }}</AppBadge>
                        <span :title="formatDateTime(report.at)">{{ formatRelative(report.at) }}</span>
                    </div>
                    <p class="agent-message">{{ report.message }}</p>
                </li>
            </ul>
        </section>
    </div>
</template>

<style scoped>
.agent-health {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.agent-facts {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
    gap: 8px;
}

.agent-fact {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 10px 12px;
}

.agent-fact dt {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.agent-fact dd {
    margin-top: 4px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.agent-title {
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: baseline;
    gap: 8px;
    margin-bottom: 8px;
}

.agent-hint {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.agent-empty {
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.agent-list {
    display: flex;
    flex-direction: column;
}

.agent-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    border-bottom: 1px solid var(--border-secondary);
    font-size: var(--text-sm);
    color: var(--text-primary);
}

.agent-row:last-child {
    border-bottom: none;
}

.agent-row--stacked {
    flex-direction: column;
    align-items: stretch;
    gap: 4px;
}

.agent-row__head {
    display: flex;
    align-items: center;
    gap: 10px;
}

.agent-message {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}
</style>
