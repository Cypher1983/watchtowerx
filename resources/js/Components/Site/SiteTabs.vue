<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

// The two pages of a site, as one page with two tabs.
const props = defineProps({
    siteId: { type: [Number, String], required: true },
});

const tabs = computed(() => [
    { label: 'Overview', href: route('monitored-sites.dashboard', props.siteId), current: route().current('monitored-sites.dashboard') },
    { label: 'History & details', href: route('monitored-sites.show', props.siteId), current: route().current('monitored-sites.show') },
]);
</script>

<template>
    <nav aria-label="Site sections" class="site-tabs">
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="tab.href"
            :aria-current="tab.current ? 'page' : undefined"
            class="site-tab"
            :class="{ 'site-tab--current': tab.current }"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>

<style scoped>
.site-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    margin-top: 1rem;
    border-bottom: 1px solid var(--border-primary);
}

.site-tab {
    display: inline-flex;
    align-items: center;
    min-height: 2.5rem;
    padding: 0 0.875rem;
    margin-bottom: -1px;
    border-bottom: 2px solid transparent;
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
    text-decoration: none;
}

.site-tab:hover {
    color: var(--text-primary);
}

.site-tab:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.site-tab--current {
    border-bottom-color: var(--text-accent);
    color: var(--text-primary);
    font-weight: 600;
}
</style>
