<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input
        class="rounded-md border bg-dark-card text-light placeholder-muted shadow-xs focus:ring-1 transition-colors input-border"
        v-model="model"
        ref="input"
    />
</template>

<style scoped>

.bg-dark-card {
    background: var(--bg-card);
}

.placeholder-muted::placeholder {
    color: var(--text-secondary);
}

.input-border {
    border-color: var(--border-primary);
}

.input-border:focus {
    border-color: var(--text-accent);
    --tw-ring-color: var(--text-accent);
    outline: none;
}
</style>
