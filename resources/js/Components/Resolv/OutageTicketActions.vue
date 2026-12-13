<script setup>
// An outage's Resolv ticket as Resolv has it now (status, priority, assignee),
// with ResolvTicketActions to change it. For the site page and the alert
// panel; shown only to users with manage resolv tickets.
import { ref, watch } from 'vue';
import axios from 'axios';
import ResolvTicketActions from '@/Components/Resolv/ResolvTicketActions.vue';

const props = defineProps({
    reference: { type: String, required: true },
    url: { type: String, default: null },
});

const ticket = ref(null);
const loading = ref(false);
const error = ref(null);
let request = 0;

const load = async () => {
    const current = ++request;
    loading.value = true;
    error.value = null;
    try {
        const { data } = await axios.get(route('ops-board.ticket', props.reference));
        if (current === request) ticket.value = data.data;
    } catch (failure) {
        if (current === request) error.value = failure.response?.data?.message ?? 'Resolv could not be reached.';
    } finally {
        if (current === request) loading.value = false;
    }
};

watch(() => props.reference, () => { ticket.value = null; load(); }, { immediate: true });

const changed = (updated) => { ticket.value = { ...ticket.value, ...updated }; };
</script>

<template>
    <div class="outage-ticket">
        <p class="outage-ticket__summary">
            <a v-if="url" :href="url" target="_blank" rel="noopener noreferrer" class="outage-ticket__link">{{ reference }}<span class="sr-only"> (opens in a new tab)</span></a>
            <span v-else class="outage-ticket__reference">{{ reference }}</span>
            <template v-if="ticket">
                <span class="capitalize">· {{ ticket.priority }}</span>
                <span class="capitalize">· {{ ticket.status }}</span>
                <span>· {{ ticket.assignee?.name ?? 'Unassigned' }}</span>
            </template>
        </p>
        <p v-if="loading && !ticket" class="outage-ticket__note" role="status">Loading the ticket…</p>
        <p v-else-if="error" class="outage-ticket__note" role="alert">{{ error }}</p>
        <ResolvTicketActions v-if="ticket" :ticket="{ ...ticket, reference_id: reference }" @changed="changed" />
    </div>
</template>

<style scoped>
.outage-ticket {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.outage-ticket__summary {
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
    margin: 0;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.outage-ticket__link {
    color: var(--text-accent);
    font-weight: 500;
}

.outage-ticket__link:hover { text-decoration: underline; }

.outage-ticket__reference {
    color: var(--text-primary);
    font-weight: 500;
}

.outage-ticket__note {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.875rem;
}
</style>
