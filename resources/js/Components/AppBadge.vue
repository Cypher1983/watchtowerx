<script setup>
defineProps({
    /** 'success' | 'error' | 'warning' | 'info' | 'muted' */
    variant: {
        type: String,
        default: 'muted',
    },
    /** 'sm' | 'md' */
    size: {
        type: String,
        default: 'md',
    },
    /** Show a leading dot indicator */
    dot: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <span
        class="app-badge"
        :class="[`app-badge--${variant}`, `app-badge--${size}`]"
    >
        <span v-if="dot" class="app-badge__dot" aria-hidden="true" />
        <slot />
    </span>
</template>

<style scoped>
.app-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    font-size: 0.75rem;
    font-weight: 500;
    line-height: 1;
    border-radius: 9999px;
    white-space: nowrap;
}

.app-badge--md {
    padding: 0.25rem 0.625rem;
}

.app-badge--sm {
    padding: 0.125rem 0.5rem;
    font-size: 0.6875rem;
}

.app-badge__dot {
    width: 0.4375rem;
    height: 0.4375rem;
    border-radius: 9999px;
    background: currentColor;
    flex-shrink: 0;
}

.app-badge--success {
    color: var(--status-success);
    background: color-mix(in srgb, var(--status-success) 15%, transparent);
}

.app-badge--error {
    color: var(--status-error);
    background: color-mix(in srgb, var(--status-error) 15%, transparent);
}

.app-badge--warning {
    color: var(--status-warning);
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
}

.app-badge--info {
    color: var(--status-info);
    background: color-mix(in srgb, var(--status-info) 15%, transparent);
}

.app-badge--muted {
    color: var(--text-secondary);
    background: var(--bg-hover);
}
</style>
