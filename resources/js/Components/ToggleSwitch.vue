<template>
    <!-- type="button": inside a form a bare <button> submits it, so flipping a
         switch in the mailbox forms used to save the whole form. -->
    <button
        type="button"
        @click="$emit('toggle')"
        class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-hidden focus:ring-2 focus:ring-offset-2"
        :class="isActive ? 'bg-(--status-success) focus:ring-(--status-success)' : 'bg-gray-600 focus:ring-gray-500'"
        :style="{'--tw-ring-offset-color': 'var(--bg-card)'}"
        :disabled="disabled"
        :title="tooltip || undefined"
        role="switch"
        :aria-checked="isActive"
        :aria-label="label || tooltip || undefined"
    >
        <span
            class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
            :class="isActive ? 'translate-x-6' : 'translate-x-1'"
        />
    </button>
</template>

<script setup>
defineProps({
    isActive: {
        type: Boolean,
        required: true
    },
    disabled: {
        type: Boolean,
        default: false
    },
    tooltip: {
        type: String,
        default: null
    },
    // What the switch turns on/off, for screen readers ("Mark emails as
    // seen"). Falls back to the tooltip; give one where there's no tooltip.
    label: {
        type: String,
        default: null
    }
});

defineEmits(['toggle']);
</script>

<style scoped>
/* Ensure smooth transitions */
button {
    transition-property: background-color, box-shadow;
    transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
    transition-duration: 200ms;
}

button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Focus visible for accessibility */
button:focus-visible {
    outline: 2px solid var(--status-success);
    outline-offset: 2px;
}
</style>