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
    background: var(--bg-card);
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    height: fit-content;
}

.feed-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: var(--text-primary);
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
    color: var(--text-secondary);
    min-width: 86px;
    flex-shrink: 0;
}

.alert-message {
    font-size: 13px;
    color: var(--text-primary);
    line-height: 1.4;
}

.alert-item.critical .alert-message {
    border-left: 3px solid var(--status-error);
    padding-left: 8px;
}

.alert-item.warning .alert-message {
    border-left: 3px solid var(--status-warning);
    padding-left: 8px;
}

.alert-item.info .alert-message {
    border-left: 3px solid var(--status-info);
    padding-left: 8px;
}

.btn-alerts {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: var(--bg-secondary);
    color: var(--text-primary);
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
    background-color: var(--status-info);
}

/* Custom scrollbar */
.alerts-list::-webkit-scrollbar {
    width: 4px;
}

.alerts-list::-webkit-scrollbar-track {
    background: var(--border-secondary);
    border-radius: 2px;
}

.alerts-list::-webkit-scrollbar-thumb {
    background: rgba(110, 231, 183, 0.3);
    border-radius: 2px;
}

.alerts-list::-webkit-scrollbar-thumb:hover {
    background: rgba(110, 231, 183, 0.5);
}

@media (max-width: 768px) {
    .alerts-feed {
        padding: 12px;
        border-radius: 8px;
    }
    
    .feed-title {
        font-size: 13px;
        margin-bottom: 10px;
    }
    
    .alerts-list {
        max-height: 300px;
        margin-bottom: 10px;
    }
    
    .alert-item {
        padding: 8px;
        gap: 8px;
        flex-direction: column;
        align-items: flex-start;
    }
    
    .alert-time {
        font-size: 11px;
        min-width: auto;
        order: 2;
        margin-top: 4px;
    }
    
    .alert-message {
        font-size: 12px;
        order: 1;
        line-height: 1.3;
    }
    
    .btn-alerts {
        font-size: 12px;
        padding: 0.4rem 0.8rem;
    }
}

@media (max-width: 480px) {
    .alerts-feed {
        padding: 8px;
    }
    
    .feed-title {
        font-size: 12px;
        margin-bottom: 8px;
    }
    
    .alerts-list {
        max-height: 250px;
        margin-bottom: 8px;
    }
    
    .alert-item {
        padding: 6px;
        margin-bottom: 6px;
    }
    
    .alert-message {
        font-size: 11px;
    }
    
    .alert-time {
        font-size: 10px;
    }
    
    .btn-alerts {
        font-size: 11px;
        padding: 0.35rem 0.7rem;
    }
}
</style>