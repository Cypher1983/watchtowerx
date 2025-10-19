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
        class="dropdown-link block w-full px-4 py-2 text-start text-sm leading-5 text-gray-300 transition duration-150 ease-in-out hover:bg-white/5 hover:text-accent focus:bg-white/5 focus:outline-none"
    >
        <slot />
    </Link>
</template>

<style>
.dropdown-link {
    color: #e6eef6;
}

.dropdown-link:hover {
    background: rgba(110, 231, 183, 0.1);
    color: #6ee7b7;
}

.text-accent {
    color: #6ee7b7;
}
</style>
