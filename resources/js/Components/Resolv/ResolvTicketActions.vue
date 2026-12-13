<script setup>
// Assign to me / Unassign, status and priority of one Resolv ticket, for
// users with manage resolv tickets. Resolv acts as the signed-in user's
// email. Closing stays in Resolv: it emails the requester.
import { ref, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
    // At least reference_id, status, priority and assignee ({ name } or null).
    ticket: { type: Object, required: true },
});

const emit = defineEmits(['changed']);

const STATUSES = ['open', 'pending', 'resolved'];
const PRIORITIES = ['urgent', 'high', 'medium', 'low'];

const saving = ref(false);
const error = ref(null);
// Re-renders the selects after a refusal, so they show the ticket as it is again.
const controlsKey = ref(0);

watch(() => props.ticket.reference_id, () => { error.value = null; });

const change = async (changes) => {
    if (saving.value) return;
    const reference = props.ticket.reference_id;
    saving.value = true;
    error.value = null;
    try {
        const { data } = await axios.patch(route('ops-board.ticket.update', reference), changes);
        emit('changed', { ...data.data, reference_id: data.data?.reference_id ?? reference });
    } catch (failure) {
        error.value = failure.response?.data?.message ?? 'Resolv could not be reached.';
        controlsKey.value++;
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <section class="ticket-actions" aria-label="Ticket actions">
        <div class="ticket-actions__row">
            <button type="button" class="ticket-actions__button" :disabled="saving" @click="change({ assignee: 'me' })">Assign to me</button>
            <button v-if="ticket.assignee" type="button" class="ticket-actions__button" :disabled="saving" @click="change({ assignee: null })">Unassign</button>
        </div>
        <div :key="controlsKey" class="ticket-actions__fields">
            <label>
                <span>Status</span>
                <select :value="ticket.status" :disabled="saving" @change="change({ status: $event.target.value })">
                    <option v-if="!STATUSES.includes(ticket.status)" :value="ticket.status" disabled>{{ ticket.status }}</option>
                    <option v-for="status in STATUSES" :key="status" :value="status">{{ status }}</option>
                </select>
            </label>
            <label>
                <span>Priority</span>
                <select :value="ticket.priority" :disabled="saving" @change="change({ priority: $event.target.value })">
                    <option v-if="!PRIORITIES.includes(ticket.priority)" :value="ticket.priority" disabled>{{ ticket.priority }}</option>
                    <option v-for="priority in PRIORITIES" :key="priority" :value="priority">{{ priority }}</option>
                </select>
            </label>
        </div>
        <p v-if="saving" class="ticket-actions__note" role="status">Saving in Resolv…</p>
        <p v-else-if="error" class="ticket-actions__error" role="alert">{{ error }}</p>
    </section>
</template>

<style scoped>
.ticket-actions {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.ticket-actions__row,
.ticket-actions__fields {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 0.75rem;
}

.ticket-actions__button {
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-primary);
    font: inherit;
    cursor: pointer;
}

.ticket-actions__button:hover:not(:disabled) { border-color: var(--text-accent); }

.ticket-actions__button:disabled {
    color: var(--text-muted);
    cursor: default;
}

.ticket-actions__button:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.ticket-actions__fields label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.ticket-actions__fields select {
    min-width: 10rem;
    padding: 0.375rem 2rem 0.375rem 0.625rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background-color: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
    text-transform: capitalize;
}

.ticket-actions__note {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.875rem;
}

.ticket-actions__error {
    margin: 0;
    padding: 0.75rem 1rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
    font-size: 0.875rem;
}
</style>
