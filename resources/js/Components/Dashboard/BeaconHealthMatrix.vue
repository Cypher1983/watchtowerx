<template>
    <div class="health-matrix">
        <h3 class="section-title">
            <span>
                System Health Matrix (Last Update:
                <span :class="{ 'last-update--stale': beaconSilent }">{{ formatTimestamp(latestHealth?.timestamp) }}</span>)
            </span>
            <span
                v-if="beaconSilent"
                class="stale-badge"
                title="The BeaconX agent has not reported within this site's silence threshold, so these values may be out of date."
            >Stale</span>
        </h3>

        <!-- Current Health Status -->
        <div v-if="latestHealth" class="current-health">
            <div class="health-grid">
                <div class="health-metric">
                    <div class="metric-label">CPU Usage</div>
                    <div class="metric-value" :class="getUsageClass(latestHealth.cpu_usage)">
                        {{ latestHealth.cpu_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.cpu_usage + '%' }" :class="getUsageClass(latestHealth.cpu_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">RAM Usage</div>
                    <div class="metric-value" :class="getUsageClass(latestHealth.ram_usage)">
                        {{ latestHealth.ram_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.ram_usage + '%' }" :class="getUsageClass(latestHealth.ram_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">Disk Usage</div>
                    <div class="metric-value" :class="getUsageClass(latestHealth.disk_usage)">
                        {{ latestHealth.disk_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.disk_usage + '%' }" :class="getUsageClass(latestHealth.disk_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">Failed Jobs</div>
                    <div class="metric-value" :class="latestHealth.failed_jobs > 0 ? 'usage--error' : 'usage--success'">
                        {{ latestHealth.failed_jobs }}
                    </div>
                </div>

                <div v-if="latestHealth.avg_response_time" class="health-metric">
                    <div class="metric-label">Avg Response Time</div>
                    <div class="metric-value">
                        {{ latestHealth.avg_response_time }}ms
                    </div>
                </div>
            </div>
        </div>

        <!-- Health History Chart -->
        <div v-if="healthLogs.length > 0" class="health-history">
            <h4 class="subsection-title">Health Trends (Last 24h)</h4>
            <Chart
                chart-id="healthChart"
                title="System Metrics Over Time"
                type="line"
                :data="healthChartData"
                :height="250"
                :options="healthChartOptions"
                @point-click="onHealthPointClick"
            />
        </div>

        <!-- No Data State -->
        <div v-else class="no-health-data">
            <p class="no-data-text">No health data received from beacon yet</p>
            <p class="no-data-subtext">Beacon monitoring must be enabled for this system</p>
        </div>

        <!-- System Metrics & Diagnostics Section -->
        <SystemMetricsPanel :metrics="systemMetrics" />

        <!-- Health Point Detail Modal -->
        <Modal :show="selectedHealthLog !== null" max-width="2xl" @close="closeHealthPointModal">
            <div v-if="selectedHealthLog" class="health-point-modal">
                <div class="health-point-modal-header">
                    <h3 class="health-point-modal-title">Health Snapshot — {{ selectedHealthLog.timestamp }}</h3>
                    <button type="button" class="health-point-modal-close" @click="closeHealthPointModal">&times;</button>
                </div>
                <div class="health-point-modal-body">
                    <div class="health-point-modal-grid">
                        <div class="health-point-row">
                            <span class="health-point-label">CPU Usage</span>
                            <span class="health-point-value" :class="getUsageClass(selectedHealthLog.cpu_usage)">
                                {{ selectedHealthLog.cpu_usage.toFixed(1) }}%
                            </span>
                        </div>
                        <div class="health-point-row">
                            <span class="health-point-label">RAM Usage</span>
                            <span class="health-point-value" :class="getUsageClass(selectedHealthLog.ram_usage)">
                                {{ selectedHealthLog.ram_usage.toFixed(1) }}%
                            </span>
                        </div>
                        <div class="health-point-row">
                            <span class="health-point-label">Disk Usage</span>
                            <span class="health-point-value" :class="getUsageClass(selectedHealthLog.disk_usage)">
                                {{ selectedHealthLog.disk_usage.toFixed(1) }}%
                            </span>
                        </div>
                    </div>

                    <SystemMetricsPanel v-if="selectedHealthLog.metrics" :metrics="selectedHealthLog.metrics" title="" />
                    <p v-else class="health-point-no-metrics">No database/cache/session diagnostics were recorded for this snapshot.</p>
                </div>
            </div>
        </Modal>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import Chart from './Chart.vue';
import Modal from '@/Components/Modal.vue';
import SystemMetricsPanel from './SystemMetricsPanel.vue';
import { useChartTheme } from '@/composables/useChartTheme.js';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDate, parseDate } = useDateTime();

const props = defineProps({
    latestHealth: Object,
    healthLogs: Array,
    systemMetrics: Object,
    // Past the silence threshold: the values shown may be out of date.
    beaconSilent: { type: Boolean, default: false },
});

const { statusColors } = useChartTheme();

const selectedHealthLog = ref(null);

// Chart labels/data are reversed (oldest first) relative to the healthLogs prop.
const chronologicalHealthLogs = computed(() => [...(props.healthLogs || [])].reverse());

const onHealthPointClick = ({ index }) => {
    selectedHealthLog.value = chronologicalHealthLogs.value[index] ?? null;
};

const closeHealthPointModal = () => {
    selectedHealthLog.value = null;
};

const getUsageClass = (percentage) => {
    if (percentage >= 90) return 'usage--error';
    if (percentage >= 75) return 'usage--warning';
    return 'usage--success';
};

const formatTimestamp = (timestamp) => {
    const date = parseDate(timestamp);
    if (!date) return 'Never';
    const diffMins = Math.floor((Date.now() - date.getTime()) / 60000);

    if (diffMins < 1) return 'Just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    const diffHours = Math.floor(diffMins / 60);
    if (diffHours < 24) return `${diffHours}h ago`;
    return formatDate(date);
};

const healthChartData = computed(() => {
    if (!props.healthLogs || props.healthLogs.length === 0) return { labels: [], datasets: [] };

    const labels = props.healthLogs.map(log => log.timestamp).reverse();
    const cpuData = props.healthLogs.map(log => log.cpu_usage).reverse();
    const ramData = props.healthLogs.map(log => log.ram_usage).reverse();
    const diskData = props.healthLogs.map(log => log.disk_usage).reverse();

    const errorColor = statusColors.value.error;
    const infoColor = statusColors.value.info;
    const warningColor = statusColors.value.warning;

    return {
        labels,
        datasets: [
            {
                label: 'CPU %',
                data: cpuData,
                borderColor: errorColor.solid,
                backgroundColor: errorColor.fill,
                pointBackgroundColor: errorColor.solid,
                pointBorderColor: errorColor.solid,
                tension: 0.3,
                pointRadius: 4
            },
            {
                label: 'RAM %',
                data: ramData,
                borderColor: infoColor.solid,
                backgroundColor: infoColor.fill,
                pointBackgroundColor: infoColor.solid,
                pointBorderColor: infoColor.solid,
                tension: 0.3,
                pointRadius: 4
            },
            {
                label: 'Disk %',
                data: diskData,
                borderColor: warningColor.solid,
                backgroundColor: warningColor.fill,
                pointBackgroundColor: warningColor.solid,
                pointBorderColor: warningColor.solid,
                tension: 0.3,
                pointRadius: 4
            }
        ]
    };
});

const healthChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            display: true,
            position: 'top'
        }
    },
    scales: {
        x: {
            ticks: {
                autoSkip: true,
                maxTicksLimit: 12
            }
        },
        y: {
            beginAtZero: true,
            max: 100,
            ticks: {
                callback: (value) => value + '%'
            }
        }
    }
};
</script>

<style scoped>
.health-matrix {
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    overflow-x: auto;
    border: 1px solid var(--border-primary);
}

.last-update--stale {
    color: var(--status-warning);
    font-weight: 600;
}

.stale-badge {
    padding: 2px 8px;
    border: 1px solid var(--status-warning);
    border-radius: 9999px;
    color: var(--status-warning);
    font-size: var(--text-2xs);
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    cursor: help;
}

.section-title {
    margin: 0 0 8px;
    font-size: var(--text-sm);
    color: var(--text-primary);
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.current-health {
    margin-bottom: 24px;
}

.health-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.health-metric {
    background: var(--bg-card);
    border-radius: var(--radius-md);
    border: 1px solid var(--border-primary);
    padding: 12px;
}

.metric-label {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}

.metric-value {
    font-size: 20px;
    font-weight: 700;
    margin-top: 6px;
    color: var(--text-primary);
}

/* Usage state classes — replaces Tailwind text-red-400 etc. */
.usage--success { color: var(--status-success); }
.usage--warning { color: var(--status-warning); }
.usage--error   { color: var(--status-error); }

.metric-bar {
    height: 4px;
    background: var(--border-secondary);
    border-radius: var(--radius-full);
    overflow: hidden;
}

.bar-fill {
    height: 100%;
    transition: width 0.3s ease;
}

/* Bar fill colors keyed off the same usage classes */
.bar-fill.usage--success { background: var(--status-success); }
.bar-fill.usage--warning { background: var(--status-warning); }
.bar-fill.usage--error   { background: var(--status-error); }

.health-history {
    margin-top: 24px;
}

.subsection-title {
    color: var(--text-primary);
    font-size: var(--text-base);
    font-weight: 500;
    margin-bottom: 12px;
}

.no-health-data {
    text-align: center;
    padding: 40px 20px;
}

.no-data-text {
    color: var(--text-primary);
    font-size: var(--text-lg);
    font-weight: 500;
    margin-bottom: 8px;
}

.no-data-subtext {
    color: var(--text-secondary);
    font-size: var(--text-sm);
}

/* Health Point Detail Modal */
.health-point-modal {
    display: flex;
    flex-direction: column;
    max-height: 80vh;
}

.health-point-modal-header {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 4px 4px 16px;
    background: var(--bg-secondary);
}

.health-point-modal-body {
    overflow-y: auto;
    padding: 0 4px 4px;
}

.health-point-modal-title {
    margin: 0;
    font-size: var(--text-base);
    font-weight: 600;
    color: var(--text-primary);
}

.health-point-modal-close {
    background: none;
    border: none;
    color: var(--text-secondary);
    font-size: 22px;
    line-height: 1;
    cursor: pointer;
    padding: 0 4px;
}

.health-point-modal-close:hover {
    color: var(--text-primary);
}

.health-point-modal-grid {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 8px;
}

.health-point-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 12px;
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
}

.health-point-label {
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.health-point-value {
    font-size: var(--text-base);
    font-weight: 700;
}

.health-point-no-metrics {
    margin: 16px 0 4px;
    font-size: var(--text-sm);
    color: var(--text-secondary);
    text-align: center;
}
</style>
