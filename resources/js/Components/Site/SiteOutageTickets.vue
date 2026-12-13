<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// A site's Resolv outage tickets, newest first (OutageTicketHistoryService):
// what became of each, why one failed, and Retry where it can help.
const props = defineProps({
    tickets: { type: Array, required: true },
    // Linked to a Resolv application: new outages open tickets.
    linked: { type: Boolean, default: false },
});

const { formatDateTime } = useDateTime();

const STATES = {
    open: { label: 'Open', tone: 'ok' },
    opening: { label: 'Opening', tone: 'info' },
    grouped: { label: 'Joined', tone: 'neutral' },
    failed: { label: 'Failed', tone: 'error' },
};
const stateOf = (ticket) => STATES[ticket.state] ?? { label: ticket.state, tone: 'neutral' };

const RETRY_LABELS = {
    open: 'Retry opening',
    group_note: 'Retry the note',
    recovery: 'Retry the recovery',
};

const MS_PER_MINUTE = 60 * 1000;
const MINUTES_PER_HOUR = 60;

// How long the outage lasted ("down 1 h 5 min"), or that it is still going.
const lasted = (ticket) => {
    if (!ticket.recovered_at) return 'still down';
    const minutes = Math.max(0, Math.round((new Date(ticket.recovered_at) - new Date(ticket.down_at)) / MS_PER_MINUTE));
    if (minutes < MINUTES_PER_HOUR) return `down ${minutes} min`;
    const rest = minutes % MINUTES_PER_HOUR;

    return `down ${Math.floor(minutes / MINUTES_PER_HOUR)} h${rest ? ` ${rest} min` : ''}`;
};

const retrying = ref(null);
const retry = (ticket) => {
    router.post(route('resolv-outage-tickets.retry', ticket.id), {}, {
        preserveScroll: true,
        onStart: () => { retrying.value = ticket.id; },
        onFinish: () => { retrying.value = null; },
    });
};
</script>

<template>
    <div>
        <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Outage tickets</p>

        <ol v-if="tickets.length" class="ticket-list">
            <li v-for="ticket in tickets" :key="ticket.id" class="ticket" :class="{ 'ticket--attention': ticket.needs_attention }">
                <div class="ticket__head">
                    <AppBadge :tone="stateOf(ticket).tone" size="sm">{{ stateOf(ticket).label }}</AppBadge>
                    <a v-if="ticket.ticket_url" :href="ticket.ticket_url" target="_blank" rel="noopener noreferrer" class="ticket__ref">
                        {{ ticket.reference_id ?? 'Open in Resolv' }}<span class="sr-only"> (opens in a new tab)</span>
                    </a>
                    <span class="ticket__when">
                        <time :datetime="ticket.down_at">{{ formatDateTime(ticket.down_at) }}</time>, {{ lasted(ticket) }}
                    </span>
                </div>

                <p v-if="ticket.grouped_into" class="ticket__line">
                    Began with an outage of {{ ticket.grouped_into.site ?? 'another site' }} on the same server and
                    {{ ticket.state === 'grouped' ? 'was noted on' : 'joins' }} its ticket<template v-if="ticket.grouped_into.reference_id">{{ ' ' }}<a
                        v-if="ticket.grouped_into.ticket_url" :href="ticket.grouped_into.ticket_url" target="_blank" rel="noopener noreferrer" class="ticket__ref"
                    >{{ ticket.grouped_into.reference_id }}</a><span v-else>{{ ticket.grouped_into.reference_id }}</span></template>.
                </p>

                <p v-if="ticket.state === 'failed' && ticket.last_error" class="ticket__error">{{ ticket.last_error }}</p>
                <p v-if="ticket.state === 'failed' && ticket.grouped_into && !ticket.retry" class="ticket__line">
                    It is noted once {{ ticket.grouped_into.site ?? 'that site' }}'s ticket opens: retry that one.
                </p>

                <p v-if="ticket.recovery_posted_at" class="ticket__line">
                    Recovery noted on the ticket {{ formatDateTime(ticket.recovery_posted_at) }}.
                </p>
                <p v-else-if="ticket.recovery_error" class="ticket__error">Recovery not noted: {{ ticket.recovery_error }}</p>

                <div v-if="ticket.retry" class="ticket__actions">
                    <SecondaryButton :disabled="retrying === ticket.id" @click="retry(ticket)">
                        {{ retrying === ticket.id ? 'Queuing…' : RETRY_LABELS[ticket.retry] }}
                    </SecondaryButton>
                </div>
            </li>
        </ol>
        <p v-else-if="linked" class="text-sm text-muted">No outage has opened a Resolv ticket yet. The next confirmed outage opens one.</p>
        <p v-else class="text-sm text-muted">
            This site is not linked to a Resolv application, so its outages open no tickets. Link it in Edit site.
        </p>
    </div>
</template>

<style scoped>
.ticket-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.ticket {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    padding: 0.75rem;
    border: 1px solid var(--border-secondary);
    border-radius: 8px;
    background: color-mix(in srgb, var(--surface-subtle) 40%, transparent);
    font-size: 0.875rem;
}

.ticket--attention {
    box-shadow: inset 3px 0 0 var(--status-error);
}

.ticket__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.75rem;
}

.ticket__ref {
    color: var(--text-accent);
}

.ticket__ref:hover {
    text-decoration: underline;
}

.ticket__when,
.ticket__line {
    margin: 0;
    color: var(--text-secondary);
}

.ticket__error {
    margin: 0;
    color: var(--status-error);
    overflow-wrap: anywhere;
}

.ticket__actions {
    margin-top: 0.25rem;
}
</style>
