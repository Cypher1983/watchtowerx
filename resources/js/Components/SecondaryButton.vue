<script setup>
defineProps({
    type: { type: String, default: 'button' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
</script>

<template>
    <button :type="type" :disabled="loading || disabled" class="secondary-btn">
        <svg v-if="loading" class="btn-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 22 6.477 22 12h-4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z" />
        </svg>
        <slot />
    </button>
</template>

<style scoped>
.secondary-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    border-radius: var(--radius-sm);
    border: 1px solid var(--btn-default-border);
    background: var(--btn-default-bg);
    padding: 0.5rem 1rem;
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--btn-default-text);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
    transition: background 150ms ease-in-out, border-color 150ms ease-in-out, box-shadow 150ms ease-in-out;
    cursor: pointer;
}

.secondary-btn:hover:not(:disabled) {
    background: var(--btn-default-hover);
    border-color: var(--btn-default-border);
    color: var(--btn-default-text);
}

.secondary-btn:focus {
    outline: none;
}

/* The old ring was half of an already faint border colour, nearly invisible.
   Keyboard focus now gets a solid accent ring (≥ 3:1 in every theme). */
.secondary-btn:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.secondary-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.btn-spinner {
    width: 1rem;
    height: 1rem;
    animation: spin 1s linear infinite;
    flex-shrink: 0;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
</style>
