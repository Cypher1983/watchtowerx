<script setup>
import AppButton from '@/Components/AppButton.vue';

// AppButton's primary variant. Submits by default, as it always has.
defineProps({
    type: { type: String, default: 'submit' },
    size: { type: String, default: 'md' },
    href: { type: String, default: null },
    method: { type: String, default: 'get' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
</script>

<template>
    <AppButton
        variant="primary"
        :type="type"
        :size="size"
        :href="href"
        :method="method"
        :loading="loading"
        :disabled="disabled"
    >
        <slot />
    </AppButton>
</template>
