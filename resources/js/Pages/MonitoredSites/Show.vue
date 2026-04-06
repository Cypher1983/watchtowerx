<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const props = defineProps({
    site: Object,
});

const getStatusColor = (status) => {
    switch (status) {
        case 'Up':
            return 'text-green-400 bg-green-400/10 border-green-400/20';
        case 'Down':
            return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'Warning':
            return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        default:
            return 'text-muted bg-muted/10 border-muted/20';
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

const averageResponseTime = computed(() => {
    if (!props.site.response_times || props.site.response_times.length === 0) {
        return 'N/A';
    }
    const sum = props.site.response_times.reduce((a, b) => a + b, 0);
    const avg = sum / props.site.response_times.length;
    return `${avg.toFixed(0)}ms`;
});

const recentUptimeLogs = computed(() => {
    return props.site.uptime_logs?.slice(0, 10) || [];
});

const recentAlerts = computed(() => {
    return props.site.alerts?.slice(0, 10) || [];
});

const getAlertTypeColor = (type) => {
    switch (type?.toLowerCase()) {
        case 'critical':
            return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'warning':
            return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        case 'info':
            return 'text-blue-400 bg-blue-400/10 border-blue-400/20';
        default:
            return 'text-muted bg-muted/10 border-muted/20';
    }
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
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                            Edit Site
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('monitored-sites.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back to Sites
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Overview Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center"
                                     :class="site.is_online ? 'bg-green-400/10' : 'bg-red-400/10'">
                                    <svg class="w-4 h-4" :class="site.is_online ? 'text-green-400' : 'text-red-400'" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" v-if="site.is_online"></path>
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" v-else></path>
                                    </svg>
                                </div>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-muted">Status</p>
                                <p class="text-lg font-semibold" :class="site.is_online ? 'text-green-400' : 'text-red-400'">
                                    {{ site.is_online ? 'Online' : 'Offline' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-blue-400/10 rounded-full flex items-center justify-center">
                                    <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                                    </svg>
                                </div>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-muted">30-Day Uptime</p>
                                <p class="text-lg font-semibold text-light">{{ formatUptime(site.uptime_30d) }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-purple-400/10 rounded-full flex items-center justify-center">
                                    <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-muted">Avg Response Time</p>
                                <p class="text-lg font-semibold text-light">{{ averageResponseTime }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-red-400/10 rounded-full flex items-center justify-center">
                                    <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                                    </svg>
                                </div>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-muted">Consecutive Failures</p>
                                <p class="text-lg font-semibold text-light">{{ site.consecutive_failures }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Site Details -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <h3 class="text-lg font-medium text-light mb-4">Site Details</h3>
                        <dl class="space-y-4">
                            <div>
                                <dt class="text-sm font-medium text-muted">Name</dt>
                                <dd class="mt-1 text-sm text-light">{{ site.name }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">URL</dt>
                                <dd class="mt-1 text-sm text-light break-all">
                                    <a :href="site.url" target="_blank" class="text-primary hover:text-primary-light underline">
                                        {{ site.url }}
                                    </a>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">Type</dt>
                                <dd class="mt-1 text-sm text-light">{{ site.type }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">Status</dt>
                                <dd class="mt-1">
                                    <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border" :class="getStatusColor(site.status)">
                                        {{ site.status }}
                                    </span>
                                </dd>
                            </div>
                            <div v-if="site.notes">
                                <dt class="text-sm font-medium text-muted">Notes</dt>
                                <dd class="mt-1 text-sm text-light">{{ site.notes }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">Active</dt>
                                <dd class="mt-1">
                                    <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                          :class="site.is_active ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-red-400 bg-red-400/10 border-red-400/20'">
                                        {{ site.is_active ? 'Yes' : 'No' }}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">Created</dt>
                                <dd class="mt-1 text-sm text-light">{{ formatDate(site.created_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm font-medium text-muted">Last Checked</dt>
                                <dd class="mt-1 text-sm text-light">{{ formatDate(site.last_checked_at) }}</dd>
                            </div>
                            <div v-if="site.last_downtime_at">
                                <dt class="text-sm font-medium text-muted">Last Downtime</dt>
                                <dd class="mt-1 text-sm text-light">{{ formatDate(site.last_downtime_at) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Recent Activity -->
                    <div class="space-y-6">
                        <!-- Recent Uptime Logs -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Recent Uptime Checks</h3>
                            <div v-if="recentUptimeLogs.length > 0" class="space-y-3">
                                <div v-for="log in recentUptimeLogs" :key="log.id" 
                                     class="flex items-center justify-between py-2 border-b border-white/5 last:border-0">
                                    <div class="flex items-center">
                                        <div class="w-2 h-2 rounded-full mr-3"
                                             :class="log.is_up ? 'bg-green-400' : 'bg-red-400'"></div>
                                        <div>
                                            <p class="text-sm text-light">
                                                {{ log.is_up ? 'Up' : 'Down' }}
                                                <span v-if="log.response_time_ms" class="text-muted">
                                                    ({{ log.response_time_ms }}ms)
                                                </span>
                                            </p>
                                            <p class="text-xs text-muted">{{ formatDate(log.created_at) }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-sm text-muted">No uptime checks recorded yet.</p>
                        </div>

                        <!-- Recent Alerts -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Recent Alerts</h3>
                            <div v-if="recentAlerts.length > 0" class="space-y-3">
                                <div v-for="alert in recentAlerts" :key="alert.id" 
                                     class="py-3 border-b border-white/5 last:border-0">
                                    <div class="flex items-start justify-between">
                                        <div class="flex-1">
                                            <div class="flex items-center mb-1">
                                                <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border mr-2"
                                                      :class="getAlertTypeColor(alert.type)">
                                                    {{ alert.type }}
                                                </span>
                                                <span class="text-xs text-muted">{{ formatDate(alert.created_at) }}</span>
                                            </div>
                                            <p class="text-sm text-light">{{ alert.message }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-sm text-muted">No alerts recorded yet.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-dark-card {
    background: var(--bg-card);
}

.text-primary {
    color: var(--primary);
}

.text-primary-light {
    color: #a7f3d0;
}

.bg-muted {
    background: var(--bg-card);
}
</style>