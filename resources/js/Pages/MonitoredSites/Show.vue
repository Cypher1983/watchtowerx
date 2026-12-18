<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import SiteHeader from '@/Components/Site/SiteHeader.vue';
import SiteChecks from '@/Components/Site/SiteChecks.vue';
import SiteContacts from '@/Components/Site/SiteContacts.vue';
import SiteDetails from '@/Components/Site/SiteDetails.vue';
import MaintenanceSchedules from '@/Components/Site/MaintenanceSchedules.vue';
import SiteOutageTickets from '@/Components/Site/SiteOutageTickets.vue';
import AppTabs from '@/Components/AppTabs.vue';
import SiteSummaryCards from '@/Components/Dashboard/SiteSummaryCards.vue';
import Chart from '@/Components/Dashboard/Chart.vue';
import BeaconHealthMatrix from '@/Components/Dashboard/BeaconHealthMatrix.vue';
import CronJobsPanel from '@/Components/Dashboard/CronJobsPanel.vue';
import PackageAdvisoriesPanel from '@/Components/Dashboard/PackageAdvisoriesPanel.vue';
import PackageInventoryPanel from '@/Components/Site/PackageInventoryPanel.vue';
import SiteResourcesPanel from '@/Components/Site/SiteResourcesPanel.vue';
import OsUpdatesCard from '@/Components/Servers/OsUpdatesCard.vue';
import AgentHealthPanel from '@/Components/Site/AgentHealthPanel.vue';
import SecurityFindingsPanel from '@/Components/Security/SecurityFindingsPanel.vue';
import Dropdown from '@/Components/Dropdown.vue';
import { VueDatePicker } from '@vuepic/vue-datepicker';
import '@vuepic/vue-datepicker/dist/main.css';
import { ref, onMounted, onUnmounted, computed, watch } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDate: formatDay, formatDateTime } = useDateTime();


const props = defineProps({
    systems: Array,
    allSystems: Array,
    uptimeChartData: Object,
    summary: Object,
    errorData: Array,
    healthLogs: Array,
    systemMetrics: Object,
    cronJobs: { type: Array, default: () => [] },
    // The Composer packages security advisories affect; null until the agent reports packages (BeaconX 9.3+).
    packageAdvisories: { type: Object, default: null },
    // Installed Composer and npm versions and the last month's changes (PackageInventoryService); deferred.
    packageInventory: { type: Object, default: null },
    // The Resources tab's BeaconX history over its window (SiteResourceService); deferred.
    siteResources: { type: Object, default: null },
    // The host's pending OS updates: { server: { id, name } | null, updates: {…} | null }.
    osUpdates: { type: Object, default: null },
    // The Agent tab (AgentHealthService); deferred.
    agentHealth: { type: Object, default: null },
    // Open security findings of the site and its server, worst first, with a grade (SecurityPanelService).
    securityFindings: { type: Object, default: null },
    dateRange: Object,
    // The site's own record: settings, latest checks and alerts, ISP and server.
    site: { type: Object, default: null },
    // The site's own alert contacts; emails only for those who may edit the site.
    siteContacts: { type: Array, default: () => [] },
    canEditSite: { type: Boolean, default: false },
    canManageMaintenance: { type: Boolean, default: false },
    canManageCronJobs: { type: Boolean, default: false },
    maintenanceSchedules: { type: Array, default: () => [] },
    // Resolv outage tickets, newest first (OutageTicketHistoryService).
    outageTickets: { type: Array, default: () => [] },
});
const site = computed(() => props.site ?? props.systems?.[0] ?? null);

// One page per site. Overview: figures, agent health and charts. The rest
// are the site's history, agent reports and settings.
const activeTab = ref('overview');
const siteTabs = computed(() => {
    const cronProblems = (props.cronJobs ?? []).filter((job) => job.problem).length;
    const vulnerable = props.packageAdvisories?.vulnerable?.length ?? 0;
    const serious = (props.securityFindings?.counts?.critical ?? 0) + (props.securityFindings?.counts?.high ?? 0);
    const ticketProblems = props.outageTickets.filter((ticket) => ticket.needs_attention).length;
    return [
        { key: 'overview', label: 'Overview' },
        { key: 'checks', label: 'Checks and history' },
        { key: 'resources', label: 'Resources' },
        // Only for sites with BeaconX on, or that had it (their history stays readable).
        ...(site.value?.enable_beaconx_monitoring || props.agentHealth?.last_beacon_at
            ? [{ key: 'agent', label: 'Agent', count: props.agentHealth?.rejected?.total ?? 0, countTone: 'warning', countLabel: 'rejected reports' }]
            : []),
        // Only for sites linked to Resolv, or that were.
        ...(site.value?.resolv_application_slug || props.outageTickets.length
            ? [{ key: 'tickets', label: 'Outage tickets', count: ticketProblems, countTone: 'error', countLabel: 'need attention' }]
            : []),
        { key: 'cron', label: 'Cron jobs', count: cronProblems, countTone: 'warning', countLabel: 'need attention' },
        { key: 'security', label: 'Security', count: serious, countTone: 'error', countLabel: 'critical or high findings' },
        { key: 'packages', label: 'Packages', count: vulnerable, countTone: 'error', countLabel: 'vulnerable' },
        { key: 'contacts', label: 'Contacts', count: props.siteContacts.length, countTone: 'neutral', countLabel: 'contacts' },
        { key: 'details', label: 'Details' },
    ];
});

// Summary data for dashboard cards - site-specific
const summaryData = computed(() => {
    if (!props.summary) {
        return {
            siteName: 'Unknown Site',
            siteUrl: '',
            siteStatus: 'Unknown',
            isBeaconOnly: false,
            siteUptime: '0%',
            currentUptime: '0%',
            lastChecked: 'Never',
            errors24h: 0,
            totalAlerts: 0,
            ispName: 'Unknown',
            ispSupportPhone: null,
            ispSupportEmail: null,
            ispWebsite: null,
            ispInfoPhone: null,
            ispInfoEmail: null,
            ispSalesPhone: null,
            ispSalesEmail: null,
            responseTimeAvg: 'N/A',
            consecutiveFailures: 0
        };
    }

    const isBeaconOnly = !!props.summary.is_beacon_only;

    const uptimeValue = props.summary.site_uptime_30d;
    const uptimePercent = (uptimeValue !== null && uptimeValue !== undefined && uptimeValue !== '' && !isNaN(parseFloat(uptimeValue)))
        ? `${parseFloat(uptimeValue).toFixed(2)}%`
        : 'N/A';

    const missedBeacons = props.summary.missed_beacons_30d ?? 0;
    const missedBeaconsLabel = `${missedBeacons} missed beacon${missedBeacons === 1 ? '' : 's'}`;

    const currentUptimeValue = props.summary.current_uptime;
    const currentUptimePercent = (currentUptimeValue !== null && currentUptimeValue !== undefined && currentUptimeValue !== '' && !isNaN(parseFloat(currentUptimeValue)))
        ? `${parseFloat(currentUptimeValue).toFixed(2)}%`
        : 'N/A';

    return {
        siteName: props.summary.site_name || 'Unknown Site',
        siteUrl: props.summary.site_url || '',
        siteStatus: props.summary.site_status || 'Unknown',
        isBeaconOnly,
        siteUptime: isBeaconOnly && uptimePercent === 'N/A' ? missedBeaconsLabel : uptimePercent,
        currentUptime: currentUptimePercent,
        lastChecked: props.summary.last_checked || 'Never',
        errors24h: props.summary.errors_last_24h || 0,
        totalAlerts: props.summary.total_alerts || 0,
        ispName: props.summary.isp_name || 'Unknown',
        ispSupportPhone: props.summary.isp_support_phone || null,
        ispSupportEmail: props.summary.isp_support_email || null,
        ispWebsite: props.summary.isp_website || null,
        ispInfoPhone: props.summary.isp_info_phone || null,
        ispInfoEmail: props.summary.isp_info_email || null,
        ispSalesPhone: props.summary.isp_sales_phone || null,
        ispSalesEmail: props.summary.isp_sales_email || null,
        responseTimeAvg: (typeof props.summary.response_time_avg === 'number' && !isNaN(props.summary.response_time_avg)) 
            ? `${props.summary.response_time_avg}ms` 
            : 'N/A',
        consecutiveFailures: props.summary.consecutive_failures || 0
    };
});

// Current system information for panels
const currentSystem = computed(() => {
    return props.systems && props.systems.length > 0 ? [props.systems[0]] : [];
});

const errorsChartData = computed(() => {
    if (Array.isArray(props.errorData) && props.errorData.length > 0 && props.errorData.every(e => e && typeof e.value === 'number')) {
        return {
            labels: props.errorData.map(e => e.label ?? ''),
            datasets: [{
                label: 'Errors',
                data: props.errorData.map(e => e.value),
                barThickness: 18
            }]
        };
    }
    // No data: show an empty chart rather than invented numbers.
    return { labels: [], datasets: [{ label: 'Errors', data: [], barThickness: 18 }] };
});

const lastUpdated = ref('');
const refreshFailed = ref(false);
const refreshInterval = ref(null);
const chartKey = ref(0);
const errorsChartKey = ref(0);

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

// Date range for filtering - use strings in yyyy-MM-dd format
const startDate = ref(props.dateRange?.start_date || getDefaultStartDate());
const endDate = ref(props.dateRange?.end_date || getDefaultEndDate());

// Force chart re-render when data changes
watch(() => props.uptimeChartData, () => {
    chartKey.value++;
}, { deep: true });

// Force chart re-render when error data changes
watch(() => props.errorData, () => {
    errorsChartKey.value++;
}, { deep: true });

// Helper function for uptime status
const getUptimeStatus = (uptime) => {
    if (!uptime || uptime === 0) return 'No data';
    if (uptime >= 99.5) return 'Excellent';
    if (uptime >= 98) return 'Very Good';
    if (uptime >= 95) return 'Good';
    if (uptime >= 90) return 'Fair';
    return 'Needs attention';
};

// Live data (status, summary, health) refreshes every 30 s; the charts are
// the slowest to build and change slowly, so the auto-refresh includes them only
// every CHART_REFRESH_EVERY ticks (5 minutes).
const LIVE_PROPS = ['site', 'systems', 'summary', 'healthLogs', 'systemMetrics', 'cronJobs', 'dateRange'];
const CHART_PROPS = ['uptimeChartData', 'errorData'];
const CHART_REFRESH_EVERY = 10;
let refreshTicks = 0;

// Auto-refresh function
const refreshData = (includeCharts = true) => {
    const startDateValue = startDate.value || getDefaultStartDate();
    const endDateValue = endDate.value || getDefaultEndDate();
    
    router.reload({
        data: {
            start_date: startDateValue,
            end_date: endDateValue
        },
        only: includeCharts ? [...LIVE_PROPS, ...CHART_PROPS] : LIVE_PROPS,
        preserveState: true,
        preserveScroll: true,
        // "Last updated" is when the data was last fetched, so it only moves on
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
    if (!props.uptimeChartData) {
        return {
            labels: [],
            datasets: [{
                label: 'Uptime %',
                data: [],
                fill: true,
                tension: 0.3,
                pointRadius: 2,
            }]
        };
    }
    
    // Return a clean copy to avoid proxy issues
    return {
        labels: [...(props.uptimeChartData.labels || [])],
        datasets: props.uptimeChartData.datasets?.map(dataset => ({
            label: dataset.label || 'Uptime %',
            data: [...(dataset.data || [])],
            fill: dataset.fill !== undefined ? dataset.fill : 'start',
            tension: dataset.tension !== undefined ? dataset.tension : 0.3,
            pointRadius: dataset.pointRadius !== undefined ? dataset.pointRadius : 2,
            backgroundColor: dataset.backgroundColor || 'rgba(96, 165, 250, 0.35)',
        })) || [{
            label: 'Uptime %',
            data: [],
            fill: 'start',
            tension: 0.3,
            pointRadius: 2,
            backgroundColor: 'rgba(96, 165, 250, 0.35)',
        }]
    };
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

// Computed property for dynamic chart title based on date range
const siteUptimeChartTitle = computed(() => {
    const siteName = summaryData.value?.siteName || 'Unknown Site';
    
    if (!startDate.value || !endDate.value) return `${siteName} Uptime %`;
    
    const start = new Date(startDate.value);
    const end = new Date(endDate.value);
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    
    if (diffDays === 30) {
        return `${siteName} Uptime % (last 30 days)`;
    } else {
        const startStr = formatDay(startDate.value);
        const endStr = formatDay(endDate.value);
        return `${siteName} Uptime % (${startStr} - ${endStr})`;
    }
});

// Computed property for dynamic errors chart title based on date range
const siteErrorsChartTitle = computed(() => {
    const siteName = summaryData.value?.siteName || 'Unknown Site';
    
    if (!startDate.value || !endDate.value) return `${siteName} Error Counts`;
    
    const start = new Date(startDate.value);
    const end = new Date(endDate.value);
    const diffTime = Math.abs(end - start);
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    
    if (diffDays === 30) {
        return `${siteName} Error Counts (last 30 days)`;
    } else {
        const startStr = formatDay(startDate.value);
        const endStr = formatDay(endDate.value);
        return `${siteName} Error Counts (${startStr} - ${endStr})`;
    }
});

onMounted(() => {
    updateTimestamp();
    
    // Auto-refresh data every 30 seconds, but not while the tab is in the background:
    // each refresh recomputes the dashboard on the server.
    refreshInterval.value = setInterval(() => {
        refreshTicks++;
        if (!document.hidden) refreshData(refreshTicks % CHART_REFRESH_EVERY === 0);
    }, 30000);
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

// Handle site selection from dropdown
const selectMonitoredSite = (siteId) => {
    monitoredSiteSearch.value = '';

    if (siteId === 'all') {
        router.visit(route('dashboard'));
    } else {
        router.visit(route('monitored-sites.show', siteId));
    }
};

const monitoredSiteSearch = ref('');

const filteredAllSystems = computed(() => {
    const query = monitoredSiteSearch.value.trim().toLowerCase();
    const systems = props.allSystems || [];

    if (!query) {
        return systems;
    }

    return systems.filter((system) => {
        const systemName = String(system?.name || '').toLowerCase();
        const systemId = String(system?.id || '');
        return systemName.includes(query) || systemId.includes(query);
    });
});

// Format date helper
const formatDate = (dateString) => {
    if (!dateString || dateString === 'Never' || dateString === null || dateString === undefined) {
        return 'Not checked yet';
    }
    
    // Handle Laravel Carbon date objects
    if (typeof dateString === 'object' && dateString.date) {
        dateString = dateString.date;
    }
    
    return formatDateTime(dateString, { seconds: true }, 'Not checked yet');
};
</script>

<template>
    <Head :title="site?.name ?? 'Site'" />

    <AuthenticatedLayout>
        <template #header>
            <!-- Breadcrumb, status, outage, Run check and Edit. -->
            <SiteHeader v-if="site" :site="site" @show-tickets="activeTab = 'tickets'">
                <template #meta>
                    <div v-if="refreshFailed" class="dashboard-meta dashboard-meta--stale" role="status">
                        Refresh failed, showing data from {{ lastUpdated }}
                    </div>
                    <div v-else class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
                </template>
            </SiteHeader>
            <h1 v-else class="dashboard-title">Unknown Site</h1>
        </template>

        <div class="dashboard-content">
            <AppTabs v-model="activeTab" :tabs="siteTabs" label="Site sections" sync-hash lazy>
                <template #overview>
                    <div class="grid grid-cols-12 gap-4 md:gap-6">
                        <!-- Summary Section -->
                            <!-- Site-Specific Summary Cards -->
                        <div class="col-span-12 md:col-span-12 flex flex-col gap-4">
                         <div class="summary-section">
                            <!-- Filters Section -->
                            <div class="dashboard-filters">
                                <div class="date-pickers">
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
                                            Switch site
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
                                                    <span class="status-dot all"></span>
                                                </div>
                                            </button>

                                            <button
                                                v-for="system in filteredAllSystems"
                                                :key="system.id"
                                                type="button"
                                                class="dropdown-item dropdown-item-button"
                                                @click="selectMonitoredSite(system.id); close()"
                                            >
                                                <div class="flex items-center justify-between">
                                                    <span class="dropdown-item-label">{{ system.name }}</span>
                                                    <span :class="system.is_online ? 'status-dot up' : 'status-dot down'"></span>
                                                </div>
                                            </button>

                                            <div v-if="filteredAllSystems.length === 0" class="dropdown-empty">
                                                No matching sites found.
                                            </div>
                                        </div>
                                    </template>
                                </Dropdown>
                            </div>
                                <SiteSummaryCards :data="summaryData" />
                            </div>
                            </div>
                            
                        <div class="col-span-12 md:col-span-12 flex flex-col gap-6">
                            <!-- Health Matrix Section -->
                            <section class="health-section">
                                <BeaconHealthMatrix
                                    :latest-health="summary.latest_health"
                                    :health-logs="healthLogs || []"
                                    :system-metrics="systemMetrics"
                                    :beacon-silent="Boolean(summary.beacon_silent)"
                                />
                            </section>

                        </div>
                        <!-- Main Content (Left) -->
                                        <!-- Main Content (Charts) -->
                        <div class="col-span-12 md:col-span-12 flex flex-col gap-6">
                            <!-- Charts Section -->
                            <section class="charts-section">
                                <!-- Charts in 8-4 Grid Layout -->
                                <div class="grid grid-cols-12 gap-6">
                                    <div class="col-span-8">
                                        <Chart
                                            :key="chartKey"
                                            chart-id="uptimeChart"
                                            :title="siteUptimeChartTitle"
                                            :loading="!props.uptimeChartData"
                                            tooltip="This chart shows daily uptime for this site using known status windows only. If there is no status before a day starts, unknown time before the first check is excluded rather than treated as downtime. Days without enough known data are shown as no data."
                                            type="line"
                                            :data="safeUptimeChartData"
                                            :height="chartDimensions.chartHeight"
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
                                                        min: Math.max(0, (props.uptimeChartData?.minUptime ?? 0) - 1),
                                                        max: props.uptimeChartData?.maxUptime || 100,
                                                        ticks: {
                                                            callback: function(value) {
                                                                return value.toFixed(1) + '%';
                                                            }
                                                        }
                                                    },
                                                    x: {
                                                        ticks: {
                                                            maxTicksLimit: 8
                                                        }
                                                    }
                                                }
                                            }"
                                            class="uptime-chart"
                                        />
                                    </div>                            <div class="col-span-4">
                                        <Chart
                                            :key="errorsChartKey"
                                            chart-id="errorsChart"
                                            :title="siteErrorsChartTitle"
                                            :loading="!props.errorData"
                                            type="bar"
                                            :data="errorsChartData"
                                            :height="chartDimensions.chartHeight"
                                            :options="{
                                                responsive: true,
                                                maintainAspectRatio: false,
                                                plugins: {
                                                    legend: {
                                                        display: false
                                                    }
                                                },
                                                scales: {
                                                    y: {
                                                        beginAtZero: true,
                                                        ticks: {
                                                            stepSize: 1
                                                        }
                                                    }
                                                }
                                            }"
                                            class="secondary-chart"
                                        />
                                    </div>
                                </div>
                            </section>
                        </div>
                        <div class="col-span-12 md:col-span-12 flex flex-col gap-6">
                            <!-- ISP Information Section -->
                            <section class="isp-section">
                                <div class="isp-card">
                                    <div class="isp-header">
                                        <h3 class="isp-title">Internet Service Provider (ISP) Information</h3>
                                        <div class="isp-status">
                                            <!-- <span class="status-indicator">
                                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                                                </svg>
                                                Connected via {{ summaryData.ispName }}
                                            </span> -->
                                        </div>
                                    </div>
                                    <div class="isp-details">
                                        <div class="isp-metric">
                                            <div class="metric-label">Provider</div>
                                            <div class="metric-value">{{ summaryData.ispName }}</div>
                                        </div>
                                        <div class="isp-metric">
                                            <div class="metric-label">Average Response Time</div>
                                            <div class="metric-value">{{ summaryData.responseTimeAvg }}</div>
                                        </div>
                                        <div class="isp-metric">
                                            <!-- Up/Down, not Active/Inactive: elsewhere "active" means not paused. -->
                                            <div class="metric-label">Status</div>
                                            <div class="metric-value">
                                                <span :class="summaryData.siteStatus === 'Online' ? 'status-online' : 'status-offline'">
                                                    {{ summaryData.siteStatus === 'Online' ? 'Up' : 'Down' }}
                                                </span>
                                            </div>
                                        </div>
                                        <div class="isp-metric">
                                            <div class="metric-label">Last Checked</div>
                                            <div class="metric-value">{{ formatDate(summaryData.lastChecked) }}</div>
                                        </div>
                                        <div class="isp-metric">
                                            <div class="metric-label">Support Phone</div>
                                            <div class="metric-value">
                                                <a v-if="summaryData.ispSupportPhone" :href="'tel:' + summaryData.ispSupportPhone" class="contact-link">{{ summaryData.ispSupportPhone }}</a>
                                                <span v-else class="no-data">Not available</span>
                                            </div>
                                        </div>
                                        <div class="isp-metric">
                                            <div class="metric-label">Support Email</div>
                                            <div class="metric-value">
                                                <a v-if="summaryData.ispSupportEmail" :href="'mailto:' + summaryData.ispSupportEmail" class="contact-link">{{ summaryData.ispSupportEmail }}</a>
                                                <span v-else class="no-data">Not available</span>
                                            </div>
                                        </div>
                                        <div class="isp-metric">
                                            <div class="metric-label">Support Website</div>
                                            <div class="metric-value">
                                                <a v-if="summaryData.ispWebsite" :href="summaryData.ispWebsite" target="_blank" class="contact-link">
                                                    {{ summaryData.ispWebsite.replace(/^https?:\/\//, '') }}
                                                    <svg class="w-3 h-3 ml-1 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                                                    </svg>
                                                </a>
                                                <span v-else class="no-data">Not available</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>
                </template>

                <template #checks>
                    <div class="site-tab-card">
                        <SiteChecks v-if="props.site" :site="props.site" />
                    </div>
                </template>

                <template #tickets>
                    <div class="site-tab-card">
                        <SiteOutageTickets :tickets="outageTickets" :linked="!!site?.resolv_application_slug" />
                    </div>
                </template>

                <template #resources>
                    <div class="max-w-sm mb-4">
                        <OsUpdatesCard :updates="osUpdates?.updates" :about="osUpdates?.server ? `Server ${osUpdates.server.name}` : 'This site\'s host'" />
                    </div>
                    <div class="site-tab-card">
                        <SiteResourcesPanel v-if="siteResources" :resources="siteResources" />
                        <p v-else class="text-sm text-muted">Loading resource history…</p>
                    </div>
                </template>

                <template #agent>
                    <div class="site-tab-card">
                        <AgentHealthPanel v-if="agentHealth" :agent="agentHealth" />
                        <p v-else class="text-sm text-muted">Loading agent health…</p>
                    </div>
                </template>

                <template #cron>
                    <CronJobsPanel :jobs="cronJobs" :site-id="props.site?.id ?? null" :can-edit="canManageCronJobs" />
                </template>

                <template #security>
                    <SecurityFindingsPanel v-if="securityFindings" :security="securityFindings" context="site" />
                </template>

                <template #packages>
                    <div class="flex flex-col gap-4">
                        <PackageAdvisoriesPanel v-if="packageAdvisories" :advisories="packageAdvisories" />
                        <PackageInventoryPanel v-if="packageInventory" :inventory="packageInventory" />
                        <div v-if="!packageAdvisories && !packageInventory?.npm" class="site-tab-card">
                            <p class="text-sm text-muted">
                                No package list yet. BeaconX 9.3 and later report the site's Composer packages, which are then checked against known security advisories.
                            </p>
                        </div>
                    </div>
                </template>

                <template #contacts>
                    <div class="site-tab-card">
                        <SiteContacts v-if="props.site" :contacts="siteContacts" :site-id="props.site.id" :can-edit="canEditSite" />
                    </div>
                </template>

                <template #details>
                    <div class="site-tab-card">
                        <SiteDetails v-if="props.site" :site="props.site" />
                        <MaintenanceSchedules v-if="props.site" :site-id="props.site.id" :schedules="maintenanceSchedules" :can-edit="canManageMaintenance" />
                    </div>
                </template>
            </AppTabs>
        </div>
    </AuthenticatedLayout>
</template><style scoped>
.site-tab-card {
    padding: 1.5rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.dashboard-title {
    color: var(--text-primary);
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0;
}

.dashboard-actions {
    display: flex;
    flex-direction: row;
    align-items: flex-end;
    gap: 1rem;
    flex-wrap: wrap;
}

.dropdown-trigger {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    background: var(--bg-card);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
}

.dropdown-trigger:hover {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.2);
}

.dropdown-item {
    padding: 12px 16px;
    cursor: pointer;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    transition: background-color 0.2s ease;
}

.dropdown-item:hover {
    background: rgba(255, 255, 255, 0.05);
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

.dropdown-item-label {
    font-size: 0.875rem;
    color: var(--text-primary);
    line-height: 1.4;
}

.dropdown-search-wrap {
    padding: 10px 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    background: var(--bg-card);
}

.dropdown-search-input {
    width: 100%;
    border: 1px solid rgba(255, 255, 255, 0.15);
    background: rgba(255, 255, 255, 0.03);
    color: var(--text-primary);
    border-radius: 6px;
    padding: 8px 10px;
    font-size: 0.8125rem;
}

.dropdown-search-input::placeholder {
    color: var(--text-secondary);
    opacity: 0.8;
}

.dropdown-search-input:focus {
    outline: none;
    border-color: color-mix(in srgb, var(--text-accent) 60%, transparent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 25%, transparent);
}

.dropdown-list {
    max-height: min(50vh, 20rem);
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--status-success) var(--border-secondary);
}

.dropdown-list::-webkit-scrollbar {
    width: 4px;
}

.dropdown-list::-webkit-scrollbar-track {
    background: var(--border-secondary);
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
    gap: 0.5rem;
    align-items: flex-end;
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
    border-radius: 6px;
    color: var(--text-primary);
    font-size: 0.75rem;
    padding: 0;
    width: 205px;
    height: 36px;
}

.date-picker:focus {
    outline: none;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 50%, transparent);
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
    margin-bottom: 1.5rem;
    flex-wrap: wrap;
}

.dashboard-separator {
    border: none;
    height: 1px;
    background: rgba(255, 255, 255, 0.1);
    margin-bottom: 2rem;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 16px;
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
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 20px;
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

.uptime-chart {
    width: 100%;
    height: auto;
    border: 1px solid var(--border-primary);
}

.secondary-chart {
    width: 100%;
    height: auto;
    border: 1px solid var(--border-primary);
}

/* Responsive chart layout */
@media (max-width: 1024px) {
    .charts-section .grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .charts-section .col-span-8,
    .charts-section .col-span-4 {
        grid-column: span 1;
    }
}

@media (max-width: 768px) {
    .charts-section {
        gap: 16px;
    }

    .chart-container {
        padding: 16px;
        border-radius: 8px;
    }
    
    .dashboard-actions {
        width: 100%;
        justify-content: space-between;
        align-items: flex-end;
        order: 2;
        gap: 0.5rem;
    }
    
    .dashboard-filters {
        flex-direction: column;
        align-items: stretch;
        gap: 1rem;
    }
    
    .date-pickers {
        flex-direction: column;
        width: auto;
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
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 6px;
}

.status-dot.up {
    background: var(--status-success);
    box-shadow: 0 0 8px color-mix(in srgb, var(--text-accent) 40%, transparent);
}

.status-dot.down {
    background: var(--status-error);
    box-shadow: 0 0 8px rgba(255, 123, 123, 0.4);
}

.status-dot.all {
    background: var(--text-accent);
    box-shadow: 0 0 8px color-mix(in srgb, var(--text-accent) 40%, transparent);
}

.site-summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
}

.summary-card {
    background: var(--bg-card);
    border-radius: 8px;
    padding: 16px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
}

.card-header {
    margin-bottom: 12px;
}

.card-title {
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin: 0;
}

.card-content {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.status-indicator {
    font-size: 1.25rem;
    font-weight: 700;
}

.site-details {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.site-url {
    color: var(--text-secondary);
    font-size: 0.875rem;
    word-break: break-all;
    margin: 0;
}

.last-checked {
    color: var(--text-secondary);
    font-size: 0.75rem;
    margin: 0;
}

.uptime-value {
    color: var(--text-primary);
    font-size: 1.5rem;
    font-weight: 700;
}

.uptime-status {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.error-count {
    color: var(--text-primary);
    font-size: 1.5rem;
    font-weight: 700;
}

.error-details {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.response-time {
    color: var(--text-primary);
    font-size: 1.25rem;
    font-weight: 700;
}

.isp-info {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

/* Responsive adjustments for summary cards */
@media (max-width: 768px) {
    .site-summary-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .summary-card {
        padding: 12px;
    }
    
    .uptime-value,
    .error-count,
    .response-time {
        font-size: 1.25rem;
    }
}

/* ISP Information Section Styles */
.isp-section {
    width: 100%;
    margin-top: 20px;
}

.isp-card {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
}

.isp-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 12px;
}

.isp-title {
    color: var(--text-primary);
    font-size: 1.125rem;
    font-weight: 600;
    margin: 0;
}

.isp-status {
    display: flex;
    align-items: center;
}

.status-indicator {
    display: flex;
    align-items: center;
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
}

.isp-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.isp-metric {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.metric-label {
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.metric-value {
    color: var(--text-primary);
    font-size: 1rem;
    font-weight: 500;
}

.status-online {
    color: var(--status-success);
    font-weight: 600;
}

.status-offline {
    color: var(--status-error);
    font-weight: 600;
}

/* Responsive ISP section */
@media (max-width: 768px) {
    .isp-card {
        padding: 16px;
        border-radius: 8px;
    }
    
    .isp-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    
    .isp-title {
        font-size: 1rem;
    }
    
    .status-indicator {
        font-size: 0.8125rem;
    }
    
    .isp-details {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .metric-value {
        font-size: 0.9375rem;
    }
}

/* Contact link styles */
.contact-link {
    color: var(--link-color);
    text-decoration: none;
    transition: color 0.2s ease;
}

.contact-link:hover {
    color: var(--link-hover);
    text-decoration: underline;
}

.contact-link:focus {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
    border-radius: 2px;
}

/* No data styling */
.no-data {
    color: var(--text-secondary);
    font-style: italic;
}
</style>
