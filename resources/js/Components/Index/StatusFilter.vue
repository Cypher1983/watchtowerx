<script setup>
// A segmented control of statuses for a list, each with how many rows it holds
// (counted after the list's other filters, so the numbers match what shows).
defineProps({
    // [{ value, label, count?, tone? }]; tone 'error' or 'warning' colours the count.
    options: { type: Array, required: true },
    // Accessible name of the group, e.g. "Status".
    label: { type: String, default: 'Status' },
});

const model = defineModel({ type: String, required: true });
</script>

<template>
    <div role="group" :aria-label="label" class="status-filter">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="status-filter__option"
            :class="{ 'status-filter__option--current': model === option.value }"
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
            <span
                v-if="option.count !== undefined && option.count !== null"
                class="status-filter__count"
                :class="option.tone && option.count > 0 ? `status-filter__count--${option.tone}` : null"
            >{{ option.count }}</span>
        </button>
    </div>
</template>

<style scoped>
.status-filter {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 3px;
    border-radius: 8px;
    background: var(--surface-subtle);
    border: 1px solid var(--border-primary);
}

.status-filter__option {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 2.25rem;
    padding: 0 12px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary);
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 500;
}

.status-filter__option:hover {
    color: var(--text-primary);
}

.status-filter__option--current {
    background: var(--btn-default-bg);
    color: var(--text-primary);
    font-weight: 600;
}

.status-filter__count {
    font-variant-numeric: tabular-nums;
    color: var(--text-muted);
}

.status-filter__count--error {
    color: var(--status-error);
}

.status-filter__count--warning {
    color: var(--status-warning);
}
</style>
