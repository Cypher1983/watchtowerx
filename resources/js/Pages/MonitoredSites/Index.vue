<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import SignalBadges from '@/Components/SignalBadges.vue';
import DailyStatusStrip from '@/Components/Dashboard/DailyStatusStrip.vue';
import DailyStatusLegend from '@/Components/Dashboard/DailyStatusLegend.vue';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

const { formatUptime, formatMissedBeacons } = useMonitoringFormatters();

// Simple debounce function
const debounce = (func, wait) => {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
};

const props = defineProps({
    sites: {
        type: Array,
        default: () => []
    },
    // { [siteId]: [{ date, state, uptime }] } for the last 30 days; arrives after the list.
    dailyStatus: {
        type: Object,
        default: null
    }
});

const search = ref('');
const showDeleted = ref(false);
const envType = ref('production');
// Status tab: all, down (being monitored and offline), up, or paused (not monitored).
const status = ref('all');
const STATUS_TABS = [
    { value: 'all', label: 'All' },
    { value: 'down', label: 'Down' },
    { value: 'up', label: 'Up' },
    { value: 'paused', label: 'Paused' },
];
const matchesStatus = (site, value) => {
    if (value === 'down') return !!site.is_active && site.is_online === false;
    if (value === 'up') return !!site.is_active && site.is_online !== false;
    if (value === 'paused') return !site.is_active;
    return true;
};
const checkType = ref('all');
const showDeleteModal = ref(false);
const showForceDeleteModal = ref(false);
const siteToDelete = ref(null);
const siteToForceDelete = ref(null);
const forceDeleteError = ref(null);

// Monitoring method confirmation modals

// Every filter except the status tab, so the tab counts follow the other filters.
const sitesBeforeStatus = computed(() => {
    let sites = props.sites;

    if (!showDeleted.value) {
        sites = sites.filter(site => !site.deleted_at);
    }

    if (envType.value !== 'all') {
        sites = sites.filter(site => (site.env_type || '').toLowerCase() === envType.value.toLowerCase());
    }

    if (checkType.value !== 'all') {
        if (checkType.value === 'http') {
            sites = sites.filter(site => !!site.http_checks_enabled);
        } else if (checkType.value === 'beaconx') {
            sites = sites.filter(site => !!site.enable_beaconx_monitoring);
        } else if (checkType.value === 'none') {
            sites = sites.filter(site => !site.http_checks_enabled && !site.enable_beaconx_monitoring);
        }
    }

    if (!search.value) return sites;

    return sites.filter(site =>
        site.name.toLowerCase().includes(search.value.toLowerCase()) ||
        site.url.toLowerCase().includes(search.value.toLowerCase()) ||
        (site.notes && site.notes.toLowerCase().includes(search.value.toLowerCase())) ||
        (site.isp && site.isp.name.toLowerCase().includes(search.value.toLowerCase())) ||
        (site.isp && site.isp.code.toLowerCase().includes(search.value.toLowerCase())) ||
        (site.env_type && site.env_type.toLowerCase().includes(search.value.toLowerCase()))
    );
});

const statusCounts = computed(() => Object.fromEntries(
    STATUS_TABS.map(({ value }) => [value, sitesBeforeStatus.value.filter((site) => matchesStatus(site, value)).length]),
));

const filteredSites = computed(() => sitesBeforeStatus.value.filter((site) => matchesStatus(site, status.value)));

// Status and environment live in the address (?status=down&env=all), so a link
// can open the list already filtered and returning to the page keeps them.
const DEFAULT_ENV = 'production';
const ENV_VALUES = ['all', 'production', 'staging', 'development'];
const query = new URLSearchParams(window.location.search);
if (STATUS_TABS.some((tab) => tab.value === query.get('status'))) status.value = query.get('status');
if (ENV_VALUES.includes(query.get('env'))) envType.value = query.get('env');

watch([status, envType], ([statusValue, envValue]) => {
    const url = new URL(window.location.href);
    statusValue === 'all' ? url.searchParams.delete('status') : url.searchParams.set('status', statusValue);
    envValue === DEFAULT_ENV ? url.searchParams.delete('env') : url.searchParams.set('env', envValue);
    window.history.replaceState(window.history.state, '', url);
});

const openDeleteModal = (site) => {
    siteToDelete.value = site;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    siteToDelete.value = null;
};

const deleteSite = () => {
    if (siteToDelete.value) {
        router.delete(route('monitored-sites.destroy', siteToDelete.value.id), {
            onSuccess: () => closeDeleteModal(),
        });
    }
};

const restoreSite = (site) => {
    router.patch(route('monitored-sites.restore', site.id));
};

const openForceDeleteModal = (site) => {
    siteToForceDelete.value = site;
    showForceDeleteModal.value = true;
};

const closeForceDeleteModal = () => {
    showForceDeleteModal.value = false;
    siteToForceDelete.value = null;
};

const forceDeleteSite = () => {
    if (siteToForceDelete.value) {
        forceDeleteError.value = null;
        router.delete(route('monitored-sites.force-delete', siteToForceDelete.value.id), {
            preserveScroll: true,
            onSuccess: () => closeForceDeleteModal(),
            onError: (errors) => {
                forceDeleteError.value = errors.force_delete ?? 'Permanent delete failed.';
                closeForceDeleteModal();
            },
        });
    }
};

const toggleActive = (site) => {
    router.patch(route('monitored-sites.toggle-active', site.id));
};

// HTTP checks and BeaconX are independent; a system may run both.
const toggleHttpChecks = (site) => {
    router.patch(route('monitored-sites.toggle-http-checks', site.id));
};

const toggleBeaconXMonitoring = (site) => {
    router.patch(route('monitored-sites.toggle-beaconx-monitoring', site.id));
};
const getStatusBadgeColor = (status) => {
    switch (status) {
        case 'Up':
            return 'bg-[rgba(110,231,183,0.15)] text-(--status-success) border border-[rgba(110,231,183,0.3)]';
        case 'Down':
            return 'bg-[rgba(255,123,123,0.15)] text-(--status-error) border border-[rgba(255,123,123,0.3)]';
        case 'Warning':
            return 'bg-[rgba(255,193,7,0.15)] text-(--status-warning) border border-[rgba(255,193,7,0.3)]';
        default:
            return 'bg-(--text-secondary)/10 text-(--text-secondary) border border-(--text-secondary) border-opacity-20';
    }
};

const getBadgeColor = (isActive) => {
    return isActive
        ? 'bg-[rgba(110,231,183,0.15)] text-(--status-success) border border-[rgba(110,231,183,0.3)]'
        : 'bg-[rgba(255,123,123,0.15)] text-(--status-error) border border-[rgba(255,123,123,0.3)]';
};

const getEnvBadgeColor = (env) => {
    switch (env) {
        case 'Production':
            return 'bg-[rgba(110,231,183,0.15)] text-(--status-success) border border-[rgba(110,231,183,0.3)]';
        case 'Staging':
            return 'bg-[rgba(255,193,7,0.15)] text-(--status-warning) border border-[rgba(255,193,7,0.3)]';
        case 'Development':
            return 'bg-[rgba(96,165,250,0.15)] text-blue-400 border border-[rgba(96,165,250,0.3)]';
        default:
            return 'bg-(--text-secondary)/10 text-(--text-secondary) border border-(--text-secondary) border-opacity-20';
    }
};

const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');

const getErrorBadgeColor = (errorCount) => {
    if (errorCount === 0) {
        return 'bg-[rgba(110,231,183,0.15)] text-(--status-success) border border-[rgba(110,231,183,0.3)]';
    } else if (errorCount <= 5) {
        return 'bg-[rgba(255,193,7,0.15)] text-(--status-warning) border border-[rgba(255,193,7,0.3)]';
    } else {
        return 'bg-[rgba(255,123,123,0.15)] text-(--status-error) border border-[rgba(255,123,123,0.3)]';
    }
};

const getErrorMessage = (errorCount) => {
    if (errorCount === 0) return 'No errors';
    return errorCount === 1 ? '1 error' : `${errorCount} errors`;
};

const getErrorTooltip = (site) => {
    const http = site.errors_24h_http || 0;
    const beacon = site.errors_24h_beacon || 0;
    const total = site.errors_24h || 0;

    if (total === 0) return 'No errors in the last 24 hours';

    const parts = [];
    if (http > 0) parts.push(`${http} HTTP outage${http === 1 ? '' : 's'}`);
    if (beacon > 0) parts.push(`${beacon} BeaconX silence blip${beacon === 1 ? '' : 's'}`);

    return parts.length
        ? `${getErrorMessage(total)} in the last 24 hours (${parts.join(', ')})`
        : `${getErrorMessage(total)} in the last 24 hours`;
};
</script>

<template>
    <Head title="Monitored Sites" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Monitored Sites</h1>
                    <p class="text-sm text-muted mt-1">Manage and monitor your websites and services</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('monitored-sites.export')" target="_blank">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-4-4m4 4l4-4m-6 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Export CSV
                        </SecondaryButton>
                    </a>
                    <Link :href="route('monitored-sites.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Add New Site
                        </PrimaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div
                    v-if="forceDeleteError"
                    class="mb-6 flex items-start justify-between gap-4 rounded-lg px-4 py-3 text-sm bg-[rgba(255,123,123,0.15)] text-(--status-error) border border-[rgba(255,123,123,0.3)]"
                    role="alert"
                >
                    <span>{{ forceDeleteError }}</span>
                    <button type="button" class="shrink-0 font-medium hover:underline" @click="forceDeleteError = null">Dismiss</button>
                </div>

                <!-- Search and filters -->
                <div class="mb-6">
                    <div class="bg-dark-card rounded-lg p-4 border border-white/10">
                        <div role="group" aria-label="Status" class="status-tabs mb-4">
                            <button
                                v-for="tab in STATUS_TABS"
                                :key="tab.value"
                                type="button"
                                class="status-tab"
                                :class="[`status-tab--${tab.value}`, { 'status-tab--current': status === tab.value }]"
                                :aria-pressed="status === tab.value"
                                @click="status = tab.value"
                            >
                                {{ tab.label }} <span class="status-tab__count">{{ statusCounts[tab.value] }}</span>
                            </button>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput
                                    v-model="search"
                                    placeholder="Search sites by name, URL, or notes..."
                                    class="w-full"
                                />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full sm:w-auto">
                                <select
                                    v-model="envType"
                                    class="rounded-md border border-white/10 bg-dark-card text-light text-sm px-3 py-2 focus:border-primary focus:ring-1 focus:ring-primary"
                                >
                                    <option value="all">All Env Types</option>
                                    <option value="production">Production</option>
                                    <option value="staging">Staging</option>
                                    <option value="development">Development</option>
                                </select>

                                <select
                                    v-model="checkType"
                                    class="rounded-md border border-white/10 bg-dark-card text-light text-sm px-3 py-2 focus:border-primary focus:ring-1 focus:ring-primary"
                                >
                                    <option value="all">All Check Types</option>
                                    <option value="http">HTTP</option>
                                    <option value="beaconx">BeaconX</option>
                                    <option value="none">No Check Type</option>
                                </select>
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center">
                                    <Checkbox v-model:checked="showDeleted" />
                                    <span class="ml-2 text-sm text-muted">Show deleted sites</span>
                                </label>
                                <div class="text-sm text-muted">
                                    {{ filteredSites.length }} of {{ sites.length }} sites
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sites table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Site
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Status
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        30 days
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Env. Type
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Uptime
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Errors (24h)
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        HTTP
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        BeaconX
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Active
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="site in filteredSites" :key="site.id" class="hover:bg-white/5 transition-colors" :class="{ 'opacity-60': site.deleted_at }">
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-light" :class="{ 'line-through': site.deleted_at }">
                                                <span v-if="site.deleted_at">{{ site.name }}</span>
                                                <Link v-else :href="route('monitored-sites.dashboard', site.id)" class="site-name-link">{{ site.name }}</Link>
                                                <span v-if="site.deleted_at" class="ml-2 inline-flex px-2 py-1 text-xs font-medium rounded-full bg-[rgba(255,123,123,0.15)] text-(--status-error) border border-[rgba(255,123,123,0.3)]">
                                                    Deleted
                                                </span>
                                            </div>
                                            <a :href="site.url" target="_blank" rel="noopener noreferrer" class="text-sm text-muted hover:text-light transition-colors">
                                                {{ site.url }}
                                            </a>
                                            <div v-if="site.isp" class="text-xs text-muted mt-1">Hosted with <strong>{{ site.isp.name }}</strong></div>
                                            <div class="text-xs text-muted mt-1">Last Checked: {{ formatDate(site.last_checked_at) }}</div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getStatusBadgeColor(site.status)"
                                        >
                                            {{ site.status }}
                                        </span>
                                        <SignalBadges
                                            class="mt-1"
                                            :down-sources="site.down_sources"
                                            :beacon-pending="site.beacon_pending"
                                        />
                                    </td>
                                    <td class="px-6 py-4 strip-cell">
                                        <span v-if="site.deleted_at" class="text-sm text-muted">—</span>
                                        <DailyStatusStrip v-else :days="dailyStatus ? (dailyStatus[site.id] ?? []) : null" />
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getEnvBadgeColor(site.env_type)"
                                        >{{ site.env_type ?? 'N/A' }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light" :title="site.is_beacon_only ? 'BeaconX-only site — uptime from confirmed beacon silences' : null">{{ formatUptime(site.uptime_30d) }}</span>
                                        <div v-if="site.is_beacon_only" class="text-xs text-muted">{{ formatMissedBeacons(site.missed_beacons_30d) }}</div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <div v-if="(site.errors_24h_http || 0) > 0 || (site.errors_24h_beacon || 0) > 0"
                                            class="inline-flex items-center gap-1 cursor-help"
                                            :title="getErrorTooltip(site)"
                                        >
                                            <span v-if="(site.errors_24h_http || 0) > 0"
                                                class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium rounded-full border"
                                                :class="getErrorBadgeColor(site.errors_24h_http)"
                                            >
                                                <span class="text-[10px] uppercase tracking-wide opacity-75">HTTP</span>{{ site.errors_24h_http }}
                                            </span>
                                            <span v-if="(site.errors_24h_beacon || 0) > 0"
                                                class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium rounded-full border"
                                                :class="getErrorBadgeColor(site.errors_24h_beacon)"
                                            >
                                                <span class="text-[10px] uppercase tracking-wide opacity-75">Beacon</span>{{ site.errors_24h_beacon }}
                                            </span>
                                        </div>
                                        <span v-else
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border cursor-help"
                                            :class="getErrorBadgeColor(site.errors_24h || 0)"
                                            :title="getErrorTooltip(site)"
                                        >
                                            {{ site.errors_24h || 0 }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <ToggleSwitch
                                            v-if="!site.deleted_at"
                                            :is-active="site.http_checks_enabled"
                                            :disabled="false"
                                            :tooltip="site.http_checks_enabled ? 'HTTP checks enabled — click to disable' : 'HTTP checks disabled — click to enable'"
                                            @toggle="toggleHttpChecks(site)"
                                        />
                                        <span v-else class="text-sm text-muted">-</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <ToggleSwitch
                                            v-if="!site.deleted_at"
                                            :is-active="site.enable_beaconx_monitoring"
                                            :disabled="false"
                                            :tooltip="site.enable_beaconx_monitoring ? 'BeaconX monitoring enabled — click to disable' : 'BeaconX monitoring disabled — click to enable'"
                                            @toggle="toggleBeaconXMonitoring(site)"
                                        />
                                        <span v-else class="text-sm text-muted">-</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <ToggleSwitch
                                            v-if="!site.deleted_at"
                                            :is-active="site.is_active"
                                            :disabled="false"
                                            :tooltip="site.is_active ? 'Site active — click to deactivate' : 'Site inactive — click to activate'"
                                            @toggle="toggleActive(site)"
                                        />
                                        <span v-else class="text-sm text-muted">-</span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- View button -->
                                            <Link :href="route('monitored-sites.show', site.id)">
                                                <IconButton :type="'primary'" :title="'View Monitored Site'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Edit button (only for non-deleted sites) -->
                                            <Link v-if="!site.deleted_at" :href="route('monitored-sites.edit', site.id)">
                                                <IconButton :type="'warning'" :title="'Edit Monitored Site'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Restore button (only for deleted sites) -->
                                            <IconButton 
                                                v-if="site.deleted_at"
                                                :type="'success'" 
                                                :title="'Restore Monitored Site'" 
                                                @click="restoreSite(site)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                            </IconButton>
                                            <!-- Delete/Restore buttons -->
                                            <IconButton 
                                                v-if="!site.deleted_at"
                                                :type="'danger'" 
                                                :title="'Delete Monitored Site'" 
                                                @click="openDeleteModal(site)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </IconButton>
                                            <!-- Force delete button (only for deleted sites) -->
                                            <IconButton 
                                                v-if="site.deleted_at"
                                                :type="'danger'" 
                                                :title="'Permanently Delete Monitored Site'" 
                                                @click="openForceDeleteModal(site)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16M10 11v6M14 11v6" />
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filteredSites.length === 0">
                                    <td colspan="10" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No sites found</p>
                                            <p class="text-sm">
                                                {{ search || envType !== 'all' || status !== 'all' || checkType !== 'all' ? 'No sites match your current filters.' : 'Get started by adding your first monitored site.' }}
                                            </p>
                                            <Link v-if="!search && envType === 'all' && status === 'all' && checkType === 'all'" :href="route('monitored-sites.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Add Your First Site</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-6 pb-4">
                        <DailyStatusLegend />
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            title="Delete Monitored Site"
            :message="`Are you sure you want to delete &quot;${siteToDelete?.name}&quot;?`"
            confirm-text="Delete Site"
            cancel-text="Cancel"
            type="danger"
            @confirm="deleteSite"
            @cancel="closeDeleteModal"
            @close="closeDeleteModal"
        />

        <!-- Force Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showForceDeleteModal"
            title="Force Delete Monitored Site"
            :message="`Are you sure you want to force delete &quot;${siteToForceDelete?.name}&quot;? This action cannot be undone. Sites with monitoring history are kept and cannot be permanently deleted.`"
            confirm-text="Force Delete Site"
            cancel-text="Cancel"
            type="danger"
            @confirm="forceDeleteSite"
            @cancel="closeForceDeleteModal"
            @close="closeForceDeleteModal"
        />
    </AuthenticatedLayout>
</template>

<style scoped>

/* Status tabs: a segmented control; counts follow the other filters. */
.status-tabs {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    padding: 3px;
    border-radius: 8px;
    background: var(--surface-subtle);
    border: 1px solid var(--border-primary);
}

.status-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 2.25rem;
    padding: 0 12px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-secondary);
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 500;
}

.status-tab:hover {
    color: var(--text-primary);
}

.status-tab:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 1px;
}

.status-tab--current {
    background: var(--btn-default-bg);
    color: var(--text-primary);
    font-weight: 600;
}

.status-tab__count {
    font-variant-numeric: tabular-nums;
    color: var(--text-muted);
}

.status-tab--down .status-tab__count {
    color: var(--status-error);
}

.site-name-link {
    color: inherit;
    text-decoration: none;
}

.site-name-link:hover,
.site-name-link:focus-visible {
    text-decoration: underline;
}

.strip-cell {
    min-width: 11rem;
}

.bg-dark-card {
    background: var(--bg-card);
}
</style>