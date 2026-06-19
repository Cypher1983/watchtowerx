<script setup>
defineProps({
    /** 'default' | 'elevated' | 'flat' */
    variant: {
        type: String,
        default: 'default',
    },
    /** Remove all padding */
    noPadding: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div
        class="app-card"
        :class="[`app-card--${variant}`, { 'app-card--no-padding': noPadding }]"
    >
        <slot />
    </div>
</template>

<style scoped>
.app-card {
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-radius: 0.5rem;
    padding: 1.25rem;
    color: var(--text-primary);
}

.app-card--elevated {
    background: var(--bg-secondary);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.2);
}

.app-card--flat {
    border-color: var(--border-secondary);
    box-shadow: none;
}

.app-card--no-padding {
    padding: 0;
}
</style>
