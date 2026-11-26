<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <Link
        :href="href"
        class="dropdown-link block w-full px-4 py-2 text-start text-sm leading-5 text-theme-secondary transition duration-150 ease-in-out hover:bg-theme-primary hover:text-theme-accent focus:bg-theme-primary focus:outline-hidden"
    >
        <slot />
    </Link>
</template>

<style>
.dropdown-link {
    color: var(--text-secondary);
}

.dropdown-link:hover {
    background: var(--bg-primary);
    color: var(--text-accent);
}

/* Focus only swapped to the page background, which is nearly the menu's own
   colour, so keyboard users couldn't see which item they were on. */
.dropdown-link:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
    background: var(--bg-hover);
    color: var(--text-accent);
}

.text-theme-accent {
    color: var(--text-accent);
}
</style>
