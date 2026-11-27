<script setup>
import { Link } from '@inertiajs/vue3';

// Save and Cancel pinned to the bottom of the window, so they are always in
// reach on long forms. Put it inside the <form>: Save is the submit button.
defineProps({
    saveLabel: { type: String, default: 'Save' },
    savingLabel: { type: String, default: 'Saving…' },
    cancelHref: { type: String, default: null },
    // Form has changes that are not saved yet.
    dirty: { type: Boolean, default: false },
    processing: { type: Boolean, default: false },
});
</script>

<template>
    <div class="form-actions-bar">
        <div class="form-actions-bar__start">
            <slot name="start" />
            <span class="form-actions-bar__status" role="status">{{ dirty ? 'Unsaved changes' : '' }}</span>
        </div>
        <div class="form-actions-bar__end">
            <Link v-if="cancelHref" :href="cancelHref" class="form-actions-bar__cancel">Cancel</Link>
            <button type="submit" class="form-actions-bar__save" :disabled="processing">
                {{ processing ? savingLabel : saveLabel }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.form-actions-bar {
    position: sticky;
    bottom: 0;
    z-index: 20;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 1.5rem;
    padding: 0.875rem 1.25rem;
    border: 1px solid var(--border-primary);
    border-radius: 12px;
    background: var(--bg-solid);
    box-shadow: 0 -6px 18px rgba(0, 0, 0, 0.25);
}

.form-actions-bar__start,
.form-actions-bar__end {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.form-actions-bar__status {
    color: var(--status-warning);
    font-size: 0.875rem;
    font-weight: 500;
}

.form-actions-bar__cancel,
.form-actions-bar__save {
    display: inline-flex;
    align-items: center;
    min-height: 2.5rem;
    padding: 0 1.125rem;
    border-radius: 8px;
    font: inherit;
    font-size: 0.875rem;
    font-weight: 600;
    text-decoration: none;
}

.form-actions-bar__cancel {
    border: 1px solid var(--border-primary);
    background: var(--btn-default-bg);
    color: var(--text-primary);
}

.form-actions-bar__save {
    border: 0;
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
}

.form-actions-bar__save:disabled {
    opacity: 0.7;
    cursor: wait;
}

.form-actions-bar__cancel:focus-visible,
.form-actions-bar__save:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}
</style>
