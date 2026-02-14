<template>
    <div class="health-matrix">
        <h3 class="section-title">System Health Matrix (Last Update: {{ formatTimestamp(latestHealth.timestamp) }})</h3>

        <!-- Current Health Status -->
        <div v-if="latestHealth" class="current-health">
            <div class="health-grid">
                <div class="health-metric">
                    <div class="metric-label">CPU Usage</div>
                    <div class="metric-value" :class="getUsageColor(latestHealth.cpu_usage)">
                        {{ latestHealth.cpu_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.cpu_usage + '%' }" :class="getUsageColor(latestHealth.cpu_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">RAM Usage</div>
                    <div class="metric-value" :class="getUsageColor(latestHealth.ram_usage)">
                        {{ latestHealth.ram_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.ram_usage + '%' }" :class="getUsageColor(latestHealth.ram_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">Disk Usage</div>
                    <div class="metric-value" :class="getUsageColor(latestHealth.disk_usage)">
                        {{ latestHealth.disk_usage.toFixed(1) }}%
                    </div>
                    <div class="metric-bar">
                        <div class="bar-fill" :style="{ width: latestHealth.disk_usage + '%' }" :class="getUsageColor(latestHealth.disk_usage)"></div>
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">Failed Jobs</div>
                    <div class="metric-value" :class="latestHealth.failed_jobs > 0 ? 'text-red-400' : 'text-green-400'">
                        {{ latestHealth.failed_jobs }}
                    </div>
                </div>

                <div class="health-metric">
                    <div class="metric-label">Avg Response Time</div>
                    <div class="metric-value">
                        {{ latestHealth.avg_response_time ? latestHealth.avg_response_time + 'ms' : 'N/A' }}
                    </div>
                </div>

                <!-- <div class="health-metric">
                    <div class="metric-label">Last Update</div>
                    <div class="metric-value text-muted">
                        {{ formatTimestamp(latestHealth.timestamp) }}
                    </div>
                </div> -->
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
            <!-- <div class="no-data-icon">
                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
            </div> -->
            <p class="no-data-text">No health data received from beacon yet</p>
            <p class="no-data-subtext">Beacon monitoring must be enabled for this system</p>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Chart from './Chart.vue';

const props = defineProps({
    latestHealth: Object,
    healthLogs: Array
});

const getUsageColor = (percentage) => {
    if (percentage >= 90) return 'text-red-400';
    if (percentage >= 75) return 'text-yellow-400';
    return 'text-green-400';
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

const healthChartData = computed(() => {
    if (!props.healthLogs || props.healthLogs.length === 0) return { labels: [], datasets: [] };

    const labels = props.healthLogs.map(log => log.timestamp).reverse();
    const cpuData = props.healthLogs.map(log => log.cpu_usage).reverse();
    const ramData = props.healthLogs.map(log => log.ram_usage).reverse();
    const diskData = props.healthLogs.map(log => log.disk_usage).reverse();

    return {
        labels,
        datasets: [
            {
                label: 'CPU %',
                data: cpuData,
                borderColor: 'rgb(239, 68, 68)',
                backgroundColor: 'rgba(239, 68, 68, 0.1)',
                tension: 0.3,
                pointRadius: 4
            },
            {
                label: 'RAM %',
                data: ramData,
                borderColor: 'green',
                backgroundColor: 'rgba(0, 128, 0, 0.1)',
                tension: 0.3,
                pointRadius: 4
            },
            {
                label: 'Disk %',
                data: diskData,
                borderColor: 'red',
                backgroundColor: 'rgba(239, 68, 68, 0.1)',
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
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px #04080f99;
    overflow-x: auto;
    border: 1px solid var(--border-primary);
}

.section-title {
    margin: 0 0 8px;
    font-size: 14px;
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
    border-radius: 10px;
    border: 1px solid var(--border-primary);
    padding: 12px;
}

.metric-label {
    font-size: 12px;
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

.metric-bar {
    height: 4px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 2px;
    overflow: hidden;
}

.bar-fill {
    height: 100%;
    transition: width 0.3s ease;
}

.bar-fill.text-green-400 { background: rgb(34, 197, 94); }
.bar-fill.text-yellow-400 { background: rgb(245, 158, 11); }
.bar-fill.text-red-400 { background: rgb(239, 68, 68); }

.health-history {
    margin-top: 24px;
}

.subsection-title {
    color: rgb(230, 238, 246);
    font-size: 1rem;
    font-weight: 500;
    margin-bottom: 12px;
}

.no-health-data {
    text-align: center;
    padding: 40px 20px;
}

.no-data-icon {
    color: rgb(154, 164, 178);
    margin-bottom: 16px;
}

.no-data-text {
    color: rgb(230, 238, 246);
    font-size: 1.125rem;
    font-weight: 500;
    margin-bottom: 8px;
}

.no-data-subtext {
    color: rgb(154, 164, 178);
    font-size: 0.875rem;
}

.text-muted {
    color: rgb(154, 164, 178);
}
</style>