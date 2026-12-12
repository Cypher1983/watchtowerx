<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import IndexToolbar from '@/Components/Index/IndexToolbar.vue';
import EmptyState from '@/Components/Index/EmptyState.vue';
import Checkbox from '@/Components/Checkbox.vue';
import { useConfirm } from '@/composables/useConfirm.js';
import { useDateTime } from '@/composables/useDateTime.js';
import { useResourceLevels } from '@/composables/useResourceLevels.js';
import { HEALTH_FILTERS, useServerHealth } from '@/composables/useServerHealth.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';

const props = defineProps({
    servers: { type: Array, default: () => [] },
});

const can = computed(() => usePage().props.auth.user.can ?? {});
const search = ref('');
const showDeleted = ref(false);

// By the server's own environment, as on every page.
const { env, matches: inEnvironment } = useEnvironmentFilter();

const { healthOf, compareWorstFirst } = useServerHealth();

// The health filter and the sort live in the address, so a filtered list can be shared.
const query = new URLSearchParams(window.location.search);
const health = ref(HEALTH_FILTERS.some((f) => f.key === query.get('health')) ? query.get('health') : 'all');
const sort = ref(query.get('sort') === 'name' ? 'name' : 'worst');

watch([health, sort], () => {
    const url = new URL(window.location.href);
    health.value === 'all' ? url.searchParams.delete('health') : url.searchParams.set('health', health.value);
    sort.value === 'worst' ? url.searchParams.delete('sort') : url.searchParams.set('sort', sort.value);
    window.history.replaceState(window.history.state, '', url);
});

// Search, environment and deleted: what the health counts are taken over.
const searchedServers = computed(() => {
    const term = search.value.toLowerCase();

    return props.servers
        .filter((server) => showDeleted.value || !server.deleted_at)
        .filter((server) => inEnvironment(server.env_type))
        .filter((server) => !term || [server.name, server.hostname, server.location, server.isp?.name, ...(server.ip_addresses ?? [])]
            .some((value) => value && String(value).toLowerCase().includes(term)));
});

const healthFilters = computed(() => HEALTH_FILTERS.map((filter) => ({
    ...filter,
    count: searchedServers.value.filter((server) => filter.test(serverHealth(server), server)).length,
})));

const filteredServers = computed(() => {
    const filter = HEALTH_FILTERS.find((f) => f.key === health.value) ?? HEALTH_FILTERS[0];
    const shown = searchedServers.value.filter((server) => filter.test(serverHealth(server), server));

    return sort.value === 'name'
        ? shown.sort((a, b) => String(a.name).localeCompare(String(b.name)))
        : shown.sort(compareWorstFirst);
});

// The search, environment or health filter hid every server (with none at all, there is nothing to clear).
const isFiltered = computed(() => props.servers.length > 0 && (!!search.value || env.value !== 'all' || health.value !== 'all'));

const clearFilters = () => {
    search.value = '';
    env.value = 'all';
    health.value = 'all';
};

const specs = (server) => [
    server.cpu_cores ? `${server.cpu_cores} vCPU` : null,
    server.ram_gb ? `${server.ram_gb} GB RAM` : null,
    server.disk_gb ? `${server.disk_gb} GB disk` : null,
].filter(Boolean).join(' · ') || '—';

const { confirm } = useConfirm();

const deleteServer = async (server) => {
    const confirmed = await confirm({
        title: 'Delete Server',
        message: `Delete "${server.name}"? Its sites stay monitored and keep their history.`,
        confirmText: 'Delete Server',
    });
    if (confirmed) router.delete(route('servers.destroy', server.id));
};

const restoreServer = (server) => router.patch(route('servers.restore', server.id));

const { formatRelative } = useDateTime();

const { meters: metersOf } = useResourceLevels();
const meters = (server) => metersOf(server.latest_metrics);

const healthById = computed(() => new Map(props.servers.map((server) => [server.id, healthOf(server)])));
const serverHealth = (server) => healthById.value.get(server.id) ?? healthOf(server);

// The card's edge and pill: critical and warn stand out, the rest stay quiet.
const cardTone = (server) => {
    const { tone } = serverHealth(server);
    return tone === 'critical' || tone === 'warn' || tone === 'ok' ? tone : 'muted';
};
</script>

<template>
    <Head title="Servers" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Servers</h1>
                    <p class="text-sm text-muted mt-1">Where monitored sites are hosted: specs, hosting and tech stack</p>
                </div>
                <PrimaryButton v-if="can.manageServers" :href="route('servers.create')">Add Server</PrimaryButton>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <IndexToolbar
                    v-model:search="search"
                    search-placeholder="Search name, hostname, IP or provider…"
                    search-label="Search servers"
                    :shown="filteredServers.length"
                    :total="servers.length"
                    noun="servers"
                >
                    <template #filters>
                        <label for="servers-sort" class="sr-only">Sort servers</label>
                        <select id="servers-sort" v-model="sort" class="servers-sort">
                            <option value="worst">Sort: worst first</option>
                            <option value="name">Sort: name</option>
                        </select>
                        <EnvironmentFilter v-model="env" id="servers-environment" />
                        <label class="flex items-center gap-2 text-sm text-muted">
                            <Checkbox v-model:checked="showDeleted" />
                            Show deleted
                        </label>
                    </template>
                </IndexToolbar>

                <div class="health-chips" role="group" aria-label="Filter by health">
                    <button
                        v-for="filter in healthFilters"
                        :key="filter.key"
                        type="button"
                        class="health-chip"
                        :class="{ [`health-chip--${filter.key}`]: filter.count > 0 }"
                        :aria-pressed="health === filter.key"
                        @click="health = filter.key"
                    >
                        {{ filter.label }}
                        <span class="health-chip__count">{{ filter.count }}</span>
                    </button>
                </div>

                <!-- Cards: each server's health is the first thing you read. -->
                <ul v-if="filteredServers.length" class="server-grid" aria-label="Servers">
                    <li
                        v-for="server in filteredServers"
                        :key="server.id"
                        class="server-card"
                        :class="[`server-card--${cardTone(server)}`, { 'opacity-50': server.deleted_at }]"
                    >
                        <div class="server-card__head">
                            <div class="min-w-0">
                                <h2 class="server-card__name">
                                    <Link v-if="!server.deleted_at" :href="route('servers.show', server.id)">{{ server.name }}</Link>
                                    <span v-else>{{ server.name }}</span>
                                </h2>
                                <p class="server-card__host">{{ server.hostname || '—' }}<template v-if="server.ip_addresses?.length"> · {{ server.ip_addresses.join(', ') }}</template></p>
                            </div>
                            <span class="server-card__flag" :class="`server-card__flag--${cardTone(server)}`">{{ serverHealth(server).label }}</span>
                        </div>

                        <!-- Every problem in words, the most urgent first. -->
                        <ul v-if="serverHealth(server).problems.length" class="server-card__problems" aria-label="Problems">
                            <li v-for="problem in serverHealth(server).problems" :key="problem.text" :class="`server-card__level--${problem.tone}`">
                                {{ problem.text }}
                            </li>
                        </ul>

                        <div v-if="server.latest_metrics" class="server-card__meters">
                            <div v-for="m in meters(server)" :key="m.key" class="server-card__meter">
                                <span class="server-card__meter-label">
                                    <span>{{ m.label }}</span>
                                    <span class="server-card__meter-value" :class="`server-card__level--${m.level}`">{{ m.value === null ? '—' : `${m.value}%` }}</span>
                                </span>
                                <span
                                    role="meter"
                                    :aria-label="m.label"
                                    :aria-valuenow="m.value ?? 0"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-valuetext="m.value === null ? 'no data' : `${m.value}%`"
                                    class="server-card__track"
                                >
                                    <span class="server-card__fill" :class="`server-card__fill--${m.level}`" :style="{ width: `${m.value ?? 0}%` }" />
                                </span>
                            </div>
                        </div>
                        <p v-else class="server-card__nodata">No BeaconX reports from this server's sites yet.</p>

                        <dl class="server-card__facts">
                            <dt>Hosting</dt>
                            <dd>{{ server.isp?.name ?? '—' }}<template v-if="server.location"> · {{ server.location }}</template></dd>
                            <dt>Specs</dt>
                            <dd>{{ specs(server) }}</dd>
                            <dt>Sites</dt>
                            <dd>
                                {{ server.monitored_systems_count }}
                                <template v-if="server.up_count || server.down_count">
                                    · <span class="server-card__level--ok">{{ server.up_count }} up</span><template v-if="server.down_count"> · <span class="server-card__level--critical">{{ server.down_count }} down</span></template>
                                </template>
                            </dd>
                            <dt>Alerts (24h)</dt>
                            <dd>
                                <Link v-if="server.alerts_24h_count && !server.deleted_at" :href="route('servers.show', server.id)" class="hover:underline">{{ server.alerts_24h_count }}</Link>
                                <template v-else>{{ server.alerts_24h_count ?? 0 }}</template>
                            </dd>
                            <template v-if="server.latest_metrics">
                                <dt>Last report</dt>
                                <dd :class="{ 'server-card__stale': server.latest_metrics.stale }">{{ formatRelative(server.latest_metrics.reported_at) }}</dd>
                            </template>
                        </dl>

                        <div v-if="can.manageServers" class="server-card__actions">
                            <template v-if="!server.deleted_at">
                                <Link :href="route('servers.edit', server.id)" class="text-primary hover:underline">Edit<span class="sr-only">{{ ` ${server.name}` }}</span></Link>
                                <button type="button" class="text-red-400 hover:underline" @click="deleteServer(server)">Delete<span class="sr-only">{{ ` ${server.name}` }}</span></button>
                            </template>
                            <button v-else type="button" class="text-primary hover:underline" @click="restoreServer(server)">Restore<span class="sr-only">{{ ` ${server.name}` }}</span></button>
                        </div>
                    </li>
                </ul>
                <div v-else class="bg-dark-card rounded-lg border border-(--border-primary)">
                    <EmptyState
                        title="No servers found"
                        message="No servers recorded yet."
                        :filtered="isFiltered"
                        filtered-message="No servers match your search and filters."
                        @clear="clearFilters"
                    >
                        <template v-if="can.manageServers" #action>
                            <PrimaryButton :href="route('servers.create')">Add Server</PrimaryButton>
                        </template>
                    </EmptyState>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
/* As EnvironmentFilter's select, beside it. */
.servers-sort {
    background: var(--bg-card);
    border: 1px solid var(--btn-default-border);
    border-radius: 6px;
    padding: 6px 2.5rem 6px 10px;
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
    appearance: none;
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239aa4b2' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
    background-position: right 0.5rem center;
    background-repeat: no-repeat;
    background-size: 1.5em 1.5em;
}

.health-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.health-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border-radius: 999px;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
}

.health-chip:hover {
    color: var(--text-primary);
}

.health-chip[aria-pressed='true'] {
    border-color: var(--text-accent);
    color: var(--text-primary);
    background: color-mix(in srgb, var(--text-accent) 12%, var(--bg-card));
}

.health-chip:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.health-chip__count {
    min-width: 1.5rem;
    padding: 0 0.375rem;
    border-radius: 999px;
    background: var(--surface-strong);
    color: var(--text-primary);
    font-size: 0.75rem;
    font-variant-numeric: tabular-nums;
    text-align: center;
}

.health-chip--attention .health-chip__count,
.health-chip--silent .health-chip__count {
    color: var(--status-warning);
}

.health-chip--down .health-chip__count {
    color: var(--status-error);
}

.server-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
    gap: 1rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.server-card {
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    padding: 1.125rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

/* Servers that need attention get a coloured edge. */
.server-card--warn {
    border-color: color-mix(in srgb, var(--status-warning) 55%, transparent);
}

.server-card--critical {
    border-color: color-mix(in srgb, var(--status-error) 55%, transparent);
}

.server-card__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
}

.server-card__name {
    margin: 0;
    font-size: 1rem;
    font-weight: 600;
    color: var(--text-primary);
}

.server-card__name a:hover {
    text-decoration: underline;
}

.server-card__host {
    margin: 0.125rem 0 0;
    color: var(--text-muted);
    font-size: 0.75rem;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    overflow-wrap: anywhere;
}

.server-card__flag {
    flex: none;
    padding: 2px 10px;
    border-radius: 999px;
    border: 1px solid currentColor;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
}

.server-card__flag--ok { color: var(--status-success); }
.server-card__flag--warn { color: var(--status-warning); }
.server-card__flag--critical { color: var(--status-error); }
.server-card__flag--muted { color: var(--text-secondary); }

.server-card__problems {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 0.8125rem;
    font-weight: 500;
}

.server-card__problems li::before {
    content: '';
    display: inline-block;
    width: 6px;
    height: 6px;
    margin-right: 0.5rem;
    border-radius: 50%;
    background: currentColor;
    vertical-align: middle;
}

.server-card__meters {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.75rem;
}

.server-card__meter {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
}

.server-card__meter-label {
    display: flex;
    justify-content: space-between;
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.server-card__meter-value {
    font-variant-numeric: tabular-nums;
}

.server-card__level--ok { color: var(--text-primary); }
.server-card__level--warn { color: var(--status-warning); }
.server-card__level--critical { color: var(--status-error); }

.server-card__track {
    display: block;
    height: 6px;
    border-radius: 3px;
    background: var(--surface-strong);
    overflow: hidden;
}

.server-card__fill {
    display: block;
    height: 100%;
    border-radius: 3px;
}

.server-card__fill--ok { background: var(--text-accent); }
.server-card__fill--warn { background: var(--status-warning); }
.server-card__fill--critical { background: var(--status-error); }

.server-card__nodata {
    margin: 0;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.server-card__facts {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 0.25rem 0.875rem;
    margin: 0;
    font-size: 0.8125rem;
}

.server-card__facts dt {
    color: var(--text-muted);
}

.server-card__facts dd {
    margin: 0;
    color: var(--text-primary);
}

.server-card__stale {
    color: var(--status-warning) !important;
}

.server-card__actions {
    display: flex;
    gap: 1rem;
    margin-top: auto;
    padding-top: 0.5rem;
    border-top: 1px solid var(--border-primary);
    font-size: 0.875rem;
}
</style>
