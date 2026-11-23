<script setup>
import { onMounted, ref } from 'vue';

defineProps({
    modelValue: {
        type: String,
        required: true,
    },
});

defineEmits(['update:modelValue']);

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <textarea
        ref="input"
        class="rounded-md border border-(--border-primary) bg-(--bg-card) text-light placeholder:text-(--text-secondary) shadow-xs transition-colors focus:outline-none focus:border-(--text-accent) focus:ring-1 focus:ring-(--text-accent)"
        :value="modelValue"
        @input="$emit('update:modelValue', $event.target.value)"
    >
    </textarea>
</template>