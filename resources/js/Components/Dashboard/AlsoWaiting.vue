<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useSystemHealth } from '@/composables/useSystemHealth.js';

// What else needs someone, besides the sites that are down: cron jobs with a
// problem and vulnerable packages (a chip per site, opening the site), and OS
// updates (a chip per server, opening the server).
const props = defineProps({
    // The dashboard's systems (cron problems ride along on each).
    systems: { type: Array, default: () => [] },
    // { [systemId]: count } of vulnerable packages; null until it has loaded.
    vulnerablePackages: { type: Object, default: null },
    // [{ id, name, security, pending, reboot_required }] per server; null until it has loaded.
    osUpdates: { type: Array, default: null },
});

const { cronLine } = useSystemHealth();

const cronChips = computed(() => props.systems
    .filter((system) => cronLine(system))
    .map((system) => ({
        id: system.id,
        name: system.name,
        text: cronLine(system).text,
        href: route('monitored-sites.dashboard', system.id),
    })));

const packageChips = computed(() => {
    const counts = props.vulnerablePackages ?? {};

    return props.systems
        .filter((system) => counts[system.id] > 0)
        .map((system) => ({
            id: system.id,
            name: system.name,
            text: `${counts[system.id]} vulnerable ${counts[system.id] === 1 ? 'package' : 'packages'}`,
            href: route('monitored-sites.dashboard', system.id),
        }));
});

// "4 security updates · reboot required"
const updatesText = (server) => [
    server.security > 0 ? `${server.security} security ${server.security === 1 ? 'update' : 'updates'}` : null,
    server.reboot_required ? 'reboot required' : null,
].filter(Boolean).join(' · ');

const updateChips = computed(() => (props.osUpdates ?? []).map((server) => ({
    id: server.id,
    name: server.name,
    text: updatesText(server),
    href: route('servers.show', server.id),
})));

const rows = computed(() => [
    { key: 'cron', label: 'Cron jobs', chips: cronChips.value },
    { key: 'packages', label: 'Packages', chips: packageChips.value },
    { key: 'updates', label: 'OS updates', chips: updateChips.value },
].filter((row) => row.chips.length));
</script>

<template>
    <section v-if="rows.length" class="also-waiting" aria-labelledby="also-waiting-title">
        <h2 id="also-waiting-title" class="also-waiting__title">Also waiting</h2>
        <div v-for="row in rows" :key="row.key" class="also-waiting__row">
            <span class="also-waiting__label">{{ row.label }}</span>
            <ul class="also-waiting__chips">
                <li v-for="chip in row.chips" :key="chip.id">
                    <Link :href="chip.href" class="also-waiting__chip">
                        <span class="also-waiting__name">{{ chip.name }}</span>
                        <span class="also-waiting__text">{{ chip.text }}</span>
                    </Link>
                </li>
            </ul>
        </div>
    </section>
</template>

<style scoped>
.also-waiting {
    grid-column: span 12;
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px 18px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 40%, transparent);
    border-radius: 12px;
    background: color-mix(in srgb, var(--status-warning) 8%, var(--bg-solid));
}

.also-waiting__title {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 600;
}

.also-waiting__row {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 8px 12px;
}

.also-waiting__label {
    min-width: 5.5rem;
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.also-waiting__chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.also-waiting__chip {
    display: inline-flex;
    align-items: baseline;
    gap: 6px;
    min-height: 2rem;
    padding: 0.25rem 0.625rem;
    border: 1px solid var(--border-primary);
    border-radius: 9999px;
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.8125rem;
    text-decoration: none;
}

.also-waiting__chip:hover {
    background: var(--bg-hover);
}

.also-waiting__name {
    font-weight: 600;
}

.also-waiting__text {
    color: var(--status-warning);
}
</style>
