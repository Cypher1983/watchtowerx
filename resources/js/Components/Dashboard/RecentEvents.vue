<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useDateTime } from '@/composables/useDateTime.js';

// The latest alerts on the Overview, newest first.
const props = defineProps({
    // [{ id, alert_type, message, created_at, system: { id, name } | null }]
    alerts: { type: Array, default: () => [] },
});

const { formatDateTime } = useDateTime();
const page = usePage();
const canOpenAlerts = computed(() => page.props.auth?.user?.can?.viewAlerts === true);

// Alerts are stored as Critical / Warning / Info.
const level = (alert) => (alert.alert_type ?? 'Info').toLowerCase();
const items = computed(() => props.alerts.map((alert) => ({ ...alert, level: level(alert) })));
</script>

<template>
    <section class="recent-events" aria-labelledby="recent-events-title">
        <div class="recent-events__head">
            <h2 id="recent-events-title" class="recent-events__title">Recent events</h2>
            <Link v-if="canOpenAlerts" :href="route('recent-alerts')" class="recent-events__all">All alerts</Link>
        </div>
        <p v-if="!items.length" class="recent-events__empty">No alerts yet.</p>
        <ol v-else class="recent-events__list">
            <li v-for="alert in items" :key="alert.id" class="recent-events__item">
                <time class="recent-events__time" :datetime="alert.created_at">{{ formatDateTime(alert.created_at) }}</time>
                <span class="recent-events__dot" :class="`recent-events__dot--${alert.level}`" aria-hidden="true" />
                <span class="recent-events__body">
                    <span class="recent-events__level">{{ alert.alert_type ?? 'Info' }}</span>
                    <span v-if="alert.system" class="recent-events__site">{{ alert.system.name }}</span>
                    <span class="recent-events__message">{{ alert.message }}</span>
                </span>
            </li>
        </ol>
    </section>
</template>

<style scoped>
.recent-events {
    grid-column: span 12;
    padding: 14px 18px;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.recent-events__head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 6px;
}

.recent-events__title {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--text-primary);
}

.recent-events__all {
    font-size: 13px;
    color: var(--text-accent);
}

.recent-events__empty {
    margin: 8px 0 0;
    color: var(--text-secondary);
    font-size: 13px;
}

.recent-events__list {
    margin: 0;
    padding: 0;
    list-style: none;
}

.recent-events__item {
    display: grid;
    grid-template-columns: 11rem 0.75rem minmax(0, 1fr);
    gap: 10px;
    align-items: baseline;
    padding: 8px 0;
    border-top: 1px solid var(--border-primary);
}

.recent-events__item:first-child {
    border-top: 0;
}

.recent-events__time {
    color: var(--text-muted);
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.recent-events__dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--text-accent);
}

.recent-events__dot--critical {
    background: var(--status-error);
}

.recent-events__dot--warning {
    background: var(--status-warning);
}

.recent-events__body {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 8px;
    min-width: 0;
    font-size: 13px;
}

.recent-events__level {
    font-weight: 600;
    color: var(--text-primary);
}

.recent-events__site {
    color: var(--text-primary);
}

.recent-events__message {
    flex-basis: 100%;
    color: var(--text-secondary);
}

@media (max-width: 640px) {
    .recent-events__item {
        grid-template-columns: 0.75rem minmax(0, 1fr);
    }

    .recent-events__time {
        grid-column: 1 / -1;
    }
}
</style>
