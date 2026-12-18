<script setup>
import { computed, ref, watch } from 'vue';
import AppBadge from '@/Components/AppBadge.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// Everything the site has installed (Composer, and npm from BeaconX 9.4) and
// what changed in the last month, from PackageInventoryService.
const props = defineProps({
    // { change_days, composer: { reported_at, installed_total, installed: [{ name, version, since }], changes: [{ kind, name, from, to, at }] } | null, npm: … | null }
    inventory: { type: Object, required: true },
});

const { formatDate, formatDateTime, formatRelative } = useDateTime();

const ecosystems = computed(() => [
    { key: 'composer', label: 'Composer', data: props.inventory.composer },
    { key: 'npm', label: 'npm', data: props.inventory.npm },
].filter((ecosystem) => ecosystem.data));

const selected = ref(ecosystems.value[0]?.key ?? 'composer');
watch(ecosystems, (list) => {
    if (!list.some((ecosystem) => ecosystem.key === selected.value)) {
        selected.value = list[0]?.key ?? 'composer';
    }
});

const current = computed(() => ecosystems.value.find((ecosystem) => ecosystem.key === selected.value)?.data ?? null);

const search = ref('');
const term = computed(() => search.value.trim().toLowerCase());
const matches = (name) => term.value === '' || name.toLowerCase().includes(term.value);

const changes = computed(() => (current.value?.changes ?? []).filter((change) => matches(change.name)));
const installed = computed(() => (current.value?.installed ?? []).filter((pkg) => matches(pkg.name)));

const KIND = {
    added: { label: 'Added', tone: 'ok' },
    removed: { label: 'Removed', tone: 'neutral' },
    upgraded: { label: 'Upgraded', tone: 'info' },
    downgraded: { label: 'Downgraded', tone: 'warning' },
    changed: { label: 'Changed', tone: 'info' },
};
const kind = (key) => KIND[key] ?? { label: key, tone: 'neutral' };
</script>

<template>
    <section v-if="ecosystems.length" class="package-inventory">
        <header class="inventory-header">
            <div class="inventory-switch" role="tablist" aria-label="Package manager">
                <button
                    v-for="ecosystem in ecosystems"
                    :key="ecosystem.key"
                    type="button"
                    role="tab"
                    :aria-selected="selected === ecosystem.key"
                    class="inventory-switch__button"
                    :class="{ 'is-active': selected === ecosystem.key }"
                    @click="selected = ecosystem.key"
                >
                    {{ ecosystem.label }}
                    <span class="inventory-switch__count">{{ ecosystem.data.installed_total }}</span>
                </button>
            </div>
            <input
                v-model="search"
                type="search"
                class="inventory-search"
                placeholder="Filter packages"
                aria-label="Filter packages"
            />
        </header>

        <template v-if="current">
            <h3 class="section-title">
                Changes in the last {{ inventory.change_days }} days
            </h3>
            <p v-if="!changes.length" class="muted">
                {{ term ? 'No changes match.' : 'Nothing was added, removed or changed.' }}
            </p>
            <ul v-else class="change-list">
                <li v-for="change in changes" :key="`${change.kind}-${change.name}-${change.at}`" class="change-row">
                    <AppBadge :tone="kind(change.kind).tone" size="sm">{{ kind(change.kind).label }}</AppBadge>
                    <span class="package-name">{{ change.name }}</span>
                    <span class="versions">
                        <code v-if="change.from">{{ change.from }}</code>
                        <span v-if="change.from && change.to" aria-hidden="true">→</span>
                        <code v-if="change.to">{{ change.to }}</code>
                    </span>
                    <span class="change-time" :title="formatDateTime(change.at)">{{ formatRelative(change.at) }}</span>
                </li>
            </ul>

            <h3 class="section-title section-title--spaced">
                Installed
                <span class="section-hint" :title="formatDateTime(current.reported_at)">
                    {{ current.installed_total }} {{ current.installed_total === 1 ? 'package' : 'packages' }}, list from {{ formatRelative(current.reported_at) }}
                </span>
            </h3>
            <p v-if="current.installed.length < current.installed_total" class="muted">
                Showing the first {{ current.installed.length }} by name.
            </p>
            <p v-if="!installed.length" class="muted">No packages match.</p>
            <div v-else class="table-wrap">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Package</th>
                            <th>Version</th>
                            <th>Installed since</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="pkg in installed" :key="`${pkg.name}@${pkg.version}`">
                            <td class="package-name">{{ pkg.name }}</td>
                            <td><code>{{ pkg.version }}</code></td>
                            <td :title="formatDateTime(pkg.since)">{{ formatDate(pkg.since) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</template>

<style scoped>
.package-inventory {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.inventory-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}

.inventory-switch {
    display: inline-flex;
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-sm);
    overflow: hidden;
}

.inventory-switch__button {
    padding: 6px 12px;
    font-size: var(--text-sm);
    color: var(--text-secondary);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.inventory-switch__button.is-active {
    background: var(--surface-strong);
    color: var(--text-primary);
    font-weight: 600;
}

.inventory-switch__count {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.inventory-search {
    min-width: 220px;
    font-size: var(--text-sm);
    padding: 6px 10px;
    border-radius: var(--radius-sm);
    border: 1px solid var(--border-secondary);
    background: var(--surface-subtle);
    color: var(--text-primary);
}

.section-title {
    margin: 0 0 8px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.section-title--spaced {
    margin-top: 20px;
}

.section-hint {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.change-list {
    display: flex;
    flex-direction: column;
}

.change-row {
    display: grid;
    grid-template-columns: 96px minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    border-bottom: 1px solid var(--border-secondary);
    font-size: var(--text-sm);
    color: var(--text-primary);
}

.change-row:last-child {
    border-bottom: none;
}

.versions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--text-secondary);
}

.change-time {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    white-space: nowrap;
}

.table-wrap {
    overflow-x: auto;
    max-height: 480px;
    overflow-y: auto;
}

.inventory-table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--text-sm);
}

.inventory-table th {
    position: sticky;
    top: 0;
    background: var(--bg-hover);
    text-align: left;
    font-size: var(--text-xs);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-secondary);
    padding: 8px 10px;
    border-bottom: 1px solid var(--border-secondary);
    white-space: nowrap;
}

.inventory-table td {
    padding: 6px 10px;
    color: var(--text-primary);
    border-bottom: 1px solid var(--border-secondary);
}

.inventory-table tbody tr:last-child td {
    border-bottom: none;
}

.package-name {
    font-weight: 600;
    overflow-wrap: anywhere;
}

.muted {
    color: var(--text-secondary);
    font-size: var(--text-sm);
}

@media (max-width: 640px) {
    .change-row {
        grid-template-columns: 1fr;
        gap: 4px;
    }
}
</style>
