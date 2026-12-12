<script setup>
// What a list shows when it has no rows. Filtered: the filters hid every row,
// so it says so and offers to clear them. Otherwise there is nothing yet, and
// the action slot can offer to add the first one.
defineProps({
    title: { type: String, required: true },
    // Shown when nothing exists yet.
    message: { type: String, default: '' },
    // The list's filters or search hid every row.
    filtered: { type: Boolean, default: false },
    filteredMessage: { type: String, default: 'Nothing matches the current search and filters.' },
});

const emit = defineEmits(['clear']);
</script>

<template>
    <div class="empty-state">
        <div class="empty-state__icon" aria-hidden="true">
            <slot name="icon">
                <svg class="h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                </svg>
            </slot>
        </div>
        <p class="empty-state__title">{{ title }}</p>
        <p class="empty-state__message">{{ filtered ? filteredMessage : message }}</p>
        <button v-if="filtered" type="button" class="empty-state__clear" @click="emit('clear')">
            Clear search and filters
        </button>
        <div v-else-if="$slots.action" class="empty-state__action">
            <slot name="action" />
        </div>
    </div>
</template>

<style scoped>
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    padding: 3rem 1.5rem;
    text-align: center;
    color: var(--text-muted);
}

.empty-state__icon {
    margin-bottom: 0.5rem;
    opacity: 0.5;
}

.empty-state__title {
    margin: 0;
    color: var(--text-primary);
    font-size: 1.125rem;
    font-weight: 500;
}

.empty-state__message {
    margin: 0;
    font-size: 0.875rem;
}

.empty-state__clear {
    margin-top: 0.5rem;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--link-color);
    font: inherit;
    font-size: 0.875rem;
    font-weight: 500;
    text-decoration: underline;
    cursor: pointer;
}

.empty-state__clear:hover {
    color: var(--link-hover);
}

.empty-state__action {
    margin-top: 0.75rem;
}
</style>
