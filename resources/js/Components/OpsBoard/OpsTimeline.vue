<script setup>
import { useDateTime } from '@/composables/useDateTime.js';

defineProps({
    // { events, tickets_error } from the board; null while it loads.
    timeline: { type: Object, default: null },
});

const { formatRelative, formatDateTime } = useDateTime();

// Label and dot colour per event type.
const TYPES = {
    outage: { label: 'Outage', tone: 'bad' },
    recovered: { label: 'Recovered', tone: 'good' },
    beacon_silent: { label: 'Beacon silent', tone: 'bad' },
    beacon_back: { label: 'Beacon back', tone: 'good' },
    cron_failed: { label: 'Cron job', tone: 'bad' },
    cron_recovered: { label: 'Cron recovered', tone: 'good' },
    ticket_opened: { label: 'Ticket', tone: 'ticket' },
    ticket_assigned: { label: 'Assigned', tone: 'ticket' },
    ticket_unassigned: { label: 'Unassigned', tone: 'ticket' },
    ticket_status: { label: 'Status', tone: 'ticket' },
    ticket_priority: { label: 'Priority', tone: 'ticket' },
    deploy: { label: 'Deploy', tone: 'accent' },
    release: { label: 'Release', tone: 'accent' },
    merge: { label: 'Merged', tone: 'accent' },
    failed_build: { label: 'Build failed', tone: 'bad' },
};
const typeOf = (type) => TYPES[type] ?? { label: 'Event', tone: 'muted' };
</script>

<template>
    <section class="ops-timeline" aria-labelledby="ops-timeline-heading">
        <h2 id="ops-timeline-heading" class="ops-timeline__heading">Timeline <span class="text-muted">· last 24 hours</span></h2>
        <p v-if="!timeline" class="text-sm text-muted">Loading the timeline…</p>
        <template v-else>
            <p v-if="timeline.tickets_error" class="ops-timeline__note">Ticket events unavailable: {{ timeline.tickets_error }}</p>
            <ol v-if="timeline.events.length" class="ops-timeline__list">
                <li v-for="(event, index) in timeline.events" :key="`${event.at}-${index}`" class="ops-timeline__event">
                    <span class="ops-timeline__type" :class="`ops-timeline__type--${typeOf(event.type).tone}`">
                        <span class="ops-timeline__dot" aria-hidden="true"></span>{{ typeOf(event.type).label }}
                    </span>
                    <span class="ops-timeline__title">
                        <a v-if="event.url" :href="event.url" target="_blank" rel="noopener noreferrer">{{ event.title }}</a>
                        <template v-else>{{ event.title }}</template>
                    </span>
                    <span class="ops-timeline__detail" :title="event.detail">{{ event.detail }}</span>
                    <time :datetime="event.at" :title="formatDateTime(event.at)" class="ops-timeline__at">{{ formatRelative(event.at) }}</time>
                </li>
            </ol>
            <p v-else class="text-sm text-muted">Nothing happened on systems linked to Resolv in the last 24 hours.</p>
        </template>
    </section>
</template>

<style scoped>
.ops-timeline {
    padding: 1rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}
.ops-timeline__heading { margin: 0 0 0.75rem; color: var(--text-primary); font-size: 0.9375rem; font-weight: 600; }
.ops-timeline__list { display: flex; flex-direction: column; gap: 0.5rem; margin: 0; padding: 0; list-style: none; }
.ops-timeline__event {
    display: grid;
    grid-template-columns: 7rem minmax(0, 1fr) auto auto;
    align-items: baseline;
    gap: 0.75rem;
    font-size: 0.8125rem;
    color: var(--text-secondary);
}
.ops-timeline__type { display: inline-flex; align-items: center; gap: 0.4rem; font-weight: 600; }
.ops-timeline__dot { width: 0.5rem; height: 0.5rem; flex: none; border-radius: 9999px; background: currentColor; }
.ops-timeline__type--bad { color: var(--status-error); }
.ops-timeline__type--good { color: var(--status-success); }
.ops-timeline__type--ticket { color: var(--status-warning); }
.ops-timeline__type--accent { color: var(--text-accent); }
.ops-timeline__type--muted { color: var(--text-muted); }
.ops-timeline__note { margin: 0 0 0.75rem; color: var(--status-warning); font-size: 0.8125rem; }
.ops-timeline__title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-primary); }
.ops-timeline__title a:hover { text-decoration: underline; }
.ops-timeline__detail { overflow: hidden; max-width: 18rem; text-overflow: ellipsis; white-space: nowrap; color: var(--text-muted); font-size: 0.75rem; }
.ops-timeline__at { color: var(--text-muted); white-space: nowrap; }

@media (max-width: 640px) {
    .ops-timeline__event { grid-template-columns: 1fr auto; }
    .ops-timeline__detail { display: none; }
}
</style>
