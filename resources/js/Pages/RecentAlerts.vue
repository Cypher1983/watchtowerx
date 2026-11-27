<template>
    <Head title="Recent Alerts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Recent Alerts</h1>
                    <div class="dashboard-subtitle">Detailed view of recent system alerts</div>
                </div>
                <div class="dashboard-meta">Last Updated: {{ lastUpdated }}</div>
            </div>
            <AlertsTabs />
        </template>

        <div class="dashboard-content">
            <div class="dashboard-grid">
                <div class="alerts-section">
                    <div class="alerts-card">
                        <h3 class="alerts-card-title">System Alerts</h3>
                        <div class="alerts-list">
                            <div 
                                class="alert-item"
                                :class="getAlertClass(alert)"
                                v-for="alert in alerts"
                                :key="alert.id"
                            >
                                <div class="alert-time">
                                    {{ formatTime(alert.created_at) }}
                                    <span v-if="alert.system"> · {{ alert.system.name }}</span>
                                </div>
                                <div class="alert-message">{{ alert.message }}</div>
                                <div class="alert-indicator" :class="getAlertClass(alert)"></div>
                            </div>
                            <p v-if="!alerts.length" class="alert-message">No alerts yet.</p>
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
import AlertsTabs from '@/Components/AlertsTabs.vue';
import { Head } from '@inertiajs/vue3';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

defineProps({
    alerts: { type: Array, default: () => [] },
});

const lastUpdated = ref('');

onMounted(() => {
    lastUpdated.value = formatDateTime(new Date(), { seconds: true });
});

function formatTime(timestamp) {
    return formatDateTime(timestamp);
}

// Stored as Critical / Warning / Info; the styles use lowercase levels.
function getAlertClass(alert) {
    return `alert-${(alert.alert_type ?? 'info').toLowerCase()}`;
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
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.dashboard-meta {
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.dashboard-content {
    max-width: 1600px;
    margin: 0 auto;
    padding: 20px;
    background: transparent;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}

.alerts-section {
    grid-column: span 1;
}

.alerts-card {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.alerts-card-title {
    margin: 0 0 16px 0;
    font-size: 1.125rem;
    color: var(--text-primary);
    font-weight: 600;
}

.alerts-list {
    margin-bottom: 20px;
}

.alert-item {
    position: relative;
    margin-bottom: 1rem;
    border-bottom: 1px solid var(--border-primary);
    padding-bottom: 1rem;
    padding-left: 16px;
}

.alert-item:last-child {
    border-bottom: none;
    margin-bottom: 0;
}

.alert-time {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-bottom: 0.5rem;
    font-weight: 500;
}

.alert-message {
    color: var(--text-primary);
    font-size: 0.875rem;
    line-height: 1.5;
}

.alert-indicator {
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    width: 4px;
    border-radius: 2px;
}

.alert-indicator.alert-critical {
    background-color: var(--status-error);
}

.alert-indicator.alert-warning {
    background-color: var(--status-warning);
}

.alert-indicator.alert-info {
    background-color: var(--status-info);
}

.alert-item.alert-critical .alert-message {
    border-left: 3px solid var(--status-error);
    padding-left: 12px;
    margin-left: 8px;
}

.alert-item.alert-warning .alert-message {
    border-left: 3px solid var(--status-warning);
    padding-left: 12px;
    margin-left: 8px;
}

.alert-item.alert-info .alert-message {
    border-left: 3px solid var(--status-info);
    padding-left: 12px;
    margin-left: 8px;
}

.alerts-actions {
    padding-top: 16px;
    border-top: 1px solid var(--border-primary);
}

.btn-back {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: var(--bg-secondary);
    color: var(--text-primary);
    padding: 0.6rem 1.2rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    display: inline-block;
}

.btn-back:hover {
    background-color: var(--status-info);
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
    
    .alerts-card {
        padding: 16px;
    }
    
    .alert-item {
        padding-left: 12px;
    }
    
    .alert-item.alert-critical .alert-message,
    .alert-item.alert-warning .alert-message,
    .alert-item.alert-info .alert-message {
        margin-left: 4px;
        padding-left: 8px;
    }
}
</style>