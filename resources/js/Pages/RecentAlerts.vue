<template>
    <Head title="Recent Alerts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Recent Alerts</h1>
                    <div class="dashboard-subtitle">Detailed view of recent system alerts</div>
                </div>
                <div class="alerts-header-side">
                    <EnvironmentFilter v-model="env" id="alerts-environment" />
                    <GroupByServerToggle />
                    <div class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
                </div>
            </div>
            <AlertsTabs />
        </template>

        <div class="dashboard-content">
            <div class="dashboard-grid">
                <div class="alerts-section">
                    <div class="alerts-card">
                        <div class="alerts-card-head">
                            <h2 class="alerts-card-title">System alerts</h2>
                            <div role="group" aria-label="Show alerts of level" class="level-chips">
                                <button
                                    v-for="chip in LEVEL_CHIPS"
                                    :key="chip.value"
                                    type="button"
                                    class="level-chip"
                                    :class="{ 'level-chip--current': level === chip.value }"
                                    :aria-pressed="level === chip.value"
                                    @click="level = chip.value"
                                >
                                    {{ chip.label }} <span class="level-chip__count">{{ levelCounts[chip.value] }}</span>
                                </button>
                            </div>
                        </div>
                        <p v-if="!alerts.length" class="alerts-empty">No alerts yet.</p>
                        <p v-else-if="!sections.length" class="alerts-empty">No {{ level }} alerts in this list.</p>
                        <!-- One list per day, newest first, so "what happened today" reads first;
                             or one per server, with "Group by server". -->
                        <section v-for="day in sections" :key="day.key" class="alerts-day" :aria-labelledby="`alerts-day-${day.key}`">
                            <h3 :id="`alerts-day-${day.key}`" class="alerts-day__title">{{ day.label }}</h3>
                            <ol class="alerts-day__list">
                                <li v-for="alert in day.alerts" :key="alert.id" class="alert-row">
                                    <time class="alert-row__time" :class="{ 'alert-row__time--full': groupedByServer }" :datetime="alert.created_at">{{ groupedByServer ? formatDateTime(alert.created_at) : formatTime(alert.created_at) }}</time>
                                    <span class="alert-row__level" :class="`alert-row__level--${levelOf(alert)}`">
                                        <span class="alert-row__dot" aria-hidden="true" />{{ alert.alert_type ?? 'Info' }}
                                    </span>
                                    <span class="alert-row__body">
                                        <span v-if="alert.system" class="alert-row__site">{{ alert.system.name }}</span>
                                        <span v-if="alert.system && env === 'all' && alert.system.env_type && alert.system.env_type !== 'Production'" class="alert-row__env">{{ alert.system.env_type }}</span>
                                        <span class="alert-row__message">{{ alert.message }}</span>
                                    </span>
                                </li>
                            </ol>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import { Head, router } from '@inertiajs/vue3';
import { useDateTime } from '@/composables/useDateTime.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import GroupByServerToggle from '@/Components/GroupByServerToggle.vue';
import { useGroupByServer } from '@/composables/useGroupByServer.js';

const { formatDateTime, formatDate, formatTime } = useDateTime();

const props = defineProps({
    alerts: { type: Array, default: () => [] },
});

const lastUpdated = ref('');

// The server picks the alerts, so a change of environment reloads them.
const { env } = useEnvironmentFilter({
    onChange: (value) => router.reload({
        data: { env: value },
        only: ['alerts'],
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => { lastUpdated.value = formatDateTime(new Date(), { seconds: true }); },
    }),
});

onMounted(() => {
    lastUpdated.value = formatDateTime(new Date(), { seconds: true });
});

// Stored as Critical / Warning / Info; the styles use lowercase levels.
const levelOf = (alert) => (alert.alert_type ?? 'Info').toLowerCase();

const MS_PER_DAY = 24 * 60 * 60 * 1000;

// Level filter: all, or one of the stored levels.
const LEVEL_CHIPS = [
    { value: 'all', label: 'All' },
    { value: 'critical', label: 'Critical' },
    { value: 'warning', label: 'Warning' },
    { value: 'info', label: 'Info' },
];
const level = ref('all');
const levelCounts = computed(() => Object.fromEntries(LEVEL_CHIPS.map(({ value }) => [
    value,
    value === 'all' ? props.alerts.length : props.alerts.filter((alert) => levelOf(alert) === value).length,
])));
const shownAlerts = computed(() => (level.value === 'all' ? props.alerts : props.alerts.filter((alert) => levelOf(alert) === level.value)));

// Alerts arrive newest first; group them by calendar day in the app timezone.
const days = computed(() => {
    const today = formatDate(new Date());
    const yesterday = formatDate(new Date(Date.now() - MS_PER_DAY));
    const groups = [];
    for (const alert of shownAlerts.value) {
        const key = formatDate(alert.created_at);
        let group = groups.at(-1);
        if (!group || group.key !== key) {
            const label = key === today ? `Today · ${key}` : key === yesterday ? `Yesterday · ${key}` : key;
            group = { key, label, alerts: [] };
            groups.push(group);
        }
        group.alerts.push(alert);
    }
    return groups;
});

// "Group by server": one list per server instead of per day, each still newest first.
const { grouped: groupedByServer, groupByServer } = useGroupByServer();
const sections = computed(() => (groupedByServer.value
    ? groupByServer(shownAlerts.value, (alert) => alert.system?.server).map((group) => ({
        key: group.key,
        label: group.server?.name ?? 'No server',
        alerts: group.items,
    }))
    : days.value));
</script>

<style scoped>
.alerts-header-side {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1rem;
}

.alert-row__env {
    font-size: 0.75rem;
    font-weight: 500;
    padding: 0 0.4rem;
    border-radius: 0.25rem;
    border: 1px solid currentColor;
    color: var(--text-secondary);
    white-space: nowrap;
}

.dashboard-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0;
}

.dashboard-title {
    color: var(--text-primary);
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0;
}

.dashboard-subtitle {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.dashboard-meta {
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.dashboard-content {
    max-width: 1600px;
    margin: 0 auto;
    padding: 20px;
    background: transparent;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}

.alerts-section {
    grid-column: span 1;
}

.alerts-card {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.alerts-card-title {
    margin: 0 0 16px 0;
    font-size: 1.125rem;
    color: var(--text-primary);
    font-weight: 600;
}

.alerts-card-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1rem;
}

.alerts-card-head .alerts-card-title {
    margin: 0;
}

.level-chips {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 3px;
    border-radius: 8px;
    background: var(--surface-subtle);
    border: 1px solid var(--border-primary);
}

.level-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 2.25rem;
    padding: 0 12px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary);
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 500;
}

.level-chip:hover {
    color: var(--text-primary);
}

.level-chip:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 1px;
}

.level-chip--current {
    background: var(--btn-default-bg);
    color: var(--text-primary);
    font-weight: 600;
}

.level-chip__count {
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.alerts-empty {
    margin: 0;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.alerts-day + .alerts-day {
    margin-top: 1.25rem;
}

.alerts-day__title {
    margin: 0 0 0.5rem;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.alerts-day__list {
    margin: 0;
    padding: 0;
    list-style: none;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.alert-row:has(.alert-row__time--full) {
    grid-template-columns: 9.5rem 6.5rem minmax(0, 1fr);
}

.alert-row {
    display: grid;
    grid-template-columns: 4rem 6.5rem minmax(0, 1fr);
    gap: 0.5rem 1rem;
    align-items: baseline;
    padding: 0.75rem 1rem;
    border-top: 1px solid var(--border-primary);
}

.alert-row:first-child {
    border-top: 0;
}

.alert-row__time {
    color: var(--text-muted);
    font-size: 0.8125rem;
    font-variant-numeric: tabular-nums;
}

/* The level is written out, not only coloured. */
.alert-row__level {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.8125rem;
    font-weight: 600;
}

.alert-row__dot {
    width: 0.625rem;
    height: 0.625rem;
    border-radius: 50%;
    background: currentColor;
}

.alert-row__level--critical { color: var(--status-error); }
.alert-row__level--warning { color: var(--status-warning); }
.alert-row__level--info { color: var(--status-info); }

.alert-row__body {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    min-width: 0;
    font-size: 0.875rem;
}

.alert-row__site {
    color: var(--text-primary);
    font-weight: 600;
}

.alert-row__message {
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}

.alerts-actions {
    padding-top: 16px;
    border-top: 1px solid var(--border-primary);
}

.btn-back {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: var(--bg-secondary);
    color: var(--text-primary);
    padding: 0.6rem 1.2rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    display: inline-block;
}

.btn-back:hover {
    background-color: var(--status-info);
}

/* Responsive design */
@media (max-width: 768px) {
    .dashboard-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
    }
    
    .dashboard-content {
        padding: 12px;
        margin: 12px auto;
    }
    
    .alerts-card {
        padding: 16px;
    }
    
    .alert-row {
        grid-template-columns: 4rem minmax(0, 1fr);
    }

    .alert-row__body {
        grid-column: 1 / -1;
    }
}
</style>