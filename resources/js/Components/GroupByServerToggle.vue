<script setup>
import { useGroupByServer } from '@/composables/useGroupByServer.js';

// The same switch on every page that offers it, remembered in this browser.
const { grouped } = useGroupByServer();
</script>

<template>
    <button type="button" class="group-toggle" :aria-pressed="grouped" @click="grouped = !grouped">
        <svg class="group-toggle__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
        </svg>
        Group by server
    </button>
</template>

<style scoped>
.group-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 6px 12px;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.875rem;
    white-space: nowrap;
    transition: border-color 0.2s ease, color 0.2s ease;
}

.group-toggle:hover {
    border-color: var(--text-secondary);
    color: var(--text-primary);
}

.group-toggle[aria-pressed="true"] {
    border-color: var(--text-accent);
    color: var(--text-primary);
    box-shadow: 0 0 0 1px var(--text-accent);
}

.group-toggle:focus-visible {
    outline: none;
    border-color: var(--text-accent);
    box-shadow: 0 0 0 2px var(--text-accent);
}

.group-toggle__icon {
    width: 1rem;
    height: 1rem;
}
</style>
