<script setup>
import { ENVIRONMENTS } from '@/composables/useEnvironmentFilter.js';

// The environment a page shows, as useEnvironmentFilter's env ref.
const model = defineModel({ type: String, required: true });

defineProps({
    id: { type: String, default: 'environment-filter' },
});
</script>

<template>
    <div>
        <label :for="id" class="sr-only">Environment</label>
        <select
            :id="id"
            v-model="model"
            class="w-full rounded-md border border-white/10 bg-dark-card text-light text-sm px-3 py-2 focus:border-primary focus:ring-1 focus:ring-primary"
        >
            <option v-for="env in ENVIRONMENTS" :key="env.value" :value="env.value">{{ env.label }}</option>
        </select>
    </div>
</template>
