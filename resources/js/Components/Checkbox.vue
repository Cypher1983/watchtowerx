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
        class="checkbox-input rounded-sm cursor-pointer shadow-xs transition-colors focus:outline-hidden focus:ring-1"
    />
</template>

<style scoped>
.checkbox-input {
    appearance: none;
    -webkit-appearance: none;
    width: 1rem;
    height: 1rem;
    background-color: var(--bg-card);
    /* A control's outline needs ≥ 3:1 to be seen; --text-muted is ≥ 4.5:1 in every theme. */
    border: 1px solid var(--text-muted);
    flex-shrink: 0;
}

.checkbox-input:checked {
    background-color: var(--status-success);
    border-color: var(--status-success);
    background-image: url("data:image/svg+xml,%3csvg viewBox='0 0 16 16' fill='white' xmlns='http://www.w3.org/2000/svg'%3e%3cpath d='M12.207 4.793a1 1 0 010 1.414l-5 5a1 1 0 01-1.414 0l-2-2a1 1 0 011.414-1.414L6.5 9.086l4.293-4.293a1 1 0 011.414 0z'/%3e%3c/svg%3e");
    background-size: 100% 100%;
    background-position: center;
    background-repeat: no-repeat;
}

.checkbox-input:focus {
    box-shadow: 0 0 0 1px var(--status-success);
}
</style>
