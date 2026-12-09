<script setup>
import { ENVIRONMENTS } from '@/composables/useEnvironmentFilter.js';

// The environment a page shows, as useEnvironmentFilter's env ref.
const model = defineModel({ type: String, required: true });

defineProps({
    id: { type: String, default: 'environment-filter' },
});
</script>

<template>
    <div class="environment-filter">
        <label :for="id" class="sr-only">Environment</label>
        <select :id="id" v-model="model" class="environment-filter__select">
            <option v-for="env in ENVIRONMENTS" :key="env.value" :value="env.value">{{ env.label }}</option>
        </select>
    </div>
</template>

<style scoped>
/* Same look as SelectInput, so the filter matches the other header selects. */
.environment-filter__select {
    width: 100%;
    background: var(--bg-card);
    border: 1px solid var(--btn-default-border);
    border-radius: 6px;
    padding: 6px 2.5rem 6px 10px;
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 140px;
    appearance: none;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239aa4b2' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 0.5rem center;
    background-repeat: no-repeat;
    background-size: 1.5em 1.5em;
}

.environment-filter__select:hover {
    border-color: var(--text-secondary);
}

.environment-filter__select:focus {
    outline: none;
    border-color: var(--text-accent);
    box-shadow: 0 0 0 1px var(--text-accent);
}

.environment-filter__select option {
    background: var(--bg-solid);
    color: var(--text-primary);
}
</style>
