<template>
    <div class="telegram-panel">
        <h3 class="panel-title">Telegram Activity</h3>
        <div class="telegram-list">
            <div 
                v-for="activity in activities" 
                :key="activity.id"
                class="telegram-row"
                style="flex-direction: column; align-items: flex-start;"
            >
                <div class="telegram-text" style="margin-right: 0;">
                    {{ (activity.message_text ?? activity.text) && (activity.message_text ?? activity.text).length > 200 ? (activity.message_text ?? activity.text).slice(0,200) + '…' : (activity.message_text ?? activity.text) }}
                </div>
                <div class="telegram-time" style="margin-top: 6px; align-self: flex-end; font-size: 11px;">
                    {{ activity.time }}
                </div>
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
        default: () => []
    }
});
</script>

<style scoped>
.telegram-panel {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    height: fit-content;
    border: 1px solid var(--border-primary);
}

.panel-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: var(--text-primary);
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
    background: var(--bg-hover);
    transition: background-color 0.2s ease;
}

.telegram-row:hover {
    background: var(--bg-hover);
    opacity: 0.8;
}

.telegram-row:last-child {
    margin-bottom: 0;
}

.telegram-text {
    font-size: 13px;
    color: var(--text-primary);
    line-height: 1.4;
    flex: 1;
    margin-right: 12px;
}

.telegram-time {
    font-size: 12px;
    color: var(--text-secondary);
    flex-shrink: 0;
    align-self: flex-start;
}

.btn-telegram {
    font-family: 'Inter', system-ui, sans-serif;
    font-size: 13px;
    font-weight: 500;
    background-color: var(--bg-secondary);
    color: var(--text-primary);
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    text-decoration: none;
    border: 1px solid var(--border-primary);
    cursor: pointer;
    transition: background-color 0.3s ease;
    display: inline-block;
    width: 100%;
    text-align: center;
}

.btn-telegram:hover {
    background-color: var(--text-accent);
    color: var(--bg-primary);
}

/* Custom scrollbar */
.telegram-list::-webkit-scrollbar {
    width: 4px;
}

.telegram-list::-webkit-scrollbar-track {
    background: var(--border-secondary);
    border-radius: 2px;
}

.telegram-list::-webkit-scrollbar-thumb {
    background: var(--text-accent, rgba(110, 231, 183, 0.3));
    border-radius: 2px;
}

.telegram-list::-webkit-scrollbar-thumb:hover {
    background: var(--text-accent, rgba(110, 231, 183, 0.5));
}

@media (max-width: 768px) {
    .telegram-panel {
        padding: 12px;
        border-radius: 8px;
    }
    
    .panel-title {
        font-size: 13px;
        margin-bottom: 10px;
    }
    
    .telegram-list {
        max-height: 300px;
        margin-bottom: 10px;
    }
    
    .telegram-row {
        padding: 8px;
        margin-bottom: 8px;
    }
    
    .telegram-text {
        font-size: 12px;
        line-height: 1.3;
        margin-right: 8px;
    }
    
    .telegram-time {
        font-size: 11px;
        margin-top: 4px !important;
    }
    
    .btn-telegram {
        font-size: 12px;
        padding: 0.4rem 0.8rem;
    }
}

@media (max-width: 480px) {
    .telegram-panel {
        padding: 8px;
    }
    
    .panel-title {
        font-size: 12px;
        margin-bottom: 8px;
    }
    
    .telegram-list {
        max-height: 250px;
        margin-bottom: 8px;
    }
    
    .telegram-row {
        padding: 6px;
        margin-bottom: 6px;
    }
    
    .telegram-text {
        font-size: 11px;
        margin-right: 6px;
    }
    
    .telegram-time {
        font-size: 10px;
    }
    
    .btn-telegram {
        font-size: 11px;
        padding: 0.35rem 0.7rem;
    }
}
</style>