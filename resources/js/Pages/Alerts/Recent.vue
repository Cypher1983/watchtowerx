<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

// Sample data - in a real app, this would come from props
const alerts = [
    {
        id: 1,
        time: '10:29',
        message: 'Website syncix.consulteaze.com returned 502 (5xx) — Investigating',
        level: 'critical',
        timestamp: '2025-10-17 10:29:00'
    },
    {
        id: 2,
        time: '09:48',
        message: 'Email processing queue backlog increased to 4200',
        level: 'warning',
        timestamp: '2025-10-17 09:48:00'
    },
    {
        id: 3,
        time: '08:02',
        message: 'SSL certificate expiring for www.blackboardbi.com in 6 days',
        level: 'info',
        timestamp: '2025-10-17 08:02:00'
    },
    {
        id: 4,
        time: '03:17',
        message: 'Disk usage on mail-server reached 88%',
        level: 'warning',
        timestamp: '2025-10-17 03:17:00'
    },
    {
        id: 5,
        time: '02:45',
        message: 'Backup completed successfully for www.blackboardbi.com',
        level: 'info',
        timestamp: '2025-10-17 02:45:00'
    },
    {
        id: 6,
        time: '01:30',
        message: 'High CPU usage detected on web-server-01 (85%)',
        level: 'warning',
        timestamp: '2025-10-17 01:30:00'
    }
];
</script>

<template>
    <Head title="Recent Alerts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="alerts-header">
                <h2 class="alerts-title">Recent Alerts</h2>
                <div class="alerts-subtitle">Detailed view of all system alerts and notifications</div>
            </div>
        </template>

        <div class="alerts-content">
            <div class="alerts-container">
                <!-- Alert Statistics -->
                <div class="alert-stats">
                    <div class="stat-card critical">
                        <div class="stat-number">{{ alerts.filter(a => a.level === 'critical').length }}</div>
                        <div class="stat-label">Critical</div>
                    </div>
                    <div class="stat-card warning">
                        <div class="stat-number">{{ alerts.filter(a => a.level === 'warning').length }}</div>
                        <div class="stat-label">Warning</div>
                    </div>
                    <div class="stat-card info">
                        <div class="stat-number">{{ alerts.filter(a => a.level === 'info').length }}</div>
                        <div class="stat-label">Info</div>
                    </div>
                </div>

                <!-- Alerts List -->
                <div class="alerts-list-container">
                    <div class="alerts-list">
                        <div 
                            v-for="alert in alerts" 
                            :key="alert.id"
                            class="alert-card"
                            :class="alert.level"
                        >
                            <div class="alert-indicator" :class="alert.level"></div>
                            <div class="alert-content">
                                <div class="alert-header">
                                    <span class="alert-time">{{ alert.time }}</span>
                                    <span class="alert-level" :class="alert.level">{{ alert.level.toUpperCase() }}</span>
                                </div>
                                <div class="alert-message">{{ alert.message }}</div>
                                <div class="alert-timestamp">{{ alert.timestamp }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Back Button -->
                <div class="back-section">
                    <Link :href="route('dashboard')" class="back-button">
                        ← Back to Dashboard
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.alerts-header {
    margin-bottom: 0;
}

.alerts-title {
    color: var(--text-primary);
    font-size: 1.5rem;
    font-weight: 600;
    margin: 0;
}

.alerts-subtitle {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.alerts-content {
    max-width: 1600px;
    margin: 20px auto;
    padding: 20px;
}

.alerts-container {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

.alert-stats {
    display: flex;
    gap: 16px;
    justify-content: center;
}

.stat-card {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    border: 2px solid transparent;
    min-width: 120px;
}

.stat-card.critical {
    border-color: rgba(255, 123, 123, 0.3);
}

.stat-card.warning {
    border-color: rgba(255, 204, 102, 0.3);
}

.stat-card.info {
    border-color: rgba(110, 231, 183, 0.3);
}

.stat-number {
    font-size: 2rem;
    font-weight: 700;
    color: var(--text-primary);
    margin-bottom: 4px;
}

.stat-label {
    font-size: 0.875rem;
    color: var(--text-secondary);
    font-weight: 500;
}

.alerts-list-container {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.alerts-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.alert-card {
    display: flex;
    background: rgba(255, 255, 255, 0.02);
    border-radius: 10px;
    padding: 16px;
    transition: all 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.05);
}

.alert-card:hover {
    background: rgba(255, 255, 255, 0.05);
    transform: translateY(-1px);
}

.alert-indicator {
    width: 4px;
    border-radius: 2px;
    margin-right: 16px;
    flex-shrink: 0;
}

.alert-indicator.critical {
    background: #ff7b7b;
}

.alert-indicator.warning {
    background: #ffcc66;
}

.alert-indicator.info {
    background: #6ee7b7;
}

.alert-content {
    flex: 1;
}

.alert-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.alert-time {
    font-size: 0.875rem;
    color: var(--text-secondary);
    font-weight: 500;
}

.alert-level {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 12px;
    text-transform: uppercase;
}

.alert-level.critical {
    background: rgba(255, 123, 123, 0.2);
    color: #ff7b7b;
}

.alert-level.warning {
    background: rgba(255, 204, 102, 0.2);
    color: #ffcc66;
}

.alert-level.info {
    background: rgba(110, 231, 183, 0.2);
    color: #6ee7b7;
}

.alert-message {
    font-size: 1rem;
    color: var(--text-primary);
    line-height: 1.5;
    margin-bottom: 6px;
}

.alert-timestamp {
    font-size: 0.8125rem;
    color: var(--text-secondary);
}

.back-section {
    text-align: center;
}

.back-button {
    display: inline-block;
    background: var(--bg-card);
    color: var(--text-primary);
    padding: 12px 24px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    transition: all 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.back-button:hover {
    background: #3b82f6;
    transform: translateY(-1px);
}

@media (max-width: 768px) {
    .alerts-content {
        padding: 12px;
        margin: 12px auto;
    }
    
    .alert-stats {
        flex-direction: column;
    }
    
    .stat-card {
        min-width: auto;
    }
    
    .alert-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    
    .alert-card {
        padding: 12px;
    }
}
</style>