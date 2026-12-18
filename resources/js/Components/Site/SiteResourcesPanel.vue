<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Chart from '@/Components/Dashboard/Chart.vue';
import { useChartTheme } from '@/composables/useChartTheme.js';
import { useDateTime } from '@/composables/useDateTime.js';

// The Resources tab: a site's BeaconX history over a day, a week or a month
// (SiteResourceService), with peaks, reboots and uptime. Longer windows come
// as hourly summaries (source "hourly"), the last day as sampled reports.
const props = defineProps({
    // { days, windows, source, from, to, points: [{ at, cpu, ram, disk, pending_jobs, failed_jobs, sessions, response_ms, db_latency_ms, db_connections_pct, rx_bps, tx_bps }], reboots, uptime_seconds, reported_at, peaks }
    resources: { type: Object, required: true },
});

const { formatDateTime, formatTime, formatRelative } = useDateTime();
const { statusColors, primaryColors, secondaryColors } = useChartTheme();

const loading = ref(false);
const choose = (days) => {
    if (days === props.resources.days || loading.value) return;
    loading.value = true;
    router.reload({
        only: ['siteResources'],
        data: { resources_days: days },
        onFinish: () => { loading.value = false; },
    });
};

const points = computed(() => props.resources.points ?? []);
const hasPoints = computed(() => points.value.length > 0);
const has = (key) => points.value.some((point) => point[key] !== null && point[key] !== undefined);

const labels = computed(() => points.value.map((point) => (props.resources.days > 1
    ? formatDateTime(point.at)
    : formatTime(point.at))));

const line = (label, key, colour, extra = {}) => ({
    label,
    data: points.value.map((point) => point[key]),
    borderColor: colour.solid,
    backgroundColor: colour.fill,
    pointRadius: 0,
    pointHitRadius: 6,
    borderWidth: 2,
    tension: 0.25,
    spanGaps: true,
    ...extra,
});

const baseOptions = (yTick, extraY = {}) => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: { legend: { display: true, position: 'top' } },
    scales: {
        x: { ticks: { autoSkip: true, maxTicksLimit: 8 } },
        y: { beginAtZero: true, ticks: { callback: yTick }, ...extraY },
    },
});

const usageData = computed(() => ({
    labels: labels.value,
    datasets: [
        line('CPU %', 'cpu', statusColors.value.error),
        line('RAM %', 'ram', statusColors.value.info),
        line('Disk %', 'disk', statusColors.value.warning),
    ],
}));
const usageOptions = baseOptions((value) => `${value}%`, { max: 100 });

const queueData = computed(() => ({
    labels: labels.value,
    datasets: [
        line('Pending jobs', 'pending_jobs', primaryColors.value),
        line('Failed jobs', 'failed_jobs', statusColors.value.error),
    ],
}));
const queueOptions = baseOptions((value) => (Number.isInteger(value) ? value : null));

const timingData = computed(() => ({
    labels: labels.value,
    datasets: [
        ...(has('response_ms') ? [line('Response time (ms)', 'response_ms', primaryColors.value)] : []),
        ...(has('db_latency_ms') ? [line('Database latency (ms)', 'db_latency_ms', statusColors.value.warning)] : []),
    ],
}));
const timingOptions = baseOptions((value) => `${value} ms`);

const formatRate = (bytesPerSecond) => {
    if (bytesPerSecond === null || bytesPerSecond === undefined) return '—';
    const units = ['B/s', 'KB/s', 'MB/s', 'GB/s'];
    let value = bytesPerSecond;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit += 1;
    }
    return `${value.toFixed(value >= 10 || unit === 0 ? 0 : 1)} ${units[unit]}`;
};

const networkData = computed(() => ({
    labels: labels.value,
    datasets: [
        line('Received', 'rx_bps', statusColors.value.success),
        line('Sent', 'tx_bps', secondaryColors.value),
    ],
}));
const networkOptions = baseOptions((value) => formatRate(value));

const formatUptime = (seconds) => {
    if (seconds === null || seconds === undefined) return '—';
    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    if (days > 0) return `${days} d ${hours} h`;
    const minutes = Math.floor((seconds % 3600) / 60);
    return hours > 0 ? `${hours} h ${minutes} min` : `${minutes} min`;
};

const PEAKS = [
    { key: 'cpu', label: 'CPU', format: (v) => `${v}%` },
    { key: 'ram', label: 'RAM', format: (v) => `${v}%` },
    { key: 'disk', label: 'Disk', format: (v) => `${v}%` },
    { key: 'response_ms', label: 'Response time', format: (v) => `${v} ms` },
    { key: 'db_latency_ms', label: 'Database latency', format: (v) => `${v} ms` },
    { key: 'pending_jobs', label: 'Pending jobs', format: (v) => String(v) },
];
const peaks = computed(() => PEAKS
    .map((peak) => ({ ...peak, value: props.resources.peaks?.[peak.key] ?? null }))
    .filter((peak) => peak.value));

const windowLabel = (days) => (days === 1 ? '24 hours' : `${days} days`);
</script>

<template>
    <div class="site-resources">
        <header class="resources-header">
            <div class="resources-switch" role="group" aria-label="Period">
                <button
                    v-for="days in resources.windows"
                    :key="days"
                    type="button"
                    class="resources-switch__button"
                    :class="{ 'is-active': resources.days === days }"
                    :aria-pressed="resources.days === days"
                    :disabled="loading"
                    @click="choose(days)"
                >{{ windowLabel(days) }}</button>
            </div>
            <p class="resources-facts">
                <span>Uptime <strong>{{ formatUptime(resources.uptime_seconds) }}</strong></span>
                <span v-if="resources.reported_at" :title="formatDateTime(resources.reported_at)">Last report {{ formatRelative(resources.reported_at) }}</span>
                <span>
                    {{ resources.reboots.length === 0 ? 'No restarts' : `${resources.reboots.length} ${resources.reboots.length === 1 ? 'restart' : 'restarts'}` }}
                    in the last {{ windowLabel(resources.days) }}
                </span>
                <span v-if="resources.source === 'hourly'">Hourly averages; peaks are the highest single report</span>
            </p>
        </header>

        <p v-if="!hasPoints" class="resources-empty">
            No BeaconX reports in the last {{ windowLabel(resources.days) }}.
        </p>

        <template v-else>
            <ul v-if="resources.reboots.length" class="resources-reboots">
                <li v-for="at in resources.reboots" :key="at">Restarted {{ formatDateTime(at) }}</li>
            </ul>

            <dl v-if="peaks.length" class="resources-peaks">
                <div v-for="peak in peaks" :key="peak.key" class="resources-peak">
                    <dt>Peak {{ peak.label.toLowerCase() }}</dt>
                    <dd>
                        {{ peak.format(peak.value.value) }}
                        <span :title="formatDateTime(peak.value.at)">{{ formatRelative(peak.value.at) }}</span>
                    </dd>
                </div>
            </dl>

            <div class="resources-charts">
                <Chart chart-id="resourcesUsage" title="CPU, RAM and disk" type="line" :data="usageData" :options="usageOptions" :height="220" :loading="loading" />
                <Chart v-if="has('pending_jobs') || has('failed_jobs')" chart-id="resourcesQueue" title="Job queue" type="line" :data="queueData" :options="queueOptions" :height="220" :loading="loading" />
                <Chart v-if="timingData.datasets.length" chart-id="resourcesTiming" title="Response time and database latency" type="line" :data="timingData" :options="timingOptions" :height="220" :loading="loading" />
                <Chart v-if="has('rx_bps') || has('tx_bps')" chart-id="resourcesNetwork" title="Network traffic" type="line" :data="networkData" :options="networkOptions" :height="220" :loading="loading" />
            </div>
        </template>
    </div>
</template>

<style scoped>
.site-resources {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.resources-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.resources-switch {
    display: inline-flex;
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-sm);
    overflow: hidden;
}

.resources-switch__button {
    padding: 6px 12px;
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.resources-switch__button.is-active {
    background: var(--surface-strong);
    color: var(--text-primary);
    font-weight: 600;
}

.resources-facts {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 16px;
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.resources-facts strong {
    color: var(--text-primary);
}

.resources-empty {
    color: var(--text-secondary);
    font-size: var(--text-sm);
}

.resources-reboots {
    font-size: var(--text-sm);
    color: var(--status-warning);
}

.resources-peaks {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 8px;
}

.resources-peak {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 10px 12px;
}

.resources-peak dt {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.resources-peak dd {
    font-size: var(--text-base);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    flex-direction: column;
}

.resources-peak dd span {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.resources-charts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
    gap: 16px;
}
</style>
