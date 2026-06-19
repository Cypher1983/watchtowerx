<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, required: true },
    active: { type: Boolean, default: false },
    method: { type: String, default: 'get' },
    as: { type: String, default: 'a' },
});
</script>

<template>
    <Link
        :href="href"
        :method="method"
        :as="as"
        :class="['responsive-nav-link', active ? 'responsive-nav-link--active' : 'responsive-nav-link--inactive']"
    >
        <slot />
    </Link>
</template>

<style scoped>
.responsive-nav-link {
    display: block;
    width: 100%;
    padding: 0.5rem 1rem 0.5rem 0.75rem;
    border-left: 4px solid transparent;
    font-size: var(--text-base, 1rem);
    font-weight: 500;
    text-align: start;
    text-decoration: none;
    transition: color 150ms ease-in-out, background 150ms ease-in-out, border-color 150ms ease-in-out;
}

.responsive-nav-link--active {
    border-left-color: var(--text-accent);
    color: var(--text-accent);
    background: var(--bg-hover);
}

.responsive-nav-link--inactive {
    color: var(--text-secondary);
}

.responsive-nav-link--inactive:hover {
    color: var(--text-primary);
    background: var(--bg-hover);
    border-left-color: var(--border-primary);
}

.responsive-nav-link:focus {
    outline: none;
    color: var(--text-primary);
    background: var(--bg-hover);
    border-left-color: var(--text-accent);
}
</style>
