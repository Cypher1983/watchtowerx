<script setup>
// The foot of a settings card: says when the card has changes that aren't
// saved yet, with Discard and Save. Put it inside the card's <form>: Save is
// the submit button. Extra buttons (Test connection, Remove key) go in the slot.
defineProps({
    // The card has changes that are not saved yet.
    dirty: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
    saveLabel: { type: String, default: 'Save' },
    savingLabel: { type: String, default: 'Saving…' },
});

const emit = defineEmits(['discard']);
</script>

<template>
    <div class="card-save-bar">
        <div class="card-save-bar__start">
            <slot />
        </div>
        <div class="card-save-bar__end">
            <span class="card-save-bar__status" role="status">{{ dirty ? 'Unsaved changes' : '' }}</span>
            <button
                v-if="dirty"
                type="button"
                class="card-save-bar__discard"
                :disabled="processing"
                @click="emit('discard')"
            >
                Discard
            </button>
            <button type="submit" class="card-save-bar__save" :disabled="processing || !dirty">
                {{ processing ? savingLabel : saveLabel }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.card-save-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid var(--border-secondary);
}

.card-save-bar__start,
.card-save-bar__end {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.card-save-bar__end {
    margin-left: auto;
}

.card-save-bar__status {
    color: var(--status-warning);
    font-size: 0.875rem;
    font-weight: 500;
}

.card-save-bar__discard,
.card-save-bar__save {
    display: inline-flex;
    align-items: center;
    min-height: 2.25rem;
    padding: 0 1rem;
    border-radius: 8px;
    font: inherit;
    font-size: 0.875rem;
    font-weight: 600;
}

.card-save-bar__discard {
    border: 1px solid var(--border-primary);
    background: var(--btn-default-bg);
    color: var(--text-primary);
}

.card-save-bar__save {
    border: 0;
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
}

.card-save-bar__discard:disabled,
.card-save-bar__save:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
</style>
