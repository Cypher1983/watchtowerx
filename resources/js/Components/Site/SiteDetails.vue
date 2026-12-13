<script setup>
import { Link } from '@inertiajs/vue3';
import SignalBadges from '@/Components/SignalBadges.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { expiryState, expiryToneClass } from '@/utils/expiry.js';

// How a site is set up: what it is, how it is monitored, and its BeaconX agent.
defineProps({
    site: { type: Object, required: true },
});

const { formatDateTime } = useDateTime();
const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');

const getStatusColor = (status) => {
    switch (status) {
        case 'Up':      return 'text-green-400 bg-green-400/10 border-green-400/20';
        case 'Down':    return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'Warning': return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        default:        return 'text-muted bg-(--surface-subtle) border-(--border-primary)';
    }
};

// The daily expiry check's findings for the certificate and the domain.
const expiryRows = (site) => [
    { key: 'ssl', label: 'TLS certificate', date: site.ssl_expires_at, error: site.ssl_error, checked: site.ssl_checked_at, extra: site.ssl_issuer ? `Issued by ${site.ssl_issuer}` : null },
    { key: 'domain', label: 'Domain registration', date: site.domain_expires_at, error: site.domain_error, checked: site.domain_checked_at, extra: null },
].map((row) => ({ ...row, state: expiryState(row.date) }));

const dbTypeLabels = {
    mysql:   'MySQL',
    mariadb: 'MariaDB',
    pgsql:   'PostgreSQL',
    sqlsrv:  'SQL Server (MSSQL)',
};
</script>

<template>
    <div class="site-details">
        <section aria-labelledby="site-details-about">
            <h2 id="site-details-about" class="site-details__heading">About</h2>
            <!-- Maintenance window banner -->
            <div
                v-if="site.maintenance_starts_at && site.maintenance_ends_at && new Date() >= new Date(site.maintenance_starts_at) && new Date() <= new Date(site.maintenance_ends_at)"
                class="mb-5 flex items-start gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm"
            >
                <svg class="w-4 h-4 mt-0.5 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                <div>
                    <p class="font-medium text-amber-300">Maintenance window active</p>
                    <p class="text-xs text-amber-400/80 mt-0.5">
                        Until {{ formatDateTime(site.maintenance_ends_at) }}
                        <span v-if="site.maintenance_suppress_alerts"> · Alerts suppressed</span>
                        <span v-if="site.maintenance_suppress_status_flips"> · Status flips suppressed</span>
                    </p>
                </div>
            </div>

            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="text-xs text-muted">Name</dt>
                    <dd class="mt-0.5 text-light">{{ site.name }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">URL</dt>
                    <dd class="mt-0.5 break-all">
                        <a :href="site.url" target="_blank" class="text-blue-400 hover:text-blue-300 underline">
                            {{ site.url }}
                        </a>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">Environment Type</dt>
                    <dd class="mt-0.5 text-light">{{ site.type ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">ISP</dt>
                    <dd class="mt-0.5 text-light">{{ site.isp?.name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">Server</dt>
                    <dd class="mt-0.5 text-light">
                        <Link v-if="site.server" :href="route('servers.show', site.server.id)" class="hover:underline">{{ site.server.name }}</Link>
                        <span v-else>—</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">Status</dt>
                    <dd class="mt-0.5">
                        <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border" :class="getStatusColor(site.status)">
                            {{ site.status ?? 'Unknown' }}
                        </span>
                        <SignalBadges
                            class="ml-1"
                            :down-sources="site.down_sources"
                            :beacon-pending="site.beacon_pending"
                        />
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">Active</dt>
                    <dd class="mt-0.5">
                        <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                              :class="site.is_active ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-red-400 bg-red-400/10 border-red-400/20'">
                            {{ site.is_active ? 'Yes' : 'No' }}
                        </span>
                    </dd>
                </div>
                <div v-if="site.notes">
                    <dt class="text-xs text-muted">Notes</dt>
                    <dd class="mt-0.5 text-light whitespace-pre-wrap">{{ site.notes }}</dd>
                </div>
                <div v-if="site.last_error">
                    <dt class="text-xs text-muted">Last Check Error</dt>
                    <dd class="mt-0.5 text-red-400 break-words">{{ site.last_error }}</dd>
                </div>

                <div class="pt-3 border-t border-(--border-primary) space-y-4">
                    <div>
                        <dt class="text-xs text-muted">Created</dt>
                        <dd class="mt-0.5 text-light">{{ formatDate(site.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Last Updated</dt>
                        <dd class="mt-0.5 text-light">{{ formatDate(site.updated_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted">Last Checked</dt>
                        <dd class="mt-0.5 text-light">{{ formatDate(site.last_checked_at) }}</dd>
                    </div>
                    <div v-if="site.last_downtime_at">
                        <dt class="text-xs text-muted">Last Downtime</dt>
                        <dd class="mt-0.5 text-light">{{ formatDate(site.last_downtime_at) }}</dd>
                    </div>
                </div>
            </dl>
        </section>

        <section aria-labelledby="site-details-expiry">
            <h2 id="site-details-expiry" class="site-details__heading">Certificate and domain</h2>
            <dl class="space-y-4 text-sm">
                <div v-for="row in expiryRows(site)" :key="row.key">
                    <dt class="text-xs text-muted">{{ row.label }}</dt>
                    <dd class="mt-0.5 text-light">
                        <template v-if="row.state">
                            {{ row.state.days < 0 ? 'Expired' : 'Expires' }} {{ formatDate(row.date) }}
                            <span class="ml-1 inline-flex px-2 py-0.5 text-xs font-medium rounded-full border" :class="expiryToneClass[row.state.tone]">
                                {{ row.state.days < 0 ? 'expired' : row.state.text + ' left' }}
                            </span>
                        </template>
                        <span v-else-if="!row.checked" class="text-muted">Not checked yet</span>
                        <span v-else class="text-muted">Unknown</span>
                        <p v-if="row.extra" class="text-xs text-muted mt-0.5">{{ row.extra }}</p>
                        <p v-if="row.error" class="text-xs text-yellow-400 mt-0.5 break-words">Last check: {{ row.error }}</p>
                        <p v-if="row.checked" class="text-xs text-muted mt-0.5">Checked {{ formatDate(row.checked) }}</p>
                    </dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="site-details-monitoring">
            <h2 id="site-details-monitoring" class="site-details__heading">Monitoring</h2>
            <div class="space-y-3">
                
                <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40">
                    <div :class="site.http_checks_enabled ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path v-if="site.http_checks_enabled" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-light">HTTP Checks</p>
                        <p class="text-xs text-muted mt-0.5">Probe the URL on a schedule for uptime, response time and down alerts</p>
                    </div>
                    <span :class="site.http_checks_enabled ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-(--surface-subtle) border-(--border-primary)'"
                          class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                        {{ site.http_checks_enabled ? 'On' : 'Off' }}
                    </span>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40">
                    <div :class="site.enable_beaconx_monitoring ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path v-if="site.enable_beaconx_monitoring" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-light">BeaconX Monitoring</p>
                        <p class="text-xs text-muted mt-0.5">Accept and process BeaconX agent reports (CPU, RAM, disk, jobs) for this site</p>
                    </div>
                    <span :class="site.enable_beaconx_monitoring ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-(--surface-subtle) border-(--border-primary)'"
                          class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                        {{ site.enable_beaconx_monitoring ? 'On' : 'Off' }}
                    </span>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40">
                    <div :class="site.beacon_alerts_enabled ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path v-if="site.beacon_alerts_enabled" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-light">Alert on Missing Beacon</p>
                        <p class="text-xs text-muted mt-0.5">Send an alert (and reminders every 30 min) when no BeaconX signal is received for 5 minutes</p>
                    </div>
                    <span :class="site.beacon_alerts_enabled ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-(--surface-subtle) border-(--border-primary)'"
                          class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                        {{ site.beacon_alerts_enabled ? 'On' : 'Off' }}
                    </span>
                </div>

                <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40">
                    <div :class="site.verify_ssl ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path v-if="site.verify_ssl" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-light">SSL Verification</p>
                        <p class="text-xs text-muted mt-0.5">Validates the SSL certificate on each check</p>
                    </div>
                    <span :class="site.verify_ssl ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-(--surface-subtle) border-(--border-primary)'"
                          class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                        {{ site.verify_ssl ? 'On' : 'Off' }}
                    </span>
                </div>
            </div>

            <!-- Resource Thresholds -->
            <div class="mt-6 pt-4 border-t border-(--border-primary)">
                <p class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Resource Alert Thresholds</p>
                <div v-if="site.resource_alert_thresholds?.length" class="flex flex-wrap gap-2">
                    <span
                        v-for="t in site.resource_alert_thresholds"
                        :key="t"
                        class="inline-flex items-center px-2.5 py-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 text-emerald-300 text-xs font-medium"
                    >{{ t }}%</span>
                </div>
                <p v-else class="text-xs text-muted">Using global defaults</p>
            </div>
        </section>

        <section aria-labelledby="site-details-beaconx">
            <h2 id="site-details-beaconx" class="site-details__heading">BeaconX agent</h2>
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="text-xs text-muted">Database Type</dt>
                    <dd class="mt-0.5 text-light">{{ dbTypeLabels[site.db_type] ?? 'Auto-detect from beacon' }}</dd>
                </div>
            </dl>

            <div class="mt-6 pt-4 border-t border-(--border-primary)">
                <p class="text-xs text-muted mb-1">API Token</p>
                <p class="text-xs text-muted mb-3">
                    Used by the BeaconX agent to authenticate reports. Send as
                    <code class="px-1 py-0.5 rounded-sm bg-(--surface-subtle) text-blue-300 font-mono">X-Beacon-Token</code> header.
                </p>
                <div class="flex items-center gap-2 bg-(--surface-subtle) border border-(--border-primary) rounded-lg px-3 py-2 font-mono text-xs text-muted break-all">
                    {{ site.api_token_hint ?? 'No token — regenerate from Edit.' }}
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.site-details {
    display: grid;
    gap: 2rem;
}

.site-details__heading {
    margin: 0 0 1rem;
    color: var(--text-primary);
    font-size: 1rem;
    font-weight: 600;
}
</style>
