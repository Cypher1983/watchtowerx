<script setup>
import { useDateTime } from '@/composables/useDateTime.js';
import { severityBadge } from '@/composables/usePackageAdvisories.js';

defineProps({
    // { reported_at, installed, vulnerable: [{ name, version, severity, advisories }] }, or null before BeaconX 9.3
    advisories: { type: Object, default: null },
});

const { formatDateTime, formatRelative } = useDateTime();
</script>

<template>
    <section v-if="advisories" class="package-advisories">
        <h3 class="section-title">
            Package Advisories
            <span class="section-hint" :title="formatDateTime(advisories.reported_at)">
                {{ advisories.installed }} Composer {{ advisories.installed === 1 ? 'package' : 'packages' }}, list from {{ formatRelative(advisories.reported_at) }}
            </span>
        </h3>

        <p v-if="!advisories.vulnerable.length" class="muted">
            No known security advisories affect the installed versions.
        </p>

        <div v-else class="table-wrap">
            <table class="advisory-table">
                <thead>
                    <tr>
                        <th>Package</th>
                        <th>Installed</th>
                        <th>Severity</th>
                        <th>Advisories</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="pkg in advisories.vulnerable" :key="pkg.name">
                        <td class="package-name">{{ pkg.name }}</td>
                        <td><code>{{ pkg.version }}</code></td>
                        <td>
                            <span class="status-badge" :class="`tone--${severityBadge(pkg.severity).tone}`">{{ severityBadge(pkg.severity).label }}</span>
                        </td>
                        <td class="advisory-list">
                            <div v-for="advisory in pkg.advisories" :key="advisory.advisory_id">
                                <a
                                    v-if="advisory.link"
                                    :href="advisory.link"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="advisory-link"
                                >{{ advisory.title }}</a>
                                <span v-else>{{ advisory.title }}</span>
                                <span v-if="advisory.cve" class="muted"> · {{ advisory.cve }}</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>

<style scoped>
.package-advisories {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.section-title {
    margin: 0 0 12px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.section-hint {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.table-wrap {
    overflow-x: auto;
}

.advisory-table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--text-sm);
}

.advisory-table th {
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

.advisory-table td {
    padding: 8px 10px;
    color: var(--text-primary);
    border-bottom: 1px solid var(--border-secondary);
    vertical-align: top;
}

.advisory-table tbody tr:last-child td {
    border-bottom: none;
}

.package-name {
    font-weight: 600;
    white-space: nowrap;
}

.advisory-list {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.advisory-link {
    color: var(--text-accent);
}

.advisory-link:hover {
    text-decoration: underline;
}

.muted {
    color: var(--text-secondary);
    font-size: var(--text-sm);
}

.status-badge {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: var(--radius-xs);
    border: 1px solid transparent;
    white-space: nowrap;
}

.tone--error   { color: var(--status-error);   background: color-mix(in srgb, var(--status-error) 12%, transparent);   border-color: color-mix(in srgb, var(--status-error) 25%, transparent); }
.tone--warning { color: var(--status-warning); background: color-mix(in srgb, var(--status-warning) 12%, transparent); border-color: color-mix(in srgb, var(--status-warning) 25%, transparent); }
.tone--info    { color: var(--text-accent);    background: color-mix(in srgb, var(--text-accent) 12%, transparent);    border-color: color-mix(in srgb, var(--text-accent) 25%, transparent); }
.tone--muted   { color: var(--text-secondary); background: color-mix(in srgb, var(--text-secondary) 12%, transparent); border-color: color-mix(in srgb, var(--text-secondary) 25%, transparent); }
</style>
