<template>
    <div id="system-health" class="system-health">
        <h3 class="table-title">System Health</h3>
        <div class="table-container">
            <table class="health-table">
                <thead>
                    <tr>
                        <th>Site / Source</th>
                        <th>Env. Type</th>
                        <th>Last Check</th>
                        <th>Uptime (30d)</th>
                        <th>Daily status</th>
                        <th style="text-align: center !important;">Incidents (24h)</th>
                        <th style="text-align: center !important;">Status</th>
                        <!-- <th>Notes</th> -->
                    </tr>
                </thead>
                <tbody>
                    <template v-for="group in groups" :key="group.key">
                    <tr v-if="grouped" class="group-row">
                        <th colspan="7" scope="colgroup">
                            <Link v-if="group.server" :href="route('servers.show', group.server.id)" class="group-row__name">{{ group.server.name }}</Link>
                            <span v-else class="group-row__name">No server</span>
                            <span class="group-row__meta">
                                {{ sitesOn(group) }} {{ sitesOn(group) === 1 ? 'site' : 'sites' }}<template v-if="downIn(group)"> · <span class="text-red-400">{{ downIn(group) }} down</span></template>
                            </span>
                        </th>
                    </tr>
                    <tr v-for="system in group.items" :key="system.id" :class="system.status === 'Down' ? 'bg-red-400/10 border border-red-400/20 text-red-400 hover:bg-red-400/20' : ''">
                        <td class="site-name">
                            <div class="flex items-center gap-2">
                                <div class="text-sm font-medium text-theme-primary">{{ system.name }}</div>
                                <Link :href="route('monitored-sites.dashboard', system.id)" class="dashboard-link" title="View Dashboard">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                </Link>
                            </div>
                            <a :href="system.url" target="_blank" rel="noopener noreferrer" class="text-sm text-muted hover:text-light transition-colors">
                                {{ system.url }}
                            </a>
                            <div v-if="system.isp" class="text-xs text-theme-secondary mt-1">Hosted with <strong>{{ system.isp.name }}</strong></div>
                        </td>
                        <td><span 
                                class="inline-flex px-2 py-1 text-xs font-medium rounded-full border cursor-help"
                                :class="getEnvBadgeColor(system.env_type)"
                                :title="system.env_type"
                            >{{ system.env_type ?? 'N/A' }}</span></td>
                        <td>{{ system.last_checked }}</td>
                        <td :title="system.is_beacon_only ? 'BeaconX-only site — uptime from confirmed beacon silences' : null">
                            {{ formatUptime(system.uptime_30d) }}
                            <div v-if="system.is_beacon_only" class="text-xs text-muted">{{ formatMissedBeacons(system.missed_beacons_30d) }}</div>
                        </td>
                        <td class="daily-status-cell">
                            <DailyStatusStrip :days="dailyStatus ? (dailyStatus[system.id] ?? []) : null" />
                        </td>
                        <td class="text-center">
                            <span 
                                class="inline-flex px-2 py-1 text-xs font-medium rounded-full border cursor-help"
                                :class="getErrorBadgeColor(system.status_logs_count_24h || 0)"
                                :title="getErrorMessage(system.status_logs_count_24h || 0) + ' in the last 24 hours'"
                            >
                                {{ system.status_logs_count_24h || 0 }}
                            </span>
                        </td>
                        <td class="text-center">
                            <div class="inline-flex flex-col items-center gap-1">
                                <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border" :class="getStatusColor(system.status)">{{ system.status.toUpperCase() }}</span>
                                <!-- Which signal holds it down, or that the agent hasn't reported yet. -->
                                <SignalBadges :down-sources="system.down_sources || []" :beacon-pending="system.beacon_pending" />
                                <!-- Cron jobs (beaconx-cron) that failed, were interrupted or are overdue. -->
                                <span v-if="cronLine(system)" class="text-xs font-medium text-amber-400" title="Cron jobs reported by beaconx-cron">
                                    <span aria-hidden="true">⏰</span> {{ cronLine(system).text }}
                                </span>
                            </div>
                        </td>
                        <!-- <td style="width:25% !important;">{{ system.notes }}</td> -->
                    </tr>
                    </template>
                    <tr v-if="!shown.length && systems.length" class="all-healthy-row">
                        <td colspan="7">All {{ systems.length }} {{ systems.length === 1 ? 'site is' : 'sites are' }} healthy.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <button
            v-if="healthyCount"
            type="button"
            class="fold-toggle"
            :aria-expanded="showHealthy"
            @click="showHealthy = !showHealthy"
        >
            {{ showHealthy ? 'Hide healthy sites' : `Show ${healthyCount} healthy ${healthyCount === 1 ? 'site' : 'sites'}` }}
        </button>
        <DailyStatusLegend />
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import SignalBadges from '@/Components/SignalBadges.vue';
import DailyStatusStrip from '@/Components/Dashboard/DailyStatusStrip.vue';
import DailyStatusLegend from '@/Components/Dashboard/DailyStatusLegend.vue';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';
import { groupByServer } from '@/composables/useGroupByServer.js';
import { useSystemHealth } from '@/composables/useSystemHealth.js';

const { formatUptime, formatMissedBeacons, getEnvBadgeColor } = useMonitoringFormatters();
const { cronLine } = useSystemHealth();

const props = defineProps({
    systems: {
        type: Array,
        default: () => []
    },
    // One block per server, each with its own heading row.
    grouped: {
        type: Boolean,
        default: false
    },
    // Daily status per system id for the chosen range; null while loading.
    dailyStatus: {
        type: Object,
        default: null
    }
});

// A site needs attention when it is down, its agent hasn't reported, a cron job
// has a problem or it had incidents in the last day; the rest are folded away
// until asked for, so the problems are the first rows.
const needsAttention = (system) => system.status === 'Down'
    || system.beacon_pending
    || !!cronLine(system)
    || (system.status_logs_count_24h || 0) > 0;

const healthyCount = computed(() => props.systems.filter((system) => !needsAttention(system)).length);

const SHOW_HEALTHY_KEY = 'watchtowerx.dashboard.showHealthy';
const showHealthy = ref(localStorage.getItem(SHOW_HEALTHY_KEY) === '1');
watch(showHealthy, (value) => localStorage.setItem(SHOW_HEALTHY_KEY, value ? '1' : '0'));

const shown = computed(() => (showHealthy.value ? props.systems : props.systems.filter(needsAttention)));

// Ungrouped, one block without a heading; each block keeps the page's order.
// Grouped and folded, a server whose sites are all healthy drops out.
const groups = computed(() => (props.grouped
    ? groupByServer(shown.value, (system) => system.server)
    : [{ key: 'all', server: null, items: shown.value }]));
// All the server's sites, folded or not.
const sitesOn = (group) => props.systems.filter((system) => (system.server?.id ?? null) === (group.server?.id ?? null)).length;
const downIn = (group) => group.items.filter((system) => system.status === 'Down').length;

const getStatusColor = (status) => {
    switch (status) {
        case 'Up':
            return 'text-green-400 bg-green-400/10 border-green-400/20';
        case 'Down':
            return 'text-red-400 bg-red-400/10 border-red-400/20';
        default:
            return 'text-gray-400 bg-gray-400/10 border-gray-400/20';
    }
};

const getErrorBadgeColor = (errorCount) => {
    if (errorCount === 0) {
        return 'bg-green-400/10 text-green-400 border-green-400/20';
    } else if (errorCount <= 5) {
        return 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20';
    } else {
        return 'bg-red-400/10 text-red-400 border-red-400/20';
    }
};

const getErrorMessage = (errorCount) => {
    if (errorCount === 0) return 'No errors';
    return errorCount === 1 ? '1 error' : `${errorCount} errors`;
};

</script>

<style scoped>
.all-healthy-row td {
    padding: 16px 12px;
    color: var(--status-success);
    font-size: 0.875rem;
    font-weight: 500;
}

.fold-toggle {
    margin: 10px 0 4px;
    padding: 0.375rem 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--btn-default-bg);
    color: var(--text-primary);
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 500;
    cursor: pointer;
}

.fold-toggle:hover {
    background: var(--bg-hover);
}

.group-row th {
    padding: 14px 12px 8px;
    text-align: left;
    background: var(--surface-subtle, transparent);
    border-top: 1px solid var(--border-primary);
}

.group-row__name {
    color: var(--text-primary);
    font-weight: 600;
    font-size: 0.875rem;
}

a.group-row__name:hover {
    text-decoration: underline;
}

.group-row__meta {
    margin-left: 0.75rem;
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 400;
}

.system-health {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    grid-column: 1 / -1;
    /* A grid item grows to fit its content by default; this lets the table
       scroll inside .table-container instead of widening the page on phones. */
    min-width: 0;
    border: 1px solid var(--border-primary);
}

.table-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: var(--text-primary);
    font-weight: 500;
}

.table-container {
    overflow: auto;
}

.health-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.health-table thead th {
    text-align: left;
    padding: 10px 8px;
    color: var(--text-secondary);
    font-weight: 600;
    font-size: 12px;
    border-bottom: 1px solid var(--border-primary);
}

.health-table tbody td {
    padding: 10px 8px;
    border-top: 1px solid var(--border-secondary);
    color: var(--text-primary);
}

.health-table tbody tr:hover {
    background: var(--bg-hover);
}

.daily-status-cell {
    width: 16rem;
    min-width: 10rem;
}

.site-name {
    font-weight: 500;
    color: var(--text-accent) !important;
}

.status-up {
    color: var(--status-success) !important;
    font-weight: 700;
}

.status-down {
    color: var(--status-error) !important;
    font-weight: 700;
}

/* Custom scrollbar for table container */
.table-container::-webkit-scrollbar {
    height: 6px;
}

.table-container::-webkit-scrollbar-track {
    background: var(--border-secondary);
    border-radius: 3px;
}

.table-container::-webkit-scrollbar-thumb {
    background: var(--text-accent);
    border-radius: 3px;
}

.table-container::-webkit-scrollbar-thumb:hover {
    background: var(--text-accent);
}

.dashboard-link {
    display: inline-flex;
    color: var(--text-accent);
    opacity: 0.7;
    transition: opacity 0.2s ease;
}

.dashboard-link:hover {
    opacity: 1;
}

@media (max-width: 768px) {
    .system-health {
        padding: 12px;
        border-radius: 8px;
    }
    
    .table-title {
        font-size: 13px;
        margin-bottom: 12px;
    }
    
    .health-table {
        font-size: 12px;
        min-width: 600px; /* Ensure horizontal scrolling */
    }
    
    .health-table thead th,
    .health-table tbody td {
        padding: 8px 6px;
        white-space: nowrap;
    }
    
    .health-table thead th:first-child,
    .health-table tbody td:first-child {
        position: sticky;
        left: 0;
        background: var(--bg-card);
        z-index: 1;
        min-width: 120px;
    }
    
    .health-table thead th:first-child {
        background: var(--bg-card);
        border-bottom: 1px solid var(--border-primary);
    }
    
    .table-container {
        border-radius: 6px;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
}

@media (max-width: 480px) {
    .system-health {
        padding: 8px;
        margin: 0 -4px;
    }
    
    .table-title {
        font-size: 12px;
        margin-bottom: 8px;
        padding: 0 4px;
    }
    
    .health-table {
        font-size: 11px;
        min-width: 550px;
    }
    
    .health-table thead th,
    .health-table tbody td {
        padding: 6px 4px;
    }
    
    .health-table thead th:first-child,
    .health-table tbody td:first-child {
        min-width: 100px;
        padding-right: 8px;
    }
    
    .health-table thead th {
        font-size: 11px;
    }
}
</style>