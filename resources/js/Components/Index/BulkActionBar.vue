<script setup>
import { computed } from 'vue';

// Shown while rows are selected: how many, the actions that apply to all of
// them (slot), and Clear selection.
const props = defineProps({
    count: { type: Number, required: true },
    // What a row is, singular and plural: "user" / "users".
    noun: { type: String, default: 'item' },
    nounPlural: { type: String, default: null },
});

const emit = defineEmits(['clear']);

const summary = computed(() => {
    const plural = props.nounPlural ?? `${props.noun}s`;

    return `${props.count} ${props.count === 1 ? props.noun : plural} selected`;
});
</script>

<template>
    <div v-if="count > 0" class="bulk-action-bar">
        <p class="bulk-action-bar__summary" role="status">{{ summary }}</p>
        <div class="bulk-action-bar__actions">
            <slot />
            <button type="button" class="bulk-action-bar__clear" @click="emit('clear')">Clear selection</button>
        </div>
    </div>
</template>

<style scoped>
.bulk-action-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    padding: 0.75rem 1rem;
    border-radius: 0.5rem;
    border: 1px solid color-mix(in srgb, var(--text-accent) 35%, transparent);
    background: color-mix(in srgb, var(--text-accent) 10%, var(--bg-card));
}

.bulk-action-bar__summary {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 600;
}

.bulk-action-bar__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.bulk-action-bar__clear {
    padding: 0 0.5rem;
    border: 0;
    background: transparent;
    color: var(--text-secondary);
    font: inherit;
    font-size: 0.875rem;
    text-decoration: underline;
    cursor: pointer;
}

.bulk-action-bar__clear:hover {
    color: var(--text-primary);
}
</style>
