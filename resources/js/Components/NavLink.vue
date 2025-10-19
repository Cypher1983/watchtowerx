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
        ? 'inline-flex items-center px-1 pt-1 border-b-2 border-accent text-sm font-medium leading-5 text-light focus:outline-none focus:border-accent-dark transition duration-150 ease-in-out'
        : 'inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-muted hover:text-light hover:border-white/20 focus:outline-none focus:text-light focus:border-white/20 transition duration-150 ease-in-out',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>

<style>
.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}

.border-accent {
    border-color: #6ee7b7;
}

.border-accent-dark {
    border-color: #5dd7a5;
}
</style>
