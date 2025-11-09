<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import SummaryCards from '@/Components/Dashboard/SummaryCards.vue';
import Chart from '@/Components/Dashboard/Chart.vue';
import AlertsFeed from '@/Components/Dashboard/AlertsFeed.vue';
import TelegramPanel from '@/Components/Dashboard/TelegramPanel.vue';
import InfoPanel from '@/Components/Dashboard/InfoPanel.vue';
import SystemHealth from '@/Components/Dashboard/SystemHealth.vue';
import Dropdown from '@/Components/Dropdown.vue';
import { ref, onMounted, onUnmounted, computed, watch } from 'vue';
import StatsPanel from '@/Components/Dashboard/StatsPanel.vue';

const props = defineProps({
    systems: Array,
    allSystems: Array,
    uptimeChartData: Object,
    emailData: Array,
    alerts: Array,
    telegram: Array,
    summary: Object,
    errorData: Array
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
    
    return {
        sitesCount: props.summary?.total_systems || 0,
        sitesCountDelta: `${props.summary?.online_systems || 0}/${props.summary?.total_active_systems || 0} online`,
        emailsToday: todayEmails.toLocaleString(),
        emailsDelta: emailsDelta,
        uptimeAvg: props.summary?.average_uptime ? `${props.summary.average_uptime.toFixed(2)}%` : '0%',
        uptimeDelta: getUptimeStatus(props.summary?.average_uptime),
        errors24h: props.summary?.errors_last_24h || 0,
        criticalAlerts: 0
    };
});

const alerts = ref(props.alerts || []);

const telegramActivities = ref(props.telegram || []);

const systemsHealth = ref(props.allSystems || []);

// Fallback sample data generator
function generateSampleErrorsData() {
    return Array.from({ length: 14 }, () => Math.floor(Math.random() * 50));
}
function generateSampleEmailsData() {
    return Array.from({ length: 24 }, () => Math.floor(200 + Math.random() * 800));
}
function generateSampleErrorsLabels() {
    const days = Array.from({ length: 14 }, (_, i) => {
        const d = new Date();
        d.setDate(d.getDate() - (13 - i));
        return d.toLocaleDateString();
    });
    return days;
}
function generateSampleEmailsLabels() {
    return Array.from({ length: 24 }, (_, i) => (i < 10 ? '0' + i : '' + i) + ':00');
}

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
    // fallback if no valid data
    return {
        labels: generateSampleErrorsLabels(),
        datasets: [{
            label: 'Errors',
            data: generateSampleErrorsData(),
            barThickness: 18
        }]
    };
});

const emailsChartData = computed(() => {
    if (Array.isArray(props.emailData) && props.emailData.length > 0 && props.emailData.every(e => e && typeof e.value === 'number')) {
        return {
            labels: props.emailData.map(e => e.label ?? ''),
            datasets: [{
                label: 'Emails/hr',
                data: props.emailData.map(e => e.value),
                tension: 0.3,
                pointRadius: 1
            }]
        };
    }
    // fallback if no valid data
    return {
        labels: generateSampleEmailsLabels(),
        datasets: [{
            label: 'Emails/hr',
            data: generateSampleEmailsData(),
            tension: 0.3,
            pointRadius: 1
        }]
    };
});

const lastUpdated = ref('');
const refreshInterval = ref(null);
const chartKey = ref(0);

// Force chart re-render when data changes
watch(() => props.uptimeChartData, () => {
    chartKey.value++;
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

// Auto-refresh function
const refreshData = () => {
    router.reload({
        only: ['systems', 'uptimeChartData', 'emailData', 'alerts', 'telegram', 'summary', 'errorData'],
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            // Update timestamp when data refresh completes
            updateTimestamp();
        }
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
            fill: dataset.fill !== undefined ? dataset.fill : true,
            tension: dataset.tension !== undefined ? dataset.tension : 0.3,
            pointRadius: dataset.pointRadius !== undefined ? dataset.pointRadius : 2,
        })) || [{
            label: 'Uptime %',
            data: [],
            fill: true,
            tension: 0.3,
            pointRadius: 2,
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

onMounted(() => {
    // Generate sample data
    // generateSampleData();
    updateTimestamp();
    
    // Update timestamp every minute
    setInterval(updateTimestamp, 60000);
    
    // Auto-refresh data every 30 seconds
    refreshInterval.value = setInterval(refreshData, 30000);
});

// Watch for changes in props and update reactive data
watch(() => props.systems, (newSystems) => {
    if (newSystems) {
        systemsHealth.value = newSystems;
    }
});

watch(() => props.alerts, (newAlerts) => {
    if (newAlerts) {
        alerts.value = newAlerts;
    }
});

watch(() => props.telegram, (newTelegram) => {
    if (newTelegram) {
        telegramActivities.value = newTelegram;
    }
});

onUnmounted(() => {
    // Clear the refresh interval when component is destroyed
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
    }
});

// function generateSampleData() {
//     // Generate uptime data (last 30 days)
//     const uptimeData = Array.from({length: 30}, () => 99 + Math.round(Math.random() * 80) / 100);
//     const uptimeDays = Array.from({length: 30}, (_, i) => {
//         const d = new Date();
//         d.setDate(d.getDate() - (29 - i));
//         return d.toLocaleDateString();
//     });
    
//     uptimeChartData.value = {
//         labels: uptimeDays,
//         datasets: [{
//             label: 'Uptime %',
//             data: uptimeData,
//             fill: true,
//             tension: 0.3,
//             pointRadius: 2
//         }]
//     };

//     // Generate errors data (last 14 days)
//     const errorsData = Array.from({length: 14}, () => Math.floor(Math.random() * 50));
//     const errorsDays = Array.from({length: 14}, (_, i) => {
//         const d = new Date();
//         d.setDate(d.getDate() - (13 - i));
//         return d.toLocaleDateString();
//     });
    
//     errorsChartData.value = {
//         labels: errorsDays,
//         datasets: [{
//             label: 'Errors',
//             data: errorsData,
//             barThickness: 18
//         }]
//     };

//     // Generate email processing data (last 24 hours)
//     const emailsData = Array.from({length: 24}, () => Math.floor(200 + Math.random() * 800));
//     const hours = Array.from({length: 24}, (_, i) => (i < 10 ? '0' + i : '' + i) + ':00');
    
//     emailsChartData.value = {
//         labels: hours,
//         datasets: [{
//             label: 'Emails/hr',
//             data: emailsData,
//             tension: 0.3,
//             pointRadius: 1
//         }]
//     };
// }

function updateTimestamp() {
    lastUpdated.value = new Date().toLocaleString();
}

// Handle monitored site selection from dropdown
const selectMonitoredSite = (systemId) => {
    if (systemId) {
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
                    <h2 class="dashboard-title">Dashboard ({{ props.systems[0].name }})</h2>
                    <div class="dashboard-subtitle">Overview {{ props.systems[0].name }}</div>
                </div>
                <div class="dashboard-actions">
                    <div class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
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
                        <template #content>
                            <div v-for="system in systemsHealth" :key="system.id" class="dropdown-item" @click="selectMonitoredSite(system.id)">
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-muted">{{ system.name }}</span>
                                    <span :class="system.is_online ? 'status-dot up' : 'status-dot down'"></span>
                                </div>
                            </div>
                        </template>
                    </Dropdown>
                </div>
            </div>
        </template>

        <div class="dashboard-content">
            <div class="grid grid-cols-12 gap-4 md:gap-6">
                <!-- Main Content (Left) -->
                <div class="col-span-8 md:col-span-8 flex flex-col gap-4">
                    <!-- Summary Cards -->
                    <!-- <div class="summary-section">
                        <SummaryCards :data="summaryData" />
                    </div> -->
                    <!-- Charts Section -->
                    <section class="charts-section">
                        <Chart 
                            :key="chartKey"
                            chart-id="uptimeChart"
                            title="Monitored Sites Uptime % (last 30 days)"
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
                            class="large-chart"
                        />
                        <div class="chart-row">
                            <Chart 
                                chart-id="emailsChart"
                                title="Email Processing (hourly)"
                                type="line"
                                :data="emailsChartData"
                                :height="chartDimensions.chartHeight"
                                :options="{ 
                                    responsive: true,
                                    maintainAspectRatio: false
                                }"
                            />
                            <Chart 
                                chart-id="errorsChart"
                                title="Error Counts (Last 14 days)"
                                type="bar"
                                :data="errorsChartData"
                                :height="chartDimensions.chartHeight"
                                :options="{ 
                                    responsive: true,
                                    maintainAspectRatio: false
                                }"
                            />
                        </div>
                    </section>
                    <TelegramPanel :activities="telegramActivities" />
                </div>
                <div class="col-span-4 md:col-span-4 flex flex-col gap-4">
                    <InfoPanel :info="systemsHealth" />
                    <StatsPanel :info="systemsHealth" />
                </div>
                <!-- <div class="col-span-10 md:col-span-10 flex flex-col gap-4">
                    <SystemHealth :systems="systemsHealth" />
                </div> -->
                <!-- Sidebar (Right) -->
                <aside class="col-span-8 md:col-span-8 flex flex-col gap-4 md:gap-6 feeds-section">
                    <!-- <AlertsFeed :alerts="alerts" /> -->
                </aside>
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
    color: #e6eef6;
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0;
}

.dashboard-subtitle {
    color: #9aa4b2;
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.dashboard-actions {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 0.5rem;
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

.dashboard-meta {
    color: #9aa4b2;
    font-size: 0.8125rem;
}

.dashboard-content {
    max-width: 1280px;
    margin: 0 auto;
    padding: 20px;
    background: transparent;
    width: 100%;
    overflow-x: hidden;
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
}


.charts-section {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 12px;
    align-content: start;
}

.chart-row {
    display: flex;
    gap: 12px;
    width: 100%;
}

.large-chart {
    width: 100%;
    margin-bottom: 0;
}

.feeds-section {
    grid-column: span 8;
    display: flex;
    flex-direction: column;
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
    background: rgba(110, 231, 183, 0.15);
    color: var(--status-success);
    border: 1px solid rgba(110, 231, 183, 0.3);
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
    box-shadow: 0 0 8px rgba(110, 231, 183, 0.4);
}

.status-dot.down {
    background: var(--status-error);
    box-shadow: 0 0 8px rgba(255, 123, 123, 0.4);
}

/* Responsive design */
@media (max-width: 1200px) {
    .charts-section {
        grid-column: span 12;
        grid-template-rows: auto auto;
        align-content: start;
    }
    
    .feeds-section {
        grid-column: span 12;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 12px;
    }
}

@media (max-width: 1000px) {
    .chart-row {
        flex-direction: column;
        gap: 16px;
        width: 100%;
    }
    .large-chart {
        width: 100%;
    }
    .feeds-section {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .dashboard-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
        padding: 0 8px;
    }
    
    .dashboard-actions {
        width: 100%;
        align-items: flex-end;
        order: 2;
    }
    
    .dropdown-trigger {
        padding: 6px 10px;
        font-size: 0.8125rem;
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
    
    .dashboard-actions {
        gap: 0.25rem;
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
