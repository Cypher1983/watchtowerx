<template>
    <Head title="System alerts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">System alerts</h1>
                    <div class="dashboard-subtitle">The last 100 alerts, newest first. Select one for its details.</div>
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
                                <li v-for="alert in day.items" :key="alert.id" class="alert-item">
                                    <button
                                        type="button"
                                        class="alert-row"
                                        :class="{ 'alert-row--selected': selected?.id === alert.id }"
                                        @click="openAlert(alert)"
                                    >
                                        <time class="alert-row__time" :class="{ 'alert-row__time--full': groupedByServer }" :datetime="alert.created_at">{{ groupedByServer ? formatDateTime(alert.created_at) : formatTime(alert.created_at) }}</time>
                                        <span class="alert-row__level" :class="`alert-row__level--${levelOf(alert)}`">
                                            <span class="alert-row__dot" aria-hidden="true" />{{ alert.alert_type ?? 'Info' }}
                                        </span>
                                        <span class="alert-row__body">
                                            <span v-if="alert.system" class="alert-row__site">{{ alert.system.name }}</span>
                                            <span v-if="alert.system && env === 'all' && alert.system.env_type && alert.system.env_type !== 'Production'" class="alert-row__env">{{ alert.system.env_type }}</span>
                                            <span class="alert-row__message">{{ alert.message }}</span>
                                        </span>
                                    </button>
                                </li>
                            </ol>
                        </section>
                    </div>
                </div>
            </div>
        </div>
        <SidePanel
            :open="selected !== null"
            :title="selected?.system?.name ?? 'Alert'"
            :eyebrow="selected ? `${selected.alert_type ?? 'Info'} alert` : ''"
            close-label="Close alert"
            @close="closeAlert"
        >
            <template v-if="selected" #badges>
                <span class="alert-row__level" :class="`alert-row__level--${levelOf(selected)}`">
                    <span class="alert-row__dot" aria-hidden="true" />{{ selected.alert_type ?? 'Info' }}
                </span>
                <span v-if="selected.system?.env_type && selected.system.env_type !== 'Production'" class="alert-row__env">{{ selected.system.env_type }}</span>
            </template>

            <template v-if="selected">
                <section aria-labelledby="alert-panel-message">
                    <h3 id="alert-panel-message" class="side-panel-section">Message</h3>
                    <p class="alert-panel__message">{{ selected.message }}</p>
                </section>

                <dl class="side-panel-facts">
                    <dt>When</dt>
                    <dd>
                        <time :datetime="selected.created_at">{{ formatDateTime(selected.created_at) }}</time>
                        <span class="alert-panel__muted"> · {{ formatRelative(selected.created_at) }}</span>
                    </dd>
                    <template v-if="selected.system">
                        <dt>Site</dt>
                        <dd>
                            <Link v-if="can.viewMonitoredSites" :href="route('monitored-sites.show', selected.system.id)" class="alert-panel__link">{{ selected.system.name }}</Link>
                            <template v-else>{{ selected.system.name }}</template>
                        </dd>
                        <dt>Server</dt>
                        <dd>
                            <Link v-if="selected.system.server && can.viewServers" :href="route('servers.show', selected.system.server.id)" class="alert-panel__link">{{ selected.system.server.name }}</Link>
                            <template v-else>{{ selected.system.server?.name ?? 'None' }}</template>
                        </dd>
                        <dt>Environment</dt>
                        <dd>{{ selected.system.env_type ?? '—' }}</dd>
                    </template>
                </dl>

                <!-- The site's open outage ticket; only sent to those who may change tickets. -->
                <section v-if="selected.system?.open_ticket" aria-labelledby="alert-panel-ticket">
                    <h3 id="alert-panel-ticket" class="side-panel-section">Resolv ticket</h3>
                    <OutageTicketActions :reference="selected.system.open_ticket.reference_id" :url="selected.system.open_ticket.ticket_url" />
                </section>

                <section v-if="siteAlerts.length" aria-labelledby="alert-panel-others">
                    <h3 id="alert-panel-others" class="side-panel-section">Other alerts for this site</h3>
                    <ol class="alert-panel__others">
                        <li v-for="other in siteAlerts" :key="other.id">
                            <button type="button" class="alert-panel__other" @click="openAlert(other)">
                                <span class="alert-row__level" :class="`alert-row__level--${levelOf(other)}`">
                                    <span class="alert-row__dot" aria-hidden="true" />{{ other.alert_type ?? 'Info' }}
                                </span>
                                <time class="alert-row__time" :datetime="other.created_at">{{ formatDateTime(other.created_at) }}</time>
                                <span class="alert-panel__other-message">{{ other.message }}</span>
                            </button>
                        </li>
                    </ol>
                    <p v-if="moreSiteAlerts" class="alert-panel__muted">and {{ moreSiteAlerts }} more in this list.</p>
                </section>
            </template>

            <template v-if="selected?.system && can.viewMonitoredSites" #footer>
                <SecondaryButton :href="route('monitored-sites.show', selected.system.id)">Open site</SecondaryButton>
            </template>
        </SidePanel>
    </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref, onMounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import SidePanel from '@/Components/SidePanel.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import OutageTicketActions from '@/Components/Resolv/OutageTicketActions.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import GroupByServerToggle from '@/Components/GroupByServerToggle.vue';
import { useGroupByServer } from '@/composables/useGroupByServer.js';
import { groupByDay } from '@/utils/groupByDay.js';

const { formatDateTime, formatDate, formatTime, formatRelative } = useDateTime();

const page = usePage();
const can = computed(() => page.props.auth?.user?.can ?? {});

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

// Alerts arrive newest first; one list per calendar day in the app timezone.
const days = computed(() => groupByDay(shownAlerts.value, (alert) => alert.created_at, formatDate));

// "Group by server": one list per server instead of per day, each still newest first.
const { grouped: groupedByServer, groupByServer } = useGroupByServer();
const sections = computed(() => (groupedByServer.value
    ? groupByServer(shownAlerts.value, (alert) => alert.system?.server).map((group) => ({
        key: group.key,
        label: group.server?.name ?? 'No server',
        items: group.items,
    }))
    : days.value));

// ── Alert panel ──────────────────────────────────────────────────────────────

// How many of the site's other alerts the panel lists before "and N more".
const SITE_ALERTS_SHOWN = 5;

const selected = ref(null);

const openAlert = (alert) => { selected.value = alert; };
const closeAlert = () => { selected.value = null; };

// The same site's other alerts in this list (any level), newest first.
const otherSiteAlerts = computed(() => (selected.value?.system_id
    ? props.alerts.filter((alert) => alert.system_id === selected.value.system_id && alert.id !== selected.value.id)
    : []));
const siteAlerts = computed(() => otherSiteAlerts.value.slice(0, SITE_ALERTS_SHOWN));
const moreSiteAlerts = computed(() => Math.max(0, otherSiteAlerts.value.length - SITE_ALERTS_SHOWN));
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

.alert-item + .alert-item {
    border-top: 1px solid var(--border-primary);
}

.alert-row {
    width: 100%;
    background: none;
    border: 0;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
    display: grid;
    grid-template-columns: 4rem 6.5rem minmax(0, 1fr);
    gap: 0.5rem 1rem;
    align-items: baseline;
    padding: 0.75rem 1rem;
}

.alert-row:hover,
.alert-row--selected {
    background: var(--surface-subtle);
}

.alert-row:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.alert-item:first-child .alert-row {
    border-radius: 10px 10px 0 0;
}

.alert-item:last-child .alert-row {
    border-radius: 0 0 10px 10px;
}

.alert-item:only-child .alert-row {
    border-radius: 10px;
}

.alert-panel__message {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.alert-panel__muted {
    margin: 0.5rem 0 0;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.alert-panel__link {
    color: var(--text-accent);
    text-decoration: none;
}

.alert-panel__link:hover {
    text-decoration: underline;
}

.alert-panel__others {
    margin: 0;
    padding: 0;
    list-style: none;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.alert-panel__others li + li {
    border-top: 1px solid var(--border-primary);
}

.alert-panel__other {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 0.125rem 0.75rem;
    width: 100%;
    padding: 0.625rem 0.75rem;
    background: none;
    border: 0;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.alert-panel__other:hover {
    background: var(--surface-subtle);
}

.alert-panel__other:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.alert-panel__other-message {
    grid-column: 1 / -1;
    color: var(--text-secondary);
    font-size: 0.8125rem;
    overflow-wrap: anywhere;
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