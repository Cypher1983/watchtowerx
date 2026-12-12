<script setup>
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SiteHeader from '@/Components/Site/SiteHeader.vue';
import SiteTabs from '@/Components/Site/SiteTabs.vue';
import SiteChecks from '@/Components/Site/SiteChecks.vue';
import SiteDetails from '@/Components/Site/SiteDetails.vue';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';


const { formatUptime, formatMissedBeacons } = useMonitoringFormatters();

const props = defineProps({
    site: Object,
});

const activeTab = ref('details');

const tabs = [
    {
        id: 'details',
        label: 'Details',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>`,
    },
    {
        id: 'stats',
        label: 'Latest Stats',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/>`,
    },
];



const averageResponseTime = computed(() => {
    if (!props.site.response_times || props.site.response_times.length === 0) return 'N/A';
    const sum = props.site.response_times.reduce((a, b) => a + b, 0);
    return `${(sum / props.site.response_times.length).toFixed(0)}ms`;
});


</script>

<template>
    <Head :title="site.name" />

    <AuthenticatedLayout>
        <template #header>
            <!-- Shared with the Overview tab: breadcrumb, status, outage, Edit. -->
            <SiteHeader :site="site" />
            <SiteTabs :site-id="site.id" />
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Tabbed Detail Card (2/3 width) -->
                    <div class="lg:col-span-2 bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">

                        <!-- Tab Bar -->
                        <div class="flex border-b border-(--border-primary)">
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

                            <!-- ── Details Tab ── -->
                            <template v-if="activeTab === 'details'">
                                <SiteDetails :site="site" />
                            </template>

                            <!-- ── Latest Stats Tab ── -->
                            <template v-if="activeTab === 'stats'">
                                <SiteChecks :site="site" />
                            </template>

                        </div>
                    </div>

                    <!-- Right: Stats panel (persistent) -->
                    <div class="space-y-4">
                        <!-- Status card -->
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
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
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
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
                        <div v-if="averageResponseTime !== 'N/A'" class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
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
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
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
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-4">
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

