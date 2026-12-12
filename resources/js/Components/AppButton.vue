<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

/**
 * The app's one button. Variants and sizes come from the theme's button
 * tokens; with `href` it renders an Inertia link styled as a button, so a
 * button is never wrapped in a link (two tab stops, invalid HTML).
 */
const props = defineProps({
    variant: {
        type: String,
        default: 'secondary',
        validator: (value) => ['primary', 'secondary', 'danger', 'ghost'].includes(value),
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md'].includes(value),
    },
    // Ignored with href. Defaults to 'button' so a button never submits a form by accident.
    type: { type: String, default: 'button' },
    href: { type: String, default: null },
    // Inertia link options, used with href.
    method: { type: String, default: 'get' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});

// A disabled link can't be clicked, so it renders as a disabled button instead.
const isLink = computed(() => props.href !== null && !props.disabled && !props.loading);
const isGetLink = computed(() => props.method.toLowerCase() === 'get');
</script>

<template>
    <Link
        v-if="isLink"
        :href="href"
        :method="method"
        :as="isGetLink ? 'a' : 'button'"
        :class="['app-btn', `app-btn--${variant}`, `app-btn--${size}`]"
    >
        <slot />
    </Link>
    <button
        v-else
        :type="type"
        :disabled="loading || disabled"
        :aria-busy="loading || undefined"
        :class="['app-btn', `app-btn--${variant}`, `app-btn--${size}`]"
    >
        <svg v-if="loading" class="app-btn__spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
        </svg>
        <slot />
    </button>
</template>

<style scoped>
.app-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.375rem;
    border-radius: var(--radius-sm);
    border: 1px solid transparent;
    font-weight: 500;
    line-height: 1.25rem;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: background 150ms ease-in-out, border-color 150ms ease-in-out, box-shadow 150ms ease-in-out;
}

.app-btn--md {
    padding: 0.5rem 1rem;
    font-size: var(--text-sm);
}

.app-btn--sm {
    padding: 0.25rem 0.625rem;
    font-size: var(--text-xs);
}

.app-btn--primary {
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
}

.app-btn--primary:hover:not(:disabled) {
    background: var(--btn-primary-hover);
}

.app-btn--secondary {
    background: var(--btn-default-bg);
    border-color: var(--btn-default-border);
    color: var(--btn-default-text);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
}

.app-btn--secondary:hover:not(:disabled) {
    background: var(--btn-default-hover);
}

.app-btn--danger {
    background: var(--btn-danger-bg);
    color: #fff;
}

.app-btn--danger:hover:not(:disabled) {
    background: var(--btn-danger-hover);
}

.app-btn--ghost {
    background: transparent;
    color: var(--text-secondary);
}

.app-btn--ghost:hover:not(:disabled) {
    background: var(--bg-hover);
    color: var(--text-primary);
}

.app-btn--primary:active:not(:disabled),
.app-btn--danger:active:not(:disabled) {
    box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.2);
}

/* Keyboard focus: the global :focus-visible ring in app.css. */

.app-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.app-btn__spinner {
    width: 1rem;
    height: 1rem;
    animation: app-btn-spin 1s linear infinite;
    flex-shrink: 0;
}

@keyframes app-btn-spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
</style>
