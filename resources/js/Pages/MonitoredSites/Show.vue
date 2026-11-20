<script setup>
import { ref, computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import SignalBadges from '@/Components/SignalBadges.vue';

const props = defineProps({
    site: Object,
});

const activeTab = ref('overview');

const tabs = [
    {
        id: 'overview',
        label: 'Overview',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>`,
    },
    {
        id: 'monitoring',
        label: 'Monitoring',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>`,
    },
    {
        id: 'beaconx',
        label: 'BeaconX',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>`,
    },
    {
        id: 'stats',
        label: 'Latest Stats',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>`,
    },
];

const getStatusColor = (status) => {
    switch (status) {
        case 'Up':      return 'text-green-400 bg-green-400/10 border-green-400/20';
        case 'Down':    return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'Warning': return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        default:        return 'text-muted bg-white/5 border-white/10';
    }
};

const formatDate = (dateString) => {
    if (!dateString) return 'Never';
    return new Date(dateString).toLocaleString();
};

const formatUptime = (uptime) => {
    if (!uptime) return 'N/A';
    return `${parseFloat(uptime).toFixed(2)}%`;
};

const formatMissedBeacons = (count) => {
    const value = count ?? 0;
    return `${value} missed beacon${value === 1 ? '' : 's'}`;
};

const averageResponseTime = computed(() => {
    if (!props.site.response_times || props.site.response_times.length === 0) return 'N/A';
    const sum = props.site.response_times.reduce((a, b) => a + b, 0);
    return `${(sum / props.site.response_times.length).toFixed(0)}ms`;
});

const recentChecks    = computed(() => props.site.status_logs || []);
const recentAlerts    = computed(() => props.site.alerts?.slice(0, 10) || []);

const getAlertTypeColor = (type) => {
    switch (type?.toLowerCase()) {
        case 'critical': return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'warning':  return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        case 'info':     return 'text-blue-400 bg-blue-400/10 border-blue-400/20';
        default:         return 'text-muted bg-white/5 border-white/10';
    }
};

const dbTypeLabels = {
    mysql:   'MySQL',
    mariadb: 'MariaDB',
    pgsql:   'PostgreSQL',
    sqlsrv:  'SQL Server (MSSQL)',
};
</script>

<template>
    <Head :title="site.name" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">{{ site.name }}</h2>
                    <p class="text-sm text-muted mt-1">{{ site.url }}</p>
                </div>
                <div class="flex space-x-3">
                    <Link :href="route('monitored-sites.edit', site.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Edit Site
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('monitored-sites.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                            </svg>
                            Back to Sites
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Tabbed Detail Card (2/3 width) -->
                    <div class="lg:col-span-2 bg-dark-card rounded-lg border border-white/10 overflow-hidden">

                        <!-- Tab Bar -->
                        <div class="flex border-b border-white/10">
                            <button
                                v-for="tab in tabs"
                                :key="tab.id"
                                type="button"
                                @click="activeTab = tab.id"
                                :class="[
                                    'relative flex items-center gap-2 px-5 py-4 text-sm font-medium transition-colors focus:outline-hidden',
                                    activeTab === tab.id ? 'text-light' : 'text-muted hover:text-light',
                                ]"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" v-html="tab.icon" />
                                {{ tab.label }}
                                <span v-if="activeTab === tab.id" class="absolute bottom-0 left-0 right-0 h-0.5 bg-blue-500" />
                            </button>
                        </div>

                        <div class="p-6">

                            <!-- ── Overview Tab ── -->
                            <template v-if="activeTab === 'overview'">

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
                                            Until {{ new Date(site.maintenance_ends_at).toLocaleString() }}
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

                                    <div class="pt-3 border-t border-white/10 space-y-4">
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
                            </template>

                            <!-- ── Monitoring Tab ── -->
                            <template v-if="activeTab === 'monitoring'">
                                <div class="space-y-3">
                                    <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Monitoring Behaviour</p>

                                    <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/2">
                                        <div :class="site.enable_cron_monitoring ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path v-if="site.enable_cron_monitoring" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                                <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-light">Cron Monitoring</p>
                                            <p class="text-xs text-muted mt-0.5">Run scheduled HTTP checks and uptime tracking for this site</p>
                                        </div>
                                        <span :class="site.enable_cron_monitoring ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-white/5 border-white/10'"
                                              class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                                            {{ site.enable_cron_monitoring ? 'On' : 'Off' }}
                                        </span>
                                    </div>

                                    <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/2">
                                        <div :class="site.http_checks_enabled ? 'text-green-400' : 'text-muted'" class="mt-0.5 shrink-0">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path v-if="site.http_checks_enabled" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                                <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-light">HTTP Checks</p>
                                            <p class="text-xs text-muted mt-0.5">Disable for on-prem / VPN-only servers where the URL is not reachable externally</p>
                                        </div>
                                        <span :class="site.http_checks_enabled ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-white/5 border-white/10'"
                                              class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                                            {{ site.http_checks_enabled ? 'On' : 'Off' }}
                                        </span>
                                    </div>

                                    <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/2">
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
                                        <span :class="site.enable_beaconx_monitoring ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-white/5 border-white/10'"
                                              class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                                            {{ site.enable_beaconx_monitoring ? 'On' : 'Off' }}
                                        </span>
                                    </div>

                                    <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/2">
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
                                        <span :class="site.beacon_alerts_enabled ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-white/5 border-white/10'"
                                              class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                                            {{ site.beacon_alerts_enabled ? 'On' : 'Off' }}
                                        </span>
                                    </div>

                                    <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/2">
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
                                        <span :class="site.verify_ssl ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-muted bg-white/5 border-white/10'"
                                              class="ml-auto shrink-0 px-2 py-1 text-xs rounded-full border">
                                            {{ site.verify_ssl ? 'On' : 'Off' }}
                                        </span>
                                    </div>
                                </div>

                                <!-- Resource Thresholds -->
                                <div class="mt-6 pt-4 border-t border-white/10">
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
                            </template>

                            <!-- ── BeaconX Tab ── -->
                            <template v-if="activeTab === 'beaconx'">
                                <dl class="space-y-4 text-sm">
                                    <div>
                                        <dt class="text-xs text-muted">Database Type</dt>
                                        <dd class="mt-0.5 text-light">{{ dbTypeLabels[site.db_type] ?? 'Auto-detect from beacon' }}</dd>
                                    </div>
                                </dl>

                                <div class="mt-6 pt-4 border-t border-white/10">
                                    <p class="text-xs text-muted mb-1">API Token</p>
                                    <p class="text-xs text-muted mb-3">
                                        Used by the BeaconX agent to authenticate reports. Send as
                                        <code class="px-1 py-0.5 rounded-sm bg-white/5 text-blue-300 font-mono">X-Beacon-Token</code> header.
                                    </p>
                                    <div class="flex items-center gap-2 bg-white/5 border border-white/10 rounded-lg px-3 py-2 font-mono text-xs text-muted break-all">
                                        {{ site.api_token_hint ?? 'No token — regenerate from Edit.' }}
                                    </div>
                                </div>
                            </template>

                            <!-- ── Latest Stats Tab ── -->
                            <template v-if="activeTab === 'stats'">
                                <!-- Recent Uptime Checks -->
                                <div>
                                    <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Recent Uptime Checks</p>
                                    <div v-if="recentChecks.length" class="space-y-1">
                                        <div
                                            v-for="log in recentChecks"
                                            :key="log.id"
                                            class="flex items-center justify-between py-2.5 px-3 rounded-lg border border-white/5 bg-white/2"
                                        >
                                            <div class="flex items-center gap-3">
                                                <div class="w-2 h-2 rounded-full shrink-0"
                                                     :class="log.status === 'Up' ? 'bg-green-400' : 'bg-red-400'"/>
                                                <div>
                                                    <p class="text-sm text-light">
                                                        {{ log.status }}
                                                        <span v-if="log.status_code" class="text-muted text-xs ml-1">HTTP {{ log.status_code }}</span>
                                                        <span v-if="log.response_time" class="text-muted text-xs ml-1">({{ Math.round(log.response_time) }}ms)</span>
                                                    </p>
                                                    <p class="text-xs text-muted">{{ formatDate(log.checked_at) }}</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <p v-else class="text-sm text-muted">No uptime checks recorded yet.</p>
                                </div>

                                <!-- Recent Alerts -->
                                <div class="mt-6 pt-4 border-t border-white/10">
                                    <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Recent Alerts</p>
                                    <div v-if="recentAlerts.length" class="space-y-2">
                                        <div
                                            v-for="alert in recentAlerts"
                                            :key="alert.id"
                                            class="py-3 px-3 rounded-lg border border-white/5 bg-white/2"
                                        >
                                            <div class="flex items-center gap-2 mb-1">
                                                <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full border" :class="getAlertTypeColor(alert.alert_type)">
                                                    {{ alert.alert_type }}
                                                </span>
                                                <span class="text-xs text-muted">{{ formatDate(alert.created_at) }}</span>
                                            </div>
                                            <p class="text-sm text-light">{{ alert.message }}</p>
                                        </div>
                                    </div>
                                    <p v-else class="text-sm text-muted">No alerts recorded yet.</p>
                                </div>
                            </template>

                        </div>
                    </div>

                    <!-- Right: Stats panel (persistent) -->
                    <div class="space-y-4">
                        <!-- Status card -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <div class="flex items-center gap-4">
                                <div class="w-9 h-9 rounded-full flex items-center justify-center shrink-0"
                                     :class="site.is_online ? 'bg-green-400/10' : 'bg-red-400/10'">
                                    <svg class="w-4 h-4" :class="site.is_online ? 'text-green-400' : 'text-red-400'" fill="currentColor" viewBox="0 0 20 20">
                                        <path v-if="site.is_online" fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                        <path v-else fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-xs text-muted">Status</p>
                                    <p class="text-base font-semibold" :class="site.is_online ? 'text-green-400' : 'text-red-400'">
                                        {{ site.is_online ? 'Online' : 'Offline' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- 30-day uptime -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <div class="flex items-center gap-4">
                                <div class="w-9 h-9 bg-blue-400/10 rounded-full flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-xs text-muted">30-Day Uptime</p>
                                    <p class="text-base font-semibold text-light">{{ formatUptime(site.uptime_30d) }}</p>
                                    <p v-if="site.is_beacon_only" class="text-xs text-muted">{{ formatMissedBeacons(site.missed_beacons_30d) }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Avg response time -->
                        <div v-if="averageResponseTime !== 'N/A'" class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <div class="flex items-center gap-4">
                                <div class="w-9 h-9 bg-purple-400/10 rounded-full flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-xs text-muted">Avg Response Time</p>
                                    <p class="text-base font-semibold text-light">{{ averageResponseTime }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Consecutive failures -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <div class="flex items-center gap-4">
                                <div class="w-9 h-9 bg-red-400/10 rounded-full flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                                    </svg>
                                </div>
                                <div>
                                    <p class="text-xs text-muted">Consecutive Failures</p>
                                    <p class="text-base font-semibold text-light">{{ site.consecutive_failures }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Tab guide -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-4">
                            <p class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Tab Guide</p>
                            <ul class="space-y-2 text-xs text-muted">
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">Overview</span>
                                    <span>Name, URL, type, status, notes and timestamps</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">Monitoring</span>
                                    <span>Cron, HTTP, BeaconX toggles and resource thresholds</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">BeaconX</span>
                                    <span>Database type and API token for the agent</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">Latest Stats</span>
                                    <span>Recent uptime checks and alert history</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.text-light   { color: var(--text-primary); }
.text-muted   { color: var(--text-secondary); }
.bg-dark-card { background: var(--bg-card); }
</style>
