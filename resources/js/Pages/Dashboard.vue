<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import SignalBadges from '@/Components/SignalBadges.vue';
import SummaryCards from '@/Components/Dashboard/SummaryCards.vue';
import Chart from '@/Components/Dashboard/Chart.vue';
import HorizontalChart from '@/Components/Dashboard/HorizontalChart.vue';
import SystemHealth from '@/Components/Dashboard/SystemHealth.vue';
import AlsoWaiting from '@/Components/Dashboard/AlsoWaiting.vue';
import RecentEvents from '@/Components/Dashboard/RecentEvents.vue';
import Dropdown from '@/Components/Dropdown.vue';
import { VueDatePicker } from '@vuepic/vue-datepicker';
import '@vuepic/vue-datepicker/dist/main.css';
import { ref, onMounted, onUnmounted, computed, watch } from 'vue';
import { useChartTheme } from '@/composables/useChartTheme.js';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';
import { useDateTime } from '@/composables/useDateTime.js';
import { useDownDuration } from '@/composables/useDownDuration.js';
import { useOutageAcknowledge } from '@/composables/useOutageAcknowledge.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import GroupByServerToggle from '@/Components/GroupByServerToggle.vue';
import { useGroupByServer } from '@/composables/useGroupByServer.js';

const { formatDate: formatDay, formatDateTime, formatTime } = useDateTime();

const { formatUptime } = useMonitoringFormatters();

const props = defineProps({
    systems: Array,
    uptimeChartData: Object,
    errorsPerIspChartData: Object,
    // { [systemId]: [{ date, state, uptime }] }; arrives with the charts.
    dailyStatus: Object,
    // Latest alerts; null for people who may not see alerts.
    recentAlerts: Array,
    // { [systemId]: count } of vulnerable packages; arrives with the charts.
    vulnerablePackages: Object,
    // Servers with security updates or a reboot waiting; arrives with the charts.
    osUpdates: Array,
    summary: Object,
    dateRange: Object
});

const { primaryColors, statusColors, textColors, gridColors } = useChartTheme();

// Name the range the average was actually computed for (the server may cap a
// long range), instead of a fixed "30d".
const MS_PER_DAY = 24 * 60 * 60 * 1000;
const uptimeRangeLabel = computed(() => {
    const start = props.dateRange?.start_date;
    const end = props.dateRange?.end_date;
    if (!start || !end) return 'Uptime (avg)';

    const days = Math.round((new Date(`${end}T00:00:00`) - new Date(`${start}T00:00:00`)) / MS_PER_DAY);

    return days === 0 ? 'Uptime (today)' : `Uptime (${days}d avg)`;
});
// Summary data for dashboard cards
const summaryData = computed(() => {
    const trend = props.summary?.email_trend || 'same';
    const difference = props.summary?.email_difference || 0;
    const yesterdayEmails = props.summary?.yesterday_emails || 0;
    const todayEmails = props.summary?.total_emails || 0;
    
    let emailsDelta = 'Same as yesterday';
    
    if (yesterdayEmails === 0 && todayEmails > 0) {
        emailsDelta = 'New activity today';
    } else if (yesterdayEmails === 0) {
        emailsDelta = 'No data yesterday';
    } else if (trend === 'up') {
        emailsDelta = `${difference.toLocaleString()} more than yesterday`;
    } else if (trend === 'down') {
        emailsDelta = `${difference.toLocaleString()} less than yesterday`;
    }
    
    const paused = props.summary?.paused_systems || 0;

    return {
        downNow: props.summary?.down_now || 0,
        sitesCount: props.summary?.total_systems || 0,
        sitesCountDelta: `${props.summary?.online_systems || 0}/${props.summary?.total_active_systems || 0} online`
            + (paused > 0 ? ` · ${paused} paused` : ''),
        emailsToday: todayEmails.toLocaleString(),
        emailsDelta: emailsDelta,
        uptimeLabel: uptimeRangeLabel.value,
        uptimeAvg: formatUptime(props.summary?.average_uptime),
        uptimeDelta: getUptimeStatus(props.summary?.average_uptime),
        currentUptime: formatUptime(props.summary?.current_uptime),
        currentUptimeDelta: getUptimeStatus(props.summary?.current_uptime),
        errors24h: props.summary?.errors_last_24h || 0,
        cronNeedingAttention: props.summary?.cron_jobs_needing_attention || 0,
        cronTotal: props.summary?.cron_jobs_total || 0,
        criticalAlerts: 0
    };
});

// The figures that lead somewhere: the down sites (this environment), and the
// System Health rows that name the cron problems.
const summaryLinks = computed(() => ({
    downNow: route('monitored-sites.index', { status: 'down', env: env.value }),
    cron: '#system-health',
}));

const systemsHealth = ref(props.systems || []);
const downSystems = computed(() => systemsHealth.value.filter((system) => system.status === 'Down'));

// "for 18 min" / "for 2 h 5 min" / "since 25 Nov" for the down banner.
const { downFor } = useDownDuration();
// "I'm on it" from the down banner.
const { canAcknowledge, acknowledging, acknowledge } = useOutageAcknowledge();

const monitoredSiteSearch = ref('');

const filteredSystemsHealth = computed(() => {
    const query = monitoredSiteSearch.value.trim().toLowerCase();

    const filtered = systemsHealth.value.filter((system) => {
        const systemName = String(system?.name || '').toLowerCase();
        const systemId = String(system?.id || '');
        return !query || systemName.includes(query) || systemId.includes(query);
    });

    return filtered.sort((a, b) => {
        const aName = String(a?.name || '');
        const bName = String(b?.name || '');
        return aName.localeCompare(bName, undefined, { sensitivity: 'base', numeric: true });
    });
});

const errorsChartData = ref({
    labels: [],
    datasets: [{
        label: 'Errors',
        data: [],
        barThickness: 18
    }]
});

const emailsChartData = ref({
    labels: [],
    datasets: [{
        label: 'Emails/hr',
        data: [],
        tension: 0.3,
        pointRadius: 1
    }]
});

const lastUpdated = ref('');
const refreshFailed = ref(false);
const refreshInterval = ref(null);
const chartKey = ref(0);

// Helper to get default start date as string
const getDefaultStartDate = () => {
    const date = new Date(Date.now() - 30 * 24 * 60 * 60 * 1000);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

// Helper to get default end date as string
const getDefaultEndDate = () => {
    const date = new Date();
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

// The environment every figure on the page is for; the server filters, so a change reloads.
const { env } = useEnvironmentFilter({ onChange: () => refreshData() });
const { grouped: groupedByServer } = useGroupByServer();

// Date range for filtering - use strings in yyyy-MM-dd format
const startDate = ref(props.dateRange?.start_date || getDefaultStartDate());
const endDate = ref(props.dateRange?.end_date || getDefaultEndDate());

// One-click ranges, ending today. Same convention as the 30-day default:
// "7 days" starts 7 days ago.
const RANGE_PRESETS = [
    { label: 'Today', days: 0 },
    { label: '7 days', days: 7 },
    { label: '30 days', days: 30 },
];

const daysAgo = (days) => {
    const date = new Date();
    date.setDate(date.getDate() - days);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

const isActivePreset = (days) => startDate.value === daysAgo(days) && endDate.value === daysAgo(0);

const applyPreset = (days) => {
    startDate.value = daysAgo(days);
    endDate.value = daysAgo(0);
    refreshData();
};

// Format function for datepicker to display only date
const formatDate = (date) => {
    if (!date) return '';
    // If it's already a string in yyyy-MM-dd format, return it
    if (typeof date === 'string') {
        return date;
    }
    // If it's a Date object, format it
    if (date instanceof Date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }
    return String(date);
};

// Force chart re-render when data changes
watch(() => props.uptimeChartData, () => {
    chartKey.value++;
}, { deep: true });

// Force chart re-render when errors per ISP data changes
watch(() => props.errorsPerIspChartData, () => {
    chartKey.value++;
}, { deep: true });

// Helper function for uptime status
// Null means nothing was observed: unknown, not 0%.
const getUptimeStatus = (uptime) => {
    if (uptime === null || uptime === undefined) return 'No data';
    if (uptime >= 99.5) return 'Excellent';
    if (uptime >= 98) return 'Very Good';
    if (uptime >= 95) return 'Good';
    if (uptime >= 90) return 'Fair';
    return 'Needs attention';
};

// Live data (systems, summary) refreshes every 30 s; the charts are the
// slowest to build and change slowly, so the auto-refresh includes them only
// every CHART_REFRESH_EVERY ticks (5 minutes).
const LIVE_PROPS = ['systems', 'summary', 'dateRange', 'recentAlerts'];
const CHART_PROPS = ['uptimeChartData', 'errorsPerIspChartData', 'dailyStatus'];
const CHART_REFRESH_EVERY = 10;
let refreshTicks = 0;

// Auto-refresh function
const refreshData = (includeCharts = true) => {
    // Use string values directly
    const startDateValue = startDate.value || getDefaultStartDate();
    const endDateValue = endDate.value || getDefaultEndDate();

    router.reload({
        data: {
            start_date: startDateValue,
            end_date: endDateValue,
            env: env.value,
        },
        only: includeCharts ? [...LIVE_PROPS, ...CHART_PROPS] : LIVE_PROPS,
        preserveState: true,
        preserveScroll: true,
        // "Last Updated" is when the data was last fetched, so it only moves on
        // success. A failed refresh keeps the old data and says so; returning
        // false stops Inertia's error modal popping up over a background refresh.
        onSuccess: () => {
            refreshFailed.value = false;
            updateTimestamp();
        },
        onHttpException: () => {
            refreshFailed.value = true;
            return false;
        },
        onNetworkError: () => {
            refreshFailed.value = true;
            return false;
        },
    });
};

// Computed property for safe chart data
const safeUptimeChartData = computed(() => {
    const primaryFill = primaryColors.value.fill;
    const primaryBorder = primaryColors.value.border;
    const primaryPoint = primaryColors.value.point;
    
    if (!props.uptimeChartData) {
        return {
            labels: [],
            datasets: [{
                label: 'Uptime %',
                data: [],
                fill: true,
                tension: 0.3,
                pointRadius: 2,
                backgroundColor: primaryFill,
                borderColor: primaryBorder,
                pointBackgroundColor: primaryPoint,
            }]
        };
    }
    
    // Return a clean copy to avoid proxy issues
    return {
        labels: [...(props.uptimeChartData.labels || [])],
        datasets: props.uptimeChartData.datasets?.map(dataset => ({
            label: dataset.label || 'Uptime %',
            data: [...(dataset.data || [])],
            fill: true,
            tension: dataset.tension !== undefined ? dataset.tension : 0.3,
            pointRadius: dataset.pointRadius !== undefined ? dataset.pointRadius : 2,
            backgroundColor: primaryFill,
            borderColor: primaryBorder,
            pointBackgroundColor: primaryPoint,
        })) || [{
            label: 'Uptime %',
            data: [],
            fill: true,
            tension: 0.3,
            pointRadius: 2,
            backgroundColor: primaryFill,
            borderColor: primaryBorder,
            pointBackgroundColor: primaryPoint,
        }]
    };
});

// Computed property for safe errors per ISP chart data
const errorsPerIspChartData = computed(() => {
    const errorFill = statusColors.value?.error?.fill || 'rgba(255, 123, 123, 0.8)';
    const errorBorder = statusColors.value?.error?.border || 'rgba(255, 123, 123, 1)';
    
    if (!props.errorsPerIspChartData) {
        return {
            labels: [],
            datasets: [{
                label: 'Errors',
                data: [],
                backgroundColor: errorFill,
                borderColor: errorBorder,
                borderWidth: 1,
                borderRadius: 4,
            }]
        };
    }

    // Return a clean copy to avoid proxy issues
    const result = {
        labels: [...(props.errorsPerIspChartData.labels || [])],
        datasets: props.errorsPerIspChartData.datasets?.map(dataset => ({
            label: dataset.label || 'Errors',
            data: [...(dataset.data || [])],
            backgroundColor: dataset.backgroundColor || errorFill,
            borderColor: dataset.borderColor || errorBorder,
            borderWidth: dataset.borderWidth !== undefined ? dataset.borderWidth : 1,
            borderRadius: dataset.borderRadius !== undefined ? dataset.borderRadius : 4,
        })) || [{
            label: 'Errors',
            data: [],
            backgroundColor: errorFill,
            borderColor: errorBorder,
            borderWidth: 1,
            borderRadius: 4,
        }]
    };
    return result;
});

// Responsive chart dimensions
const chartDimensions = computed(() => {
    if (typeof window === 'undefined') return { uptimeHeight: 200, chartHeight: 180 };
    
    const width = window.innerWidth;
    if (width <= 480) {
        return { 
            uptimeHeight: 150, 
            chartHeight: 160 
        };
    } else if (width <= 768) {
        return { 
            uptimeHeight: 180, 
            chartHeight: 170 
        };
    } else if (width <= 1000) {
        return { 
            uptimeHeight: 200, 
            chartHeight: 180 
        };
    }
    return { 
        uptimeHeight: 220, 
        chartHeight: 180 
    };
});

// Computed property for dynamic chart titles based on date range
const uptimeChartTitle = computed(() => {
    if (!startDate.value || !endDate.value) return 'Monitored Sites Uptime %';
    
    // Parse string dates to Date objects
    const start = new Date(startDate.value + 'T00:00:00');
    const end = new Date(endDate.value + 'T00:00:00');
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays === 30) {
        return 'Monitored Sites Uptime % (last 30 days)';
    } else {
        const startStr = formatDay(startDate.value);
        const endStr = formatDay(endDate.value);
        return `Monitored Sites Uptime % (${startStr} - ${endStr})`;
    }
});

const errorsChartTitle = computed(() => {
    if (!startDate.value || !endDate.value) return 'Incidents per ISP';
    
    // Parse string dates to Date objects
    const start = new Date(startDate.value + 'T00:00:00');
    const end = new Date(endDate.value + 'T00:00:00');
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

    if (diffDays === 30) {
        return 'Incidents per ISP (last 30 days)';
    } else {
        const startStr = formatDay(startDate.value);
        const endStr = formatDay(endDate.value);
        return `Incidents per ISP (${startStr} - ${endStr})`;
    }
});

onMounted(() => {
    // Generate sample data
    // generateSampleData();
    // The page props were fetched just now.
    updateTimestamp();

    // Auto-refresh data every 30 seconds, but not while the tab is in the background:
    // each refresh recomputes the dashboard on the server.
    refreshInterval.value = setInterval(() => {
        refreshTicks++;
        if (!document.hidden) refreshData(refreshTicks % CHART_REFRESH_EVERY === 0);
    }, 30000);
});

// Watch for changes in props and update reactive data
watch(() => props.systems, (newSystems) => {
    if (newSystems) {
        systemsHealth.value = newSystems;
    }
});

onUnmounted(() => {
    // Clear the timer; in an SPA it would otherwise keep running after navigation.
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
    }
});

function updateTimestamp() {
    lastUpdated.value = formatDateTime(new Date(), { seconds: true });
}

// Handle date change (for both start and end dates)
const handleDateChange = () => {
    // If dates are cleared (null), reset to default strings
    if (!startDate.value) {
        startDate.value = getDefaultStartDate();
    }
    if (!endDate.value) {
        endDate.value = getDefaultEndDate();
    }
    refreshData();
};

// Handle monitored site selection from dropdown
const selectMonitoredSite = (systemId) => {
    monitoredSiteSearch.value = '';

    if (systemId === 'all') {
        router.visit(route('dashboard'));
    } else if (systemId) {
        router.visit(route('monitored-sites.dashboard', systemId));
    }
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Dashboard</h1>
                    <div class="dashboard-subtitle">Overview of websites, email processing and notifications</div>
                </div>
                <div class="dashboard-header__side">
                    <EnvironmentFilter v-model="env" id="dashboard-environment" />
                    <GroupByServerToggle />
                    <div v-if="refreshFailed" class="dashboard-meta dashboard-meta--stale" role="status">
                        Refresh failed, showing data from {{ lastUpdated }}
                    </div>
                    <div v-else class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
                </div>
            </div>
        </template>

        <div class="dashboard-content">
            <div class="dashboard-grid">
                <!-- Down sites: what needs attention, before anything else -->
                <section v-if="downSystems.length" class="down-banner" aria-label="Sites that are down">
                    <div class="down-banner__title">
                        <span class="down-banner__pill">Down</span>
                        <!-- The same environment as this page. -->
                        <Link :href="route('monitored-sites.index', { status: 'down', env })" class="down-banner__count">
                            {{ downSystems.length }} {{ downSystems.length === 1 ? 'site is' : 'sites are' }} down
                        </Link>
                    </div>
                    <ul class="down-banner__list">
                        <li v-for="system in downSystems" :key="system.id" class="down-banner__item">
                            <span class="down-banner__name">{{ system.name }}</span>
                            <span v-if="system.last_downtime_at" class="down-banner__since" :title="`Down since ${formatDateTime(system.last_downtime_at)}`">{{ downFor(system.last_downtime_at) }}</span>
                            <SignalBadges :down-sources="system.down_sources || []" :beacon-pending="system.beacon_pending" />
                            <span v-if="system.outage_acknowledged" class="down-banner__acked">
                                Acknowledged{{ system.outage_acknowledged_by_name ? ` by ${system.outage_acknowledged_by_name}` : '' }} · {{ formatTime(system.outage_acknowledged_at) }}
                            </span>
                            <button
                                v-else-if="canAcknowledge"
                                type="button"
                                class="down-banner__ack"
                                :disabled="acknowledging.has(system.id)"
                                @click="acknowledge(system)"
                            >
                                {{ acknowledging.has(system.id) ? 'Acknowledging…' : 'Acknowledge' }}<span class="sr-only">{{ ` ${system.name}` }}</span>
                            </button>
                            <Link :href="route('monitored-sites.dashboard', system.id)" class="down-banner__open">
                                Open site<span class="sr-only">{{ ` ${system.name}` }}</span>
                            </Link>
                        </li>
                    </ul>
                </section>

                <!-- Cron problems and vulnerable packages, whether or not anything is down -->
                <AlsoWaiting :systems="systemsHealth" :vulnerable-packages="props.vulnerablePackages ?? null" :os-updates="props.osUpdates ?? null" />

                <!-- Summary Cards -->
                <div class="summary-section">
                    <!-- Filters Section -->
                    <div class="dashboard-filters">
                        <div class="date-pickers">
                            <div class="range-presets" role="group" aria-label="Quick date ranges">
                                <button
                                    v-for="preset in RANGE_PRESETS"
                                    :key="preset.days"
                                    type="button"
                                    class="range-preset"
                                    :class="{ 'range-preset--active': isActivePreset(preset.days) }"
                                    :aria-pressed="isActivePreset(preset.days)"
                                    @click="applyPreset(preset.days)"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                            <div class="date-picker-group">
                                <label class="date-picker-label" for="date-range-from">From</label>
                                <VueDatePicker
                                    v-model="startDate"
                                    :time-config="{ enableTimePicker: false }"
                                    model-type="yyyy-MM-dd"
                                    :formats="{ input: 'yyyy-MM-dd' }"
                                    placeholder="yyyy-MM-dd"
                                    :teleport="true"
                                    :input-attrs="{ clearable: true, id: 'date-range-from' }"
                                    auto-apply
                                    @update:model-value="handleDateChange"
                                    class="date-picker"
                                >
                                    <template #action-row></template>
                                </VueDatePicker>
                            </div>
                            <div class="date-picker-group">
                                <label class="date-picker-label" for="date-range-to">To</label>
                                <VueDatePicker
                                    v-model="endDate"
                                    :time-config="{ enableTimePicker: false }"
                                    model-type="yyyy-MM-dd"
                                    :formats="{ input: 'yyyy-MM-dd' }"
                                    placeholder="yyyy-MM-dd"
                                    :teleport="true"
                                    :input-attrs="{ clearable: true, id: 'date-range-to' }"
                                    auto-apply
                                    @update:model-value="handleDateChange"
                                    class="date-picker"
                                >
                                    <template #action-row></template>
                                </VueDatePicker>
                            </div>
                        </div>
                        <Dropdown align="right" width="64">
                            <template #trigger>
                                <button class="dropdown-trigger">
                                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                    </svg>
                                    View Site Dashboard
                                    <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                            </template>
                            <template #content="{ close }">
                                <div class="dropdown-search-wrap" @click.stop>
                                    <input
                                        v-model="monitoredSiteSearch"
                                        type="text"
                                        class="dropdown-search-input"
                                        placeholder="Search sites..."
                                    >
                                </div>

                                <div class="dropdown-list" @click.stop>
                                    <button type="button" class="dropdown-item dropdown-item-button" @click="selectMonitoredSite('all'); close()">
                                        <div class="flex items-center justify-between">
                                            <span class="dropdown-item-label font-semibold">All Sites</span>
                                            <span class="status-dot all" aria-hidden="true"></span>
                                        </div>
                                    </button>

                                    <button
                                        v-for="system in filteredSystemsHealth"
                                        :key="system.id"
                                        type="button"
                                        class="dropdown-item dropdown-item-button"
                                        @click="selectMonitoredSite(system.id); close()"
                                    >
                                        <div class="flex items-center justify-between">
                                            <span class="dropdown-item-label">{{ system.name }}</span>
                                            <span
                                                :class="system.is_online ? 'status-dot up' : 'status-dot down'"
                                                role="img"
                                                :aria-label="system.is_online ? 'Up' : 'Down'"
                                                :title="system.is_online ? 'Up' : 'Down'"
                                            ></span>
                                        </div>
                                    </button>

                                    <div v-if="filteredSystemsHealth.length === 0" class="dropdown-empty">
                                        No matching sites found.
                                    </div>
                                </div>
                            </template>
                        </Dropdown>
                    </div>
                    <SummaryCards :data="summaryData" :links="summaryLinks" />
                </div>

                <!-- System Health Table: current status before history -->
                <SystemHealth :systems="systemsHealth" :daily-status="props.dailyStatus ?? null" :grouped="groupedByServer" />

                <!-- Charts Section -->
                <section class="charts-section">
                    <div class="chart-row">
                        <Chart 
                            :key="chartKey"
                            chart-id="uptimeChart"
                            :title="uptimeChartTitle"
                            :loading="!props.uptimeChartData"
                            tooltip="This chart shows daily uptime across active sites using coverage-aware calculations. For each site/day, uptime is calculated from known status windows only. If no prior status exists before a day, unknown time before the first check is excluded (shown as no data). Daily platform values are then coverage-weighted so newly added or low-history sites do not skew results."
                            type="line"
                            :data="safeUptimeChartData"
                            :height="chartDimensions.uptimeHeight"
                            :options="{ 
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        display: false
                                    },
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                if (context.parsed.y === null || context.parsed.y === undefined) {
                                                    return 'Uptime: No data';
                                                }
                                                return 'Uptime: ' + context.parsed.y.toFixed(2) + '%';
                                            }
                                        }
                                    }
                                },
                                scales: { 
                                    y: { 
                                        beginAtZero: false,
                                        min: props.uptimeChartData?.minUptime || 0,
                                        max: props.uptimeChartData?.maxUptime || 100,
                                        ticks: {
                                            callback: function(value) {
                                                return value.toFixed(1) + '%';
                                            },
                                            color: textColors.value?.secondary || '#9aa4b2'
                                        },
                                        grid: {
                                            color: gridColors.value?.grid || 'rgba(255, 255, 255, 0.1)'
                                        }
                                    },
                                    x: {
                                        ticks: {
                                            color: textColors.value?.secondary || '#9aa4b2',
                                            maxTicksLimit: 8
                                        },
                                        grid: {
                                            color: gridColors.value?.grid || 'rgba(255, 255, 255, 0.1)'
                                        }
                                    }
                                } 
                            }"
                        />

                        <HorizontalChart
                            :key="chartKey"
                            chart-id="errorsPerIspChart"
                            :title="errorsChartTitle"
                            :loading="!props.errorsPerIspChartData"
                            :data="errorsPerIspChartData"
                            :height="chartDimensions.uptimeHeight"
                            :options="{
                                plugins: {
                                    legend: {
                                        display: false
                                    },
                                    tooltip: {
                                        callbacks: {
                                            label: function(context) {
                                                return context.dataset.label + ': ' + context.parsed.x + ' errors';
                                            }
                                        }
                                    }
                                },
                                scales: {
                                    x: {
                                        ticks: {
                                            callback: function(value) {
                                                return value + ' errors';
                                            }
                                        }
                                    }
                                }
                            }"
                        />
                    </div>
                </section>

                <RecentEvents v-if="props.recentAlerts" :alerts="props.recentAlerts" />
            </div>
        </div>
    </AuthenticatedLayout>
</template><style scoped>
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

.dropdown-trigger {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    background: var(--bg-card);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 8px;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
}

.dropdown-trigger:hover {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.22);
}

.dropdown-item {
    padding: 10px 16px;
    cursor: pointer;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    transition: background-color 0.15s ease;
}

.dropdown-item:hover {
    background: rgba(255, 255, 255, 0.055);
}

.dropdown-item:last-child {
    border-bottom: none;
}

.dropdown-item-button {
    width: 100%;
    background: transparent;
    color: inherit;
    text-align: left;
    border-left: none;
    border-right: none;
    border-top: none;
}

.dropdown-search-wrap {
    padding: 10px 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    background: var(--bg-card);
}

.dropdown-search-input {
    width: 100%;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(255, 255, 255, 0.04);
    color: var(--text-primary);
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 0.8125rem;
}

.dropdown-search-input::placeholder {
    color: var(--text-secondary);
    opacity: 0.7;
}

.dropdown-search-input:focus {
    outline: none;
    border-color: color-mix(in srgb, var(--text-accent) 55%, transparent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 20%, transparent);
}

.dropdown-list {
    max-height: min(50vh, 22rem);
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--status-success) rgba(255,255,255,0.05);
}

.dropdown-list::-webkit-scrollbar {
    width: 4px;
}

.dropdown-list::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.04);
    border-radius: 2px;
}

.dropdown-list::-webkit-scrollbar-thumb {
    background: var(--status-success);
    border-radius: 2px;
}

.dropdown-list::-webkit-scrollbar-thumb:hover {
    background: var(--text-accent);
}

.dropdown-empty {
    padding: 12px 16px;
    color: var(--text-secondary);
    font-size: 0.8125rem;
    text-align: center;
}

.dropdown-item-label {
    font-size: 0.875rem;
    color: var(--text-primary);
    line-height: 1.4;
}

.dashboard-header__side {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1rem;
}

.dashboard-meta {
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.dashboard-meta--stale {
    color: var(--status-warning);
    font-weight: 600;
}

.date-pickers {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: flex-end;
}

.range-presets {
    display: inline-flex;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    overflow: hidden;
}

.range-preset {
    padding: 6px 12px;
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.8125rem;
    font-weight: 500;
    white-space: nowrap;
    transition: background 0.15s ease, color 0.15s ease;
}

.range-preset + .range-preset {
    border-left: 1px solid var(--border-primary);
}

.range-preset:hover {
    color: var(--text-primary);
    background: var(--bg-hover);
}

.range-preset--active {
    color: var(--text-primary);
    background: var(--bg-hover);
    font-weight: 600;
}

.date-picker-group {
    display: flex;
    flex-direction: row;
    align-items: center;
    gap: 0.5rem;
}

.date-picker-label {
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.date-picker {
    background: var(--bg-card);
    border: none;
    border-radius: var(--radius-sm);
    color: var(--text-primary);
    font-size: var(--text-xs);
    padding: 0;
    width: min(205px, 100%);
    height: 36px;
}

.date-picker:focus {
    outline: none;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 50%, transparent);
}

/* Hide time picker icon in VueDatePicker */
.date-picker :deep(.dp--action-buttons),
.date-picker :deep(.dp--time-input),
.date-picker :deep(.dp--time-display),
.date-picker :deep(.dp--action-button) {
    display: none !important;
}

/* Custom input styling */
.date-picker :deep(.dp-custom-input) {
    width: 100%;
    background: transparent;
    border: none;
    color: var(--text-primary);
    font-size: 0.75rem;
    padding: 8px 12px;
    outline: none;
    cursor: pointer;
}

.dashboard-content {
    max-width: 1600px;
    margin: 0 auto;
    padding: 20px;
    background: transparent;
    width: 100%;
    overflow-x: hidden;
}

.dashboard-filters {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    /* margin-bottom: 1.5rem; */
    padding: 0rem 0rem 1rem;
    background: var(--bg-card);
    /* border-radius: 8px;
    border: 1px solid var(--border-primary); */
    flex-wrap: wrap;
}

.dashboard-separator {
    border: none;
    height: 1px;
    background: rgba(255, 255, 255, 0.1);
    margin: 1rem 0 2rem 0;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 16px;
}

.down-banner {
    grid-column: span 12;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 20px;
    padding: 14px 18px;
    border: 1px solid color-mix(in srgb, var(--status-error) 45%, transparent);
    border-radius: 12px;
    background: color-mix(in srgb, var(--status-error) 12%, var(--bg-solid));
}

.down-banner__title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
    color: var(--text-primary);
}

/* White on the darker danger shade is >= 4.8:1 in every theme. */
.down-banner__pill {
    padding: 2px 10px;
    border-radius: 999px;
    background: var(--btn-danger-hover);
    color: #ffffff;
    font-size: 0.75rem;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.down-banner__list {
    display: flex;
    flex: 1 1 360px;
    flex-wrap: wrap;
    gap: 8px 24px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.down-banner__item {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}

.down-banner__name {
    color: var(--text-primary);
    font-weight: 600;
}

.down-banner__count {
    color: var(--text-primary);
    text-decoration: underline;
    text-decoration-thickness: 1px;
    text-underline-offset: 3px;
}

.down-banner__count:hover {
    text-decoration-thickness: 2px;
}

.down-banner__since {
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.down-banner__acked {
    color: var(--text-secondary);
    font-size: 0.8125rem;
    font-style: italic;
}

/* Primary action of the bar: solid, so it reads before Open site. */
.down-banner__ack {
    display: inline-flex;
    align-items: center;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 0;
    border-radius: 8px;
    background: var(--btn-danger-hover);
    color: #ffffff;
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 600;
}

.down-banner__ack:disabled {
    opacity: 0.7;
    cursor: wait;
}

.down-banner__ack:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.down-banner__open {
    display: inline-flex;
    align-items: center;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border-radius: 8px;
    border: 1px solid var(--status-error);
    color: var(--text-primary);
    font-size: 0.8125rem;
    font-weight: 600;
    text-decoration: none;
}

.down-banner__open:hover {
    background: color-mix(in srgb, var(--status-error) 18%, transparent);
}

.down-banner__open:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.summary-section {
    grid-column: span 12;
    background: var(--bg-card);
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    overflow-x: auto;
    border: 1px solid var(--border-primary);
}

.charts-section {
    grid-column: span 12;
    display: grid;
    grid-template-rows: auto auto;
    gap: 12px;
    align-content: start;
}

.chart-container {
    width: 100%;
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    border: 1px solid var(--border-primary);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
}

.chart-row {
    display: grid;
    grid-template-columns: 3fr 1fr;
    gap: 12px;
}

/* Status styling for monitored sites */
.status-up {
    color: var(--status-success) !important;
    font-weight: 700;
}

.status-down {
    color: var(--status-error) !important;
    font-weight: 700;
}

/* Status badges and indicators */
.status-badge {
    padding: 4px 8px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-badge.up {
    background: color-mix(in srgb, var(--text-accent) 15%, transparent);
    color: var(--status-success);
    border: 1px solid color-mix(in srgb, var(--text-accent) 30%, transparent);
}

.status-badge.down {
    background: rgba(255, 123, 123, 0.15);
    color: var(--status-error);
    border: 1px solid rgba(255, 123, 123, 0.3);
}

/* Status dots/indicators */
.status-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
    flex-shrink: 0;
}

.status-dot.up {
    background: var(--status-success);
    box-shadow: 0 0 7px color-mix(in srgb, var(--text-accent) 50%, transparent);
}

.status-dot.down {
    background: var(--status-error);
    box-shadow: 0 0 7px rgba(255, 123, 123, 0.5);
}

.status-dot.all {
    background: transparent;
    border: 2px solid rgba(255, 255, 255, 0.3);
}

/* Responsive design */
@media (max-width: 1200px) {
    .charts-section {
        grid-column: span 12;
        grid-template-rows: auto auto;
        align-content: start;
    }
}

@media (max-width: 1000px) {
    .chart-row {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    
    .large-chart {
        grid-column: auto;
        width: 100%;
    }
}

@media (max-width: 768px) {
    .dashboard-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
        padding: 0 8px;
    }
    
    .dashboard-filters {
        flex-direction: column;
        align-items: stretch;
        gap: 1rem;
        padding: 0.75rem;
        margin-bottom: 1rem;
    }
    
    .date-pickers {
        flex-direction: column;
        width: 100%;
        gap: 0.75rem;
        align-items: stretch;
    }
    
    .date-picker-label {
        min-width: 40px;
        margin-bottom: 0;
    }
    
    .date-picker {
        flex: 1;
        width: auto;
    }
    
    .dropdown-trigger {
        padding: 6px 10px;
        font-size: 0.8125rem;
        width: 100%;
        justify-content: center;
    }
    
    .dashboard-title {
        font-size: 1.125rem;
    }
    
    .dashboard-subtitle {
        font-size: 0.8125rem;
        line-height: 1.4;
    }
    
    .dashboard-meta {
        font-size: 0.75rem;
        margin-top: 0.25rem;
    }
    
    .dashboard-content {
        padding: 8px;
        margin: 8px auto;
        max-width: 100%;
        overflow-x: hidden;
    }
    
    .dashboard-separator {
        margin: 0.5rem 0 1rem 0;
    }
    
    .dashboard-grid {
        gap: 12px;
        grid-template-columns: 1fr;
        max-width: 100%;
    }
    
    .summary-section {
        padding: 12px;
        border-radius: 8px;
        max-width: 100%;
        box-sizing: border-box;
    }
    
    .charts-section {
        grid-template-rows: auto auto;
        gap: 16px;
        max-width: 100%;
        overflow: hidden;
    }
    
    .chart-row {
        gap: 16px;
        max-width: 100%;
        overflow: hidden;
    }
}

@media (max-width: 480px) {
    .dashboard-content {
        padding: 4px;
        margin: 4px auto;
        width: 100%;
        max-width: 100vw;
        overflow-x: hidden;
    }
    
    .dashboard-filters {
        padding: 0.5rem;
        margin-bottom: 0.75rem;
        gap: 0.75rem;
    }
    
    .dashboard-separator {
        margin: 0.25rem 0 0.75rem 0;
    }
    
    .dashboard-grid {
        gap: 8px;
        width: 100%;
        max-width: 100%;
    }
    
    .summary-section {
        padding: 8px;
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }
    
    .charts-section {
        width: 100%;
        max-width: 100%;
        overflow: hidden;
    }
    
    .chart-row {
        width: 100%;
        max-width: 100%;
        overflow: hidden;
    }
    
    .dashboard-header {
        padding: 0 4px;
    }
    
    .dropdown-trigger {
        padding: 6px 8px;
        font-size: 0.75rem;
    }
    
    .dropdown-trigger svg:first-child {
        width: 16px;
        height: 16px;
        margin-right: 4px;
    }
    
    .dropdown-trigger svg:last-child {
        width: 12px;
        height: 12px;
        margin-left: 4px;
    }
    
    .dashboard-title {
        font-size: 1rem;
    }
    
    .dashboard-subtitle {
        font-size: 0.75rem;
    }
    
    .dashboard-meta {
        font-size: 0.6875rem;
    }
}
</style>
