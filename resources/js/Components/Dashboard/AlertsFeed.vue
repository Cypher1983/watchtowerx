<template>
    <div class="alerts-feed">
        <h3 class="feed-title">Recent Alerts</h3>
        <div class="alerts-list">
            <div 
                v-for="alert in alerts" 
                :key="alert.id"
                class="alert-item"
                :class="alert.level"
            >
                <div class="alert-time">{{ alert.time }}</div>
                <div class="alert-message">{{ alert.message }}</div>
            </div>
        </div>
        <Link href="/recent-alerts" class="btn-alerts">
            View Recent Alerts
        </Link>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    alerts: {
        type: Array,
        default: () => [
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
        ]
    }
});
</script>

<style scoped>
.alerts-feed {
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    height: fit-content;
}

.feed-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #e6eef6;
    font-weight: 500;
}

.alerts-list {
    max-height: 440px;
    overflow: auto;
    margin-bottom: 12px;
}

.alert-item {
    display: flex;
    gap: 12px;
    padding: 10px;
    border-radius: 10px;
    align-items: flex-start;
    background: linear-gradient(90deg, rgba(255, 255, 255, 0.01), transparent);
    margin-bottom: 8px;
}

.alert-item:last-child {
    margin-bottom: 0;
}

.alert-time {
    font-size: 12px;
    color: #9aa4b2;
    min-width: 86px;
    flex-shrink: 0;
}

.alert-message {
    font-size: 13px;
    color: #e6eef6;
    line-height: 1.4;
}

.alert-item.critical .alert-message {
    border-left: 3px solid #ff7b7b;
    padding-left: 8px;
}

.alert-item.warning .alert-message {
    border-left: 3px solid #ffcc66;
    padding-left: 8px;
}

.alert-item.info .alert-message {
    border-left: 3px solid #6ee7b7;
    padding-left: 8px;
}

.btn-alerts {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: #0f1724;
    color: white;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background-color 0.3s ease;
    display: inline-block;
    width: 100%;
    text-align: center;
}

.btn-alerts:hover {
    background-color: #3b82f6;
}

/* Custom scrollbar */
.alerts-list::-webkit-scrollbar {
    width: 4px;
}

.alerts-list::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.05);
    border-radius: 2px;
}

.alerts-list::-webkit-scrollbar-thumb {
    background: rgba(110, 231, 183, 0.3);
    border-radius: 2px;
}

.alerts-list::-webkit-scrollbar-thumb:hover {
    background: rgba(110, 231, 183, 0.5);
}
</style>