<template>
    <Head title="Telegram Activity" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h2 class="dashboard-title">Telegram Activity</h2>
                    <div class="dashboard-subtitle">Recent Telegram notifications and activity</div>
                </div>
                <div class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
            </div>
        </template>

        <div class="dashboard-content">
            <div class="dashboard-grid">
                <div class="activity-section">
                    <div class="activity-card">
                        <h3 class="activity-card-title">Recent Activity</h3>
                        <div class="activity-list">
                            <div class="activity-item" v-for="activity in sampleActivity" :key="activity.id">
                                <div class="activity-time">{{ activity.time }}</div>
                                <div class="activity-message">{{ activity.message }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

// Sample data - you can replace this with real data from props
const sampleActivity = [
  {
    id: 1,
    time: '10:30',
    message: 'Alert sent to #ops: syncix.consulteaze.com (502) — dispatching'
  },
  {
    id: 2,
    time: '09:50',
    message: 'Summary: 1 critical, 2 warnings in last 24h'
  },
  {
    id: 3,
    time: '07:20',
    message: 'Daily digest: 12 sites checked — all but 1 OK'
  }
];

const lastUpdated = ref('');

onMounted(() => {
    updateTimestamp();
    setInterval(updateTimestamp, 60000);
});

function updateTimestamp() {
    lastUpdated.value = new Date().toLocaleString();
}
</script>

<style scoped>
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
    grid-template-columns: 1fr;
    gap: 16px;
}

.activity-section {
    grid-column: span 1;
}

.activity-card {
    background: #0b1220;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.activity-card-title {
    margin: 0 0 16px 0;
    font-size: 1.125rem;
    color: #e6eef6;
    font-weight: 600;
}

.activity-list {
    margin-bottom: 20px;
}

.activity-item {
    margin-bottom: 1rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    padding-bottom: 1rem;
}

.activity-item:last-child {
    border-bottom: none;
    margin-bottom: 0;
}

.activity-time {
    color: #9aa4b2;
    font-size: 0.875rem;
    margin-bottom: 0.5rem;
    font-weight: 500;
}

.activity-message {
    color: #e6eef6;
    font-size: 0.875rem;
    line-height: 1.5;
}

.activity-actions {
    padding-top: 16px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
}

.btn-back {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: #0f1724;
    color: white;
    padding: 0.6rem 1.2rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    display: inline-block;
}

.btn-back:hover {
    background-color: #3b82f6;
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
    
    .activity-card {
        padding: 16px;
    }
}
</style>