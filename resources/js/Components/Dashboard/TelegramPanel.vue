<template>
    <div class="telegram-panel">
        <h3 class="panel-title">Telegram Activity</h3>
        <div class="telegram-list">
            <div 
                v-for="activity in activities" 
                :key="activity.id"
                class="telegram-row"
            >
                <div class="telegram-text">{{ activity.text }}</div>
                <div class="telegram-time">{{ activity.time }}</div>
            </div>
        </div>
        <Link href="/telegram-activity" class="btn-telegram">
            View Telegram Activity
        </Link>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    activities: {
        type: Array,
        default: () => [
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
        ]
    }
});
</script>

<style scoped>
.telegram-panel {
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    height: fit-content;
}

.panel-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #e6eef6;
    font-weight: 500;
}

.telegram-list {
    max-height: 200px;
    overflow: auto;
    margin-bottom: 12px;
}

.telegram-row {
    display: flex;
    justify-content: space-between;
    padding: 8px;
    border-radius: 8px;
    margin-bottom: 6px;
    background: rgba(255, 255, 255, 0.02);
    transition: background-color 0.2s ease;
}

.telegram-row:hover {
    background: rgba(255, 255, 255, 0.05);
}

.telegram-row:last-child {
    margin-bottom: 0;
}

.telegram-text {
    font-size: 13px;
    color: #e6eef6;
    line-height: 1.4;
    flex: 1;
    margin-right: 12px;
}

.telegram-time {
    font-size: 12px;
    color: #9aa4b2;
    flex-shrink: 0;
    align-self: flex-start;
}

.btn-telegram {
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

.btn-telegram:hover {
    background-color: #3b82f6;
}

/* Custom scrollbar */
.telegram-list::-webkit-scrollbar {
    width: 4px;
}

.telegram-list::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.05);
    border-radius: 2px;
}

.telegram-list::-webkit-scrollbar-thumb {
    background: rgba(110, 231, 183, 0.3);
    border-radius: 2px;
}

.telegram-list::-webkit-scrollbar-thumb:hover {
    background: rgba(110, 231, 183, 0.5);
}
</style>