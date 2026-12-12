<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

// One "Alerts" area: the three alert pages share this tab row, and each tab
// only shows for people allowed to open that page.
const page = usePage();

const tabs = computed(() => {
    const can = page.props.auth?.user?.can ?? {};

    return [
        { label: 'System alerts', route: 'recent-alerts', pattern: 'recent-alerts', allowed: can.viewAlerts },
        { label: 'Telegram activity', route: 'telegram-activity', pattern: 'telegram-activity*', allowed: can.viewTelegramActivities },
        { label: 'Errors', route: 'errors.index', pattern: 'errors.*', allowed: can.manageErrors },
    ]
        .filter((tab) => tab.allowed)
        .map((tab) => ({ ...tab, current: route().current(tab.pattern) }));
});
</script>

<template>
    <nav v-if="tabs.length > 1" aria-label="Alerts sections" class="alerts-tabs">
        <Link
            v-for="tab in tabs"
            :key="tab.route"
            :href="route(tab.route)"
            :aria-current="tab.current ? 'page' : undefined"
            class="alerts-tab"
            :class="{ 'alerts-tab--current': tab.current }"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>

<style scoped>
.alerts-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    margin-top: 1rem;
    border-bottom: 1px solid var(--border-primary);
}

.alerts-tab {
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

.alerts-tab:hover {
    color: var(--text-primary);
}

.alerts-tab:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.alerts-tab--current {
    border-bottom-color: var(--text-accent);
    color: var(--text-primary);
    font-weight: 600;
}
</style>
