<script setup>
import { computed } from 'vue';

const emit = defineEmits(['update:checked']);

const props = defineProps({
    checked: {
        type: [Array, Boolean],
        required: true,
    },
    value: {
        default: null,
    },
});

const proxyChecked = computed({
    get() {
        return props.checked;
    },

    set(val) {
        emit('update:checked', val);
    },
});
</script>

<template>
    <input
        type="checkbox"
        :value="value"
        v-model="proxyChecked"
        class="rounded border border-white/10 bg-dark-card text-primary shadow-sm focus:ring-primary focus:ring-1 transition-colors"
    />
</template>

<style scoped>
.bg-dark-card {
    background: var(--bg-card);
}

.text-primary {
    color: var(--primary);
}

.ring-primary {
    --tw-ring-color: var(--primary);
}
</style>
