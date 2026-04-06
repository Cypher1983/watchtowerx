<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

// Sample data - in a real app, this would come from props
const activities = [
    {
        id: 1,
        time: '10:30',
        text: 'Alert sent to #ops: syncix.consulteaze.com (502) — dispatching',
        type: 'alert',
        timestamp: '2025-10-17 10:30:00',
        channel: '#ops'
    },
    {
        id: 2,
        time: '09:50',
        text: 'Summary: 1 critical, 2 warnings in last 24h',
        type: 'summary',
        timestamp: '2025-10-17 09:50:00',
        channel: '#monitoring'
    },
    {
        id: 3,
        time: '07:20',
        text: 'Daily digest: 12 sites checked — all but 1 OK',
        type: 'digest',
        timestamp: '2025-10-17 07:20:00',
        channel: '#daily-reports'
    },
    {
        id: 4,
        time: '05:15',
        text: 'Backup notification: All systems backed up successfully',
        type: 'notification',
        timestamp: '2025-10-17 05:15:00',
        channel: '#backups'
    },
    {
        id: 5,
        time: '03:45',
        text: 'Performance alert: Response time increased for www.blackboardbi.com',
        type: 'alert',
        timestamp: '2025-10-17 03:45:00',
        channel: '#performance'
    },
    {
        id: 6,
        time: '02:00',
        text: 'Scheduled maintenance reminder: Server maintenance in 6 hours',
        type: 'reminder',
        timestamp: '2025-10-17 02:00:00',
        channel: '#maintenance'
    }
];
</script>

<template>
    <Head title="Telegram Activity" />

    <AuthenticatedLayout>
        <template #header>
            <div class="activity-header">
                <h2 class="activity-title">Telegram Activity</h2>
                <div class="activity-subtitle">Real-time notifications and alerts sent via Telegram</div>
            </div>
        </template>

        <div class="activity-content">
            <div class="activity-container">
                <!-- Activity Statistics -->
                <div class="activity-stats">
                    <div class="stat-card">
                        <div class="stat-number">{{ activities.length }}</div>
                        <div class="stat-label">Total Messages</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">{{ activities.filter(a => a.type === 'alert').length }}</div>
                        <div class="stat-label">Alerts Sent</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number">{{ new Set(activities.map(a => a.channel)).size }}</div>
                        <div class="stat-label">Channels</div>
                    </div>
                </div>

                <!-- Activity Feed -->
                <div class="activity-feed-container">
                    <h3 class="feed-title">Recent Activity</h3>
                    <div class="activity-feed">
                        <div 
                            v-for="activity in activities" 
                            :key="activity.id"
                            class="activity-item"
                            :class="activity.type"
                        >
                            <div class="activity-icon" :class="activity.type">
                                <svg v-if="activity.type === 'alert'" class="icon" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                                </svg>
                                <svg v-else-if="activity.type === 'summary'" class="icon" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"/>
                                    <path fill-rule="evenodd" d="M4 5a2 2 0 012-2v1a1 1 0 102 0V3h4v1a1 1 0 102 0V3a2 2 0 012 2v6a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm2.5 7a1.5 1.5 0 100-3 1.5 1.5 0 000 3zm2.45-1.5a1.5 1.5 0 103 0 1.5 1.5 0 00-3 0z" clip-rule="evenodd"/>
                                </svg>
                                <svg v-else class="icon" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                                </svg>
                            </div>
                            <div class="activity-content">
                                <div class="activity-header">
                                    <div class="activity-meta">
                                        <span class="activity-time">{{ activity.time }}</span>
                                        <span class="activity-channel">{{ activity.channel }}</span>
                                    </div>
                                    <span class="activity-type" :class="activity.type">{{ activity.type }}</span>
                                </div>
                                <div class="activity-message">{{ activity.text }}</div>
                                <div class="activity-timestamp">{{ activity.timestamp }}</div>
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
.activity-header {
    margin-bottom: 0;
}

.activity-title {
    color: var(--text-primary);
    font-size: 1.5rem;
    font-weight: 600;
    margin: 0;
}

.activity-subtitle {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin-top: 0.25rem;
}

.activity-content {
    max-width: 1600px;
    margin: 20px auto;
    padding: 20px;
}

.activity-container {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

.activity-stats {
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
    border: 2px solid rgba(110, 231, 183, 0.2);
    min-width: 120px;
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

.activity-feed-container {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.feed-title {
    margin: 0 0 16px 0;
    font-size: 1.125rem;
    color: var(--text-primary);
    font-weight: 600;
}

.activity-feed {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.activity-item {
    display: flex;
    background: rgba(255, 255, 255, 0.02);
    border-radius: 10px;
    padding: 16px;
    transition: all 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.05);
}

.activity-item:hover {
    background: rgba(255, 255, 255, 0.05);
    transform: translateY(-1px);
}

.activity-icon {
    width: 40px;
    height: 40px;
    border-radius: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 16px;
    flex-shrink: 0;
}

.activity-icon.alert {
    background: rgba(255, 123, 123, 0.2);
    color: #ff7b7b;
}

.activity-icon.summary {
    background: rgba(110, 231, 183, 0.2);
    color: #6ee7b7;
}

.activity-icon.digest {
    background: rgba(59, 130, 246, 0.2);
    color: #3b82f6;
}

.activity-icon.notification {
    background: rgba(168, 85, 247, 0.2);
    color: #a855f7;
}

.activity-icon.reminder {
    background: rgba(255, 204, 102, 0.2);
    color: #ffcc66;
}

.icon {
    width: 20px;
    height: 20px;
}

.activity-content {
    flex: 1;
}

.activity-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
}

.activity-meta {
    display: flex;
    gap: 12px;
    align-items: center;
}

.activity-time {
    font-size: 0.875rem;
    color: var(--text-secondary);
    font-weight: 500;
}

.activity-channel {
    font-size: 0.8125rem;
    color: var(--primary);
    background: rgba(110, 231, 183, 0.1);
    padding: 2px 6px;
    border-radius: 10px;
    font-weight: 500;
}

.activity-type {
    font-size: 0.75rem;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 12px;
    text-transform: uppercase;
}

.activity-type.alert {
    background: rgba(255, 123, 123, 0.2);
    color: #ff7b7b;
}

.activity-type.summary {
    background: rgba(110, 231, 183, 0.2);
    color: #6ee7b7;
}

.activity-type.digest {
    background: rgba(59, 130, 246, 0.2);
    color: #3b82f6;
}

.activity-type.notification {
    background: rgba(168, 85, 247, 0.2);
    color: #a855f7;
}

.activity-type.reminder {
    background: rgba(255, 204, 102, 0.2);
    color: #ffcc66;
}

.activity-message {
    font-size: 1rem;
    color: var(--text-primary);
    line-height: 1.5;
    margin-bottom: 6px;
}

.activity-timestamp {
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
    .activity-content {
        padding: 12px;
        margin: 12px auto;
    }
    
    .activity-stats {
        flex-direction: column;
    }
    
    .stat-card {
        min-width: auto;
    }
    
    .activity-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    
    .activity-meta {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    
    .activity-item {
        padding: 12px;
    }
    
    .activity-icon {
        width: 32px;
        height: 32px;
        margin-right: 12px;
    }
    
    .icon {
        width: 16px;
        height: 16px;
    }
}
</style>