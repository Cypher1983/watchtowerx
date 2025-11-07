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
        class="rounded-md border border-white/10 bg-dark-card text-light placeholder-muted shadow-sm focus:border-primary focus:ring-primary focus:ring-1 transition-colors"
        v-model="model"
        ref="input"
    />
</template>

<style scoped>
.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-dark-card {
    background: var(--bg-card);
}

.placeholder-muted::placeholder {
    color: var(--text-secondary);
}

.border-primary {
    border-color: var(--primary);
}

.text-primary {
    color: var(--primary);
}

.ring-primary {
    --tw-ring-color: var(--primary);
}
</style>
