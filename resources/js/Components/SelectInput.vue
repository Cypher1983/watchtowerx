<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: [String, Number],
    required: true,
});

const select = ref(null);

const props = defineProps({
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: 'Select an option',
    },
});

onMounted(() => {
    if (select.value && select.value.hasAttribute('autofocus')) {
        select.value.focus();
    }
});

defineExpose({ focus: () => select.value?.focus() });
</script>

<template>
    <select
        class="select-input"
        v-model="model"
        ref="select"
    >
        <option value="" disabled v-if="placeholder">{{ placeholder }}</option>
        <slot>
            <option
                v-for="option in options"
                :key="option.value || option"
                :value="option.value || option"
            >
                {{ option.label || option }}
            </option>
        </slot>
    </select>
</template>

<style scoped>
.select-input {
    background: var(--bg-card);
    border: 1px solid var(--btn-default-border);
    border-radius: 6px;
    padding: 6px 10px;
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 120px;
    appearance: none;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239aa4b2' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 0.5rem center;
    background-repeat: no-repeat;
    background-size: 1.5em 1.5em;
    padding-right: 2.5rem;
}

.select-input:hover {
    border-color: var(--text-secondary);
}

/* --primary was never defined, so focus showed no colour at all. */
.select-input:focus {
    outline: none;
    border-color: var(--text-accent);
    box-shadow: 0 0 0 1px var(--text-accent);
}

/* Native option lists need an opaque background. */
.select-input option {
    background: var(--bg-solid);
    color: var(--text-primary);
}
</style>