<template>
    <div class="health-matrix">
        <h3 class="section-title">System Health Matrix (Last Update: {{ formatTimestamp(latestHealth.timestamp) }})</h3>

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

                <div class="health-metric">
                    <div class="metric-label">Avg Response Time</div>
                    <div class="metric-value">
                        {{ latestHealth.avg_response_time ? latestHealth.avg_response_time + 'ms' : 'N/A' }}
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
            />
        </div>

        <!-- No Data State -->
        <div v-else class="no-health-data">
            <p class="no-data-text">No health data received from beacon yet</p>
            <p class="no-data-subtext">Beacon monitoring must be enabled for this system</p>
        </div>

        <!-- System Metrics & Diagnostics Section -->
        <div v-if="systemMetrics" class="system-metrics-section">
            <h3 class="section-title">System Metrics & Diagnostics</h3>

            <!-- Metrics Grid -->
            <div class="metrics-grid">
                <!-- Database Metrics -->
                <div v-if="systemMetrics.database" class="metric-card">
                    <div class="metric-header">
                        <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path>
                        </svg>
                        <h4 class="metric-card-title">Database</h4>
                    </div>
                    <div class="metric-details">
                        <div class="metric-row">
                            <span class="metric-row-label">Status</span>
                            <span class="metric-row-value status-badge" :class="getDatabaseStatusClass(systemMetrics.database.status)">
                                {{ systemMetrics.database.status }}
                            </span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Latency</span>
                            <span class="metric-row-value">{{ systemMetrics.database.latency_ms }}ms</span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Locks</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': systemMetrics.database.locks > 50, 'usage--error': systemMetrics.database.locks > 100 }">
                                {{ systemMetrics.database.locks }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Queue Jobs -->
                <div class="metric-card">
                    <div class="metric-header">
                        <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                        <h4 class="metric-card-title">Queue Jobs</h4>
                    </div>
                    <div class="metric-details">
                        <div class="metric-row">
                            <span class="metric-row-label">Failed</span>
                            <span class="metric-row-value" :class="{ 'usage--error': systemMetrics.failed_jobs > 0 }">
                                {{ systemMetrics.failed_jobs }}
                            </span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Pending</span>
                            <span class="metric-row-value">{{ systemMetrics.pending_jobs }}</span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Processed Today</span>
                            <span class="metric-row-value">{{ systemMetrics.processed_jobs_today }}</span>
                        </div>
                    </div>
                </div>

                <!-- Cache Metrics -->
                <div v-if="systemMetrics.cache" class="metric-card">
                    <div class="metric-header">
                        <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                        <h4 class="metric-card-title">Cache</h4>
                    </div>
                    <div class="metric-details">
                        <div class="metric-row">
                            <span class="metric-row-label">Driver</span>
                            <span class="metric-row-value">{{ systemMetrics.cache.driver }}</span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Hits</span>
                            <span class="metric-row-value usage--success">{{ systemMetrics.cache.hits }}</span>
                        </div>
                        <div class="metric-row">
                            <span class="metric-row-label">Misses</span>
                            <span class="metric-row-value">{{ systemMetrics.cache.misses }}</span>
                        </div>
                    </div>
                </div>

                <!-- Sessions -->
                <div class="metric-card">
                    <div class="metric-header">
                        <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                        <h4 class="metric-card-title">Sessions</h4>
                    </div>
                    <div class="metric-details">
                        <div class="metric-row">
                            <span class="metric-row-label">Active Sessions</span>
                            <span class="metric-row-value">{{ systemMetrics.sessions }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Log Files Section -->
            <div class="logs-section">
                <div class="logs-header">
                    <h4 class="logs-title">
                        <svg class="inline w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Log Files
                    </h4>
                    <div class="total-size">
                        <span class="total-label">Total Size:</span>
                        <span class="total-value">{{ systemMetrics.total_log_size_formatted }}</span>
                    </div>
                </div>

                <div v-if="systemMetrics.logs && systemMetrics.logs.length > 0" class="logs-container">
                    <div class="logs-table-wrapper">
                        <table class="logs-table">
                            <thead>
                                <tr>
                                    <th>File Name</th>
                                    <th class="text-right">Size</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="log in systemMetrics.logs" :key="log.filename" class="log-row">
                                    <td class="log-filename">
                                        <svg class="inline w-4 h-4 mr-2 text-theme-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                                        </svg>
                                        {{ log.filename }}
                                    </td>
                                    <td class="log-size text-right">
                                        <span class="size-badge" :class="getSizeBadgeClass(log.size)">
                                            {{ log.size_formatted }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div v-else class="no-logs">
                    <svg class="no-logs-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <p class="no-logs-text">No log files found</p>
                </div>
            </div>

            <!-- Timestamp -->
            <div class="metrics-footer">
                <span class="timestamp">
                    <svg class="inline w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    Last updated: {{ formatMetricsTimestamp(systemMetrics.timestamp) }}
                </span>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Chart from './Chart.vue';
import { useChartTheme } from '@/composables/useChartTheme.js';

const props = defineProps({
    latestHealth: Object,
    healthLogs: Array,
    systemMetrics: Object
});

const { statusColors } = useChartTheme();

const getUsageClass = (percentage) => {
    if (percentage >= 90) return 'usage--error';
    if (percentage >= 75) return 'usage--warning';
    return 'usage--success';
};

const formatTimestamp = (timestamp) => {
    if (!timestamp) return 'Never';
    const date = new Date(timestamp);
    const now = new Date();
    const diffMs = now - date;
    const diffMins = Math.floor(diffMs / 60000);

    if (diffMins < 1) return 'Just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    const diffHours = Math.floor(diffMins / 60);
    if (diffHours < 24) return `${diffHours}h ago`;
    return date.toLocaleDateString();
};

const formatMetricsTimestamp = (timestamp) => {
    if (!timestamp) return 'N/A';
    const date = new Date(timestamp);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
};

const getDatabaseStatusClass = (status) => {
    const statusLower = status?.toLowerCase() || '';
    if (statusLower === 'healthy') return 'status-healthy';
    if (statusLower === 'warning') return 'status-warning-badge';
    if (statusLower === 'error' || statusLower === 'unhealthy') return 'status-error';
    return 'status-unknown';
};

const getSizeBadgeClass = (size) => {
    if (size > 1048576) return 'size-large';
    if (size > 524288) return 'size-medium';
    return 'size-small';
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

/* System Metrics Section */
.system-metrics-section {
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid var(--border-secondary);
}

.metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
    margin-top: 16px;
    margin-bottom: 24px;
}

.metric-card {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
    transition: all 0.2s ease;
}

.metric-card:hover {
    border-color: var(--border-primary);
}

.metric-header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border-secondary);
}

.metric-icon {
    width: 20px;
    height: 20px;
    color: var(--text-accent);
    flex-shrink: 0;
}

.metric-card-title {
    margin: 0;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
}

.metric-details {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.metric-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.metric-row-label {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.metric-row-value {
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
}

.status-badge {
    padding: 3px 8px;
    border-radius: var(--radius-xs);
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.status-healthy {
    background: color-mix(in srgb, var(--status-success) 15%, transparent);
    color: var(--status-success);
    border: 1px solid color-mix(in srgb, var(--status-success) 30%, transparent);
}

.status-warning-badge {
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
    color: var(--status-warning);
    border: 1px solid color-mix(in srgb, var(--status-warning) 30%, transparent);
}

.status-error {
    background: color-mix(in srgb, var(--status-error) 15%, transparent);
    color: var(--status-error);
    border: 1px solid color-mix(in srgb, var(--status-error) 30%, transparent);
}

.status-unknown {
    background: color-mix(in srgb, var(--text-muted) 15%, transparent);
    color: var(--text-muted);
    border: 1px solid color-mix(in srgb, var(--text-muted) 30%, transparent);
}

/* Logs Section */
.logs-section {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.logs-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border-secondary);
}

.logs-title {
    margin: 0;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: center;
}

.total-size {
    display: flex;
    align-items: center;
    gap: 8px;
}

.total-label {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.total-value {
    font-size: var(--text-base);
    font-weight: 700;
    color: var(--text-accent);
    padding: 4px 12px;
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    border-radius: var(--radius-sm);
    border: 1px solid color-mix(in srgb, var(--text-accent) 20%, transparent);
}

.logs-container {
    overflow: visible;
}

.logs-table-wrapper {
    overflow-x: auto;
}

.logs-table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--text-xs);
}

.logs-table thead th {
    text-align: left;
    padding: 8px;
    color: var(--text-secondary);
    font-weight: 600;
    font-size: var(--text-xs);
    border-bottom: 1px solid var(--border-secondary);
}

.logs-table tbody td {
    padding: 10px 8px;
    border-bottom: 1px solid var(--border-secondary);
    color: var(--text-primary);
}

.log-row {
    transition: background 0.2s ease;
}

.log-row:hover {
    background: var(--bg-hover);
}

.log-filename {
    font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
    font-size: 12px;
    color: var(--text-primary);
}

.log-size {
    white-space: nowrap;
}

.size-badge {
    padding: 3px 10px;
    border-radius: var(--radius-xs);
    font-size: 11px;
    font-weight: 600;
}

.size-small {
    background: color-mix(in srgb, var(--status-success) 10%, transparent);
    color: var(--status-success);
}

.size-medium {
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--status-warning);
}

.size-large {
    background: color-mix(in srgb, var(--status-error) 10%, transparent);
    color: var(--status-error);
}

.no-logs {
    text-align: center;
    padding: 40px 20px;
}

.no-logs-icon {
    width: 48px;
    height: 48px;
    margin: 0 auto 12px;
    color: var(--text-secondary);
    opacity: 0.5;
}

.no-logs-text {
    margin: 0;
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.metrics-footer {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid var(--border-secondary);
    text-align: right;
}

.timestamp {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    display: inline-flex;
    align-items: center;
}

@media (max-width: 768px) {
    .metrics-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .logs-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .total-size {
        width: 100%;
        justify-content: space-between;
    }
}

@media (max-width: 480px) {
    .metric-card {
        padding: 12px;
    }

    .metric-row-value {
        font-size: var(--text-xs);
    }

    .total-value {
        font-size: var(--text-sm);
    }
}
</style>
