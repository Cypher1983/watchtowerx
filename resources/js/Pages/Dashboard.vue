<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import SummaryCards from '@/Components/Dashboard/SummaryCards.vue';
import Chart from '@/Components/Dashboard/Chart.vue';
import AlertsFeed from '@/Components/Dashboard/AlertsFeed.vue';
import TelegramPanel from '@/Components/Dashboard/TelegramPanel.vue';
import SystemHealth from '@/Components/Dashboard/SystemHealth.vue';
import { ref, onMounted } from 'vue';

// Sample data - in a real app, this would come from props or API calls
const summaryData = ref({
    sitesCount: 12,
    sitesCountDelta: '+2 this week',
    emailsToday: '8,420',
    emailsDelta: '+6% vs yesterday',
    uptimeAvg: '99.92%',
    uptimeDelta: 'Stable',
    activeAlerts: 3,
    criticalAlerts: 2
});

const alerts = ref([
    {
        id: 1,
        time: '10:29',
        message: 'Website syncix.consulteaze.com returned 502 (5xx) — Investigating',
        level: 'critical'
    },
    {
        id: 2,
        time: '09:48',
        message: 'Email processing queue backlog increased to 4200',
        level: 'warning'
    },
    {
        id: 3,
        time: '08:02',
        message: 'SSL certificate expiring for www.blackboardbi.com in 6 days',
        level: 'info'
    },
    {
        id: 4,
        time: '03:17',
        message: 'Disk usage on mail-server reached 88%',
        level: 'warning'
    }
]);

const telegramActivities = ref([
    {
        id: 1,
        time: '10:30',
        text: 'Alert sent to #ops: syncix.consulteaze.com (502) — dispatching'
    },
    {
        id: 2,
        time: '09:50',
        text: 'Summary: 1 critical, 2 warnings in last 24h'
    },
    {
        id: 3,
        time: '07:20',
        text: 'Daily digest: 12 sites checked — all but 1 OK'
    }
]);

const systemsHealth = ref([
    {
        id: 1,
        name: 'syncix.consulteaze.com',
        lastCheck: '10:29',
        uptime: '99.94%',
        errors: 12,
        status: 'down',
        notes: 'Intermittent 5xx'
    },
    {
        id: 2,
        name: 'www.blackboardbi.com',
        lastCheck: '10:28',
        uptime: '99.98%',
        errors: 1,
        status: 'up',
        notes: 'OK'
    },
    {
        id: 3,
        name: 'www.360Solution.com',
        lastCheck: '10:12',
        uptime: '99.70%',
        errors: 34,
        status: 'up',
        notes: 'Queue growth'
    },
    {
        id: 4,
        name: 'www.raprod.com',
        lastCheck: '09:58',
        uptime: '99.99%',
        errors: 0,
        status: 'up',
        notes: 'OK'
    }
]);

// Chart data
const uptimeChartData = ref({
    labels: [],
    datasets: [{
        label: 'Uptime %',
        data: [],
        fill: true,
        tension: 0.3,
        pointRadius: 2
    }]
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

onMounted(() => {
    // Generate sample data
    generateSampleData();
    updateTimestamp();
    
    // Update timestamp every minute
    setInterval(updateTimestamp, 60000);
});

function generateSampleData() {
    // Generate uptime data (last 30 days)
    const uptimeData = Array.from({length: 30}, () => 99 + Math.round(Math.random() * 80) / 100);
    const uptimeDays = Array.from({length: 30}, (_, i) => {
        const d = new Date();
        d.setDate(d.getDate() - (29 - i));
        return d.toLocaleDateString();
    });
    
    uptimeChartData.value = {
        labels: uptimeDays,
        datasets: [{
            label: 'Uptime %',
            data: uptimeData,
            fill: true,
            tension: 0.3,
            pointRadius: 2
        }]
    };

    // Generate errors data (last 14 days)
    const errorsData = Array.from({length: 14}, () => Math.floor(Math.random() * 50));
    const errorsDays = Array.from({length: 14}, (_, i) => {
        const d = new Date();
        d.setDate(d.getDate() - (13 - i));
        return d.toLocaleDateString();
    });
    
    errorsChartData.value = {
        labels: errorsDays,
        datasets: [{
            label: 'Errors',
            data: errorsData,
            barThickness: 18
        }]
    };

    // Generate email processing data (last 24 hours)
    const emailsData = Array.from({length: 24}, () => Math.floor(200 + Math.random() * 800));
    const hours = Array.from({length: 24}, (_, i) => (i < 10 ? '0' + i : '' + i) + ':00');
    
    emailsChartData.value = {
        labels: hours,
        datasets: [{
            label: 'Emails/hr',
            data: emailsData,
            tension: 0.3,
            pointRadius: 1
        }]
    };
}

function updateTimestamp() {
    lastUpdated.value = new Date().toLocaleString();
}
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h2 class="dashboard-title">Dashboard</h2>
                    <div class="dashboard-subtitle">Overview of websites, email processing and notifications</div>
                </div>
                <div class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
            </div>
        </template>

        <div class="dashboard-content">
            <div class="dashboard-grid">
                <!-- Summary Cards -->
                <div class="summary-section">
                    <SummaryCards :data="summaryData" />
                </div>

                <!-- Charts Section -->
                <section class="charts-section">
                    <Chart 
                        chart-id="uptimeChart"
                        title="Uptime % (last 30 days)"
                        type="line"
                        :data="uptimeChartData"
                        :width="800"
                        :height="120"
                        :options="{ scales: { y: { beginAtZero: false } } }"
                        class="large-chart"
                    />

                    <div class="chart-row">
                        <Chart 
                            chart-id="errorsChart"
                            title="Error Counts (Last 14 days)"
                            type="bar"
                            :data="errorsChartData"
                            :width="375"
                            :height="140"
                        />
                        <Chart 
                            chart-id="emailsChart"
                            title="Email Processing (hourly)"
                            type="line"
                            :data="emailsChartData"
                            :width="375"
                            :height="140"
                        />
                    </div>
                </section>

                <!-- Feeds Section -->
                <aside class="feeds-section">
                    <AlertsFeed :alerts="alerts" />
                    <TelegramPanel :activities="telegramActivities" />
                </aside>

                <!-- System Health Table -->
                <SystemHealth :systems="systemsHealth" />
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

.dashboard-meta {
    color: #9aa4b2;
    font-size: 0.8125rem;
}

.dashboard-content {
    max-width: 1280px;
    margin: 0 auto;
    padding: 20px;
    background: transparent;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 16px;
}

.summary-section {
    grid-column: span 12;
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.charts-section {
    grid-column: span 8;
    display: grid;
    grid-template-rows: 1fr 260px;
    gap: 12px;
}

.chart-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.large-chart {
    grid-column: span 2;
}

.feeds-section {
    grid-column: span 4;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

/* Responsive design */
@media (max-width: 1000px) {
    .charts-section {
        grid-column: span 12;
    }
    
    .feeds-section {
        grid-column: span 12;
    }
    
    .chart-row {
        grid-template-columns: 1fr;
    }
    
    .large-chart {
        grid-column: auto;
    }
}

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
    
    .dashboard-grid {
        gap: 12px;
    }
}
</style>
