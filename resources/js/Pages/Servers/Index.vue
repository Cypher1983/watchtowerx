<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import IndexToolbar from '@/Components/Index/IndexToolbar.vue';
import EmptyState from '@/Components/Index/EmptyState.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useResourceLevels } from '@/composables/useResourceLevels.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';

const props = defineProps({
    servers: { type: Array, default: () => [] },
});

const can = computed(() => usePage().props.auth.user.can ?? {});
const search = ref('');
const showDeleted = ref(false);
const serverToDelete = ref(null);

// By the server's own environment, as on every page.
const { env, matches: inEnvironment } = useEnvironmentFilter();

const filteredServers = computed(() => {
    const term = search.value.toLowerCase();

    return props.servers
        .filter((server) => showDeleted.value || !server.deleted_at)
        .filter((server) => inEnvironment(server.env_type))
        .filter((server) => !term || [server.name, server.hostname, server.location, server.isp?.name, ...(server.ip_addresses ?? [])]
            .some((value) => value && String(value).toLowerCase().includes(term)));
});

// The search or environment hid every server (with none at all, there is nothing to clear).
const isFiltered = computed(() => !!search.value || (env.value !== 'all' && props.servers.length > 0));

const clearFilters = () => {
    search.value = '';
    env.value = 'all';
};

const specs = (server) => [
    server.cpu_cores ? `${server.cpu_cores} vCPU` : null,
    server.ram_gb ? `${server.ram_gb} GB RAM` : null,
    server.disk_gb ? `${server.disk_gb} GB disk` : null,
].filter(Boolean).join(' · ') || '—';

const deleteServer = () => {
    router.delete(route('servers.destroy', serverToDelete.value.id), {
        onFinish: () => { serverToDelete.value = null; },
    });
};

const restoreServer = (server) => router.patch(route('servers.restore', server.id));

const { formatRelative } = useDateTime();

const cronText = (count) => `${count} ${count === 1 ? 'needs' : 'need'} attention`;

const { meters: metersOf, busiest } = useResourceLevels();
const meters = (server) => metersOf(server.latest_metrics);

// The one thing to know about a server first; the most urgent wins.
const flag = (server) => {
    if (server.deleted_at) return { text: 'Deleted', tone: 'muted' };
    if (!server.is_active) return { text: 'Inactive', tone: 'muted' };
    if (server.down_count) return { text: `${server.down_count} ${server.down_count === 1 ? 'site' : 'sites'} down`, tone: 'critical' };
    if (!server.latest_metrics) return { text: 'No beacon', tone: 'muted' };
    if (server.latest_metrics.stale) return { text: 'Silent', tone: 'warn' };
    if (server.beacon_silent_count) return { text: `${server.beacon_silent_count} ${server.beacon_silent_count === 1 ? 'beacon' : 'beacons'} silent`, tone: 'warn' };
    const worst = busiest(server.latest_metrics);
    if (worst && worst.level !== 'ok') return { text: `${worst.label} ${worst.value}%`, tone: worst.level };
    return { text: 'OK', tone: 'ok' };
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
                        <EnvironmentFilter v-model="env" id="servers-environment" />
                        <label class="flex items-center gap-2 text-sm text-muted">
                            <Checkbox v-model:checked="showDeleted" />
                            Show deleted
                        </label>
                    </template>
                </IndexToolbar>

                <!-- Cards: each server's health is the first thing you read. -->
                <ul v-if="filteredServers.length" class="server-grid" aria-label="Servers">
                    <li
                        v-for="server in filteredServers"
                        :key="server.id"
                        class="server-card"
                        :class="[`server-card--${flag(server).tone}`, { 'opacity-50': server.deleted_at }]"
                    >
                        <div class="server-card__head">
                            <div class="min-w-0">
                                <h2 class="server-card__name">
                                    <Link v-if="!server.deleted_at" :href="route('servers.show', server.id)">{{ server.name }}</Link>
                                    <span v-else>{{ server.name }}</span>
                                </h2>
                                <p class="server-card__host">{{ server.hostname || '—' }}<template v-if="server.ip_addresses?.length"> · {{ server.ip_addresses.join(', ') }}</template></p>
                            </div>
                            <span class="server-card__flag" :class="`server-card__flag--${flag(server).tone}`">{{ flag(server).text }}</span>
                        </div>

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
                            <template v-if="server.beacon_silent_count">
                                <dt>Beacons</dt>
                                <dd class="server-card__level--warn">{{ server.beacon_silent_count }} silent</dd>
                            </template>
                            <template v-if="server.cron_problem_count">
                                <dt>Cron jobs</dt>
                                <dd class="server-card__level--warn">{{ cronText(server.cron_problem_count) }}</dd>
                            </template>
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
                                <button type="button" class="text-red-400 hover:underline" @click="serverToDelete = server">Delete<span class="sr-only">{{ ` ${server.name}` }}</span></button>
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

        <ConfirmationModal
            :show="!!serverToDelete"
            title="Delete Server"
            :message="`Delete &quot;${serverToDelete?.name}&quot;? Its sites stay monitored and keep their history.`"
            confirm-text="Delete Server"
            cancel-text="Cancel"
            type="danger"
            @confirm="deleteServer"
            @cancel="serverToDelete = null"
            @close="serverToDelete = null"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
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
