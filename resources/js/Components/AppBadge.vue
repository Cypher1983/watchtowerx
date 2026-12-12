<script setup>
import { computed } from 'vue';

/**
 * The app's one badge. The tone says what the badge means, not what colour
 * it is: ok (healthy), warning, error (a problem), info (worth noticing, not
 * a status), neutral (a label or an off state).
 */
const props = defineProps({
    tone: {
        type: String,
        default: 'neutral',
        validator: (value) => ['ok', 'warning', 'error', 'info', 'neutral'].includes(value),
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md'].includes(value),
    },
    // A leading dot, for live states such as up or down.
    dot: { type: Boolean, default: false },
});

const classes = computed(() => ['app-badge', `app-badge--${props.tone}`, `app-badge--${props.size}`]);
</script>

<template>
    <span :class="classes">
        <span v-if="dot" class="app-badge__dot" aria-hidden="true" />
        <slot />
    </span>
</template>

<style scoped>
.app-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    border: 1px solid transparent;
    border-radius: 9999px;
    font-size: var(--text-xs);
    font-weight: 500;
    line-height: 1;
    white-space: nowrap;
}

.app-badge--md {
    padding: 0.25rem 0.5rem;
}

.app-badge--sm {
    padding: 0.125rem 0.375rem;
    font-size: var(--text-2xs);
}

.app-badge__dot {
    width: 0.4375rem;
    height: 0.4375rem;
    border-radius: 9999px;
    background: currentColor;
    flex-shrink: 0;
}

.app-badge--ok {
    color: var(--status-success);
    background: color-mix(in srgb, var(--status-success) 12%, transparent);
    border-color: color-mix(in srgb, var(--status-success) 25%, transparent);
}

.app-badge--warning {
    color: var(--status-warning);
    background: color-mix(in srgb, var(--status-warning) 12%, transparent);
    border-color: color-mix(in srgb, var(--status-warning) 25%, transparent);
}

.app-badge--error {
    color: var(--status-error);
    background: color-mix(in srgb, var(--status-error) 12%, transparent);
    border-color: color-mix(in srgb, var(--status-error) 25%, transparent);
}

.app-badge--info {
    color: var(--status-info);
    background: color-mix(in srgb, var(--status-info) 12%, transparent);
    border-color: color-mix(in srgb, var(--status-info) 25%, transparent);
}

.app-badge--neutral {
    color: var(--text-secondary);
    background: var(--surface-subtle);
    border-color: var(--border-primary);
}
</style>
