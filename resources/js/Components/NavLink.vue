<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: {
        type: String,
        required: true,
    },
    active: {
        type: Boolean,
    },
});

const classes = computed(() =>
    props.active
        ? 'nav-link nav-link--active'
        : 'nav-link nav-link--inactive',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>

<style scoped>
.nav-link {
    display: inline-flex;
    align-items: center;
    padding: 0 0.25rem;
    padding-top: 0.25rem;
    border-bottom: 2px solid transparent;
    font-size: 0.875rem;
    font-weight: 500;
    line-height: 1.25rem;
    text-decoration: none;
    transition: color 150ms ease-in-out, border-color 150ms ease-in-out;
}

.nav-link--active {
    border-bottom-color: var(--nav-active-indicator);
    color: var(--text-primary);
}

.nav-link--inactive {
    color: var(--text-secondary);
}

.nav-link--inactive:hover {
    color: var(--text-primary);
    border-bottom-color: var(--border-primary);
}

.nav-link:focus {
    outline: none;
    color: var(--text-primary);
    border-bottom-color: var(--nav-active-indicator);
}
</style>
