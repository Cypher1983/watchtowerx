<script setup>
import { computed } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

// WatchTowerX's own scheduler and queue, as SelfHealthService::report() gives
// them. A stale beat means checks or alerts have stopped.
const props = defineProps({
    health: { type: Object, required: true },
});

const { formatRelative } = useDateTime();

const rows = computed(() => [
    { key: 'scheduler', label: 'Scheduler', help: 'Runs checks and tasks every minute (cron: php artisan schedule:run).', ...props.health.scheduler },
    { key: 'queue', label: 'Queue worker', help: 'Sends alerts, emails and screenshots (php artisan queue:work).', ...props.health.queue },
]);
</script>

<template>
    <div class="settings-card">
        <h4 class="settings-card-title">System health</h4>
        <p class="settings-card-desc">
            WatchTowerX's own scheduler and queue. If either stops, sites are not checked or alerts are not sent.
        </p>
        <ul class="health-list">
            <li v-for="row in rows" :key="row.key" class="health-row">
                <span class="health-dot" :class="row.ok ? 'health-ok' : 'health-stale'" aria-hidden="true"></span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-light">
                        {{ row.label }} · <span :class="row.ok ? 'text-green-400' : 'text-red-400'">{{ row.ok ? 'running' : (row.last_at ? 'stopped' : 'never seen') }}</span>
                    </p>
                    <p class="text-xs text-muted mt-0.5">
                        <template v-if="row.last_at">Last beat {{ formatRelative(row.last_at) }} · </template>{{ row.help }}
                    </p>
                </div>
            </li>
        </ul>
        <p class="text-xs text-muted mt-3">
            <template v-if="health.pending_jobs !== null">{{ health.pending_jobs }} queued job{{ health.pending_jobs === 1 ? '' : 's' }}</template>
            <template v-if="health.failed_jobs !== null"> · {{ health.failed_jobs }} failed</template>
            · Outside dead-man check:
            <template v-if="health.ping_configured">pinged every minute</template>
            <template v-else>not set (HEARTBEAT_PING_URL)</template>
            · For an uptime monitor: <code>/api/health/self</code>
        </p>
    </div>
</template>

<style scoped>
.health-list {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.health-row {
    display: flex;
    align-items: flex-start;
    gap: 0.625rem;
}

.health-dot {
    width: 0.625rem;
    height: 0.625rem;
    margin-top: 0.35rem;
    border-radius: 9999px;
    flex-shrink: 0;
}

.health-ok {
    background: var(--color-green-400, #4ade80);
}

.health-stale {
    background: var(--color-red-400, #f87171);
}
</style>
