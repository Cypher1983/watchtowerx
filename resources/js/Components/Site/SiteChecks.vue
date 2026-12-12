<script setup>
import { computed } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

// A site's latest HTTP checks and alerts, newest first.
const props = defineProps({
    site: { type: Object, required: true },
});

const { formatDateTime } = useDateTime();
const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');

const recentChecks = computed(() => props.site.status_logs || []);
const recentAlerts = computed(() => props.site.alerts?.slice(0, 10) || []);

const getAlertTypeColor = (type) => {
    switch (type?.toLowerCase()) {
        case 'critical': return 'text-red-400 bg-red-400/10 border-red-400/20';
        case 'warning':  return 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20';
        case 'info':     return 'text-blue-400 bg-blue-400/10 border-blue-400/20';
        default:         return 'text-muted bg-(--surface-subtle) border-(--border-primary)';
    }
};
</script>

<template>
    <div>
        <!-- Recent Uptime Checks -->
        <div>
            <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Recent Uptime Checks</p>
            <div v-if="recentChecks.length" class="space-y-1">
                <div
                    v-for="log in recentChecks"
                    :key="log.id"
                    class="flex items-center justify-between py-2.5 px-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40"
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
        <div class="mt-6 pt-4 border-t border-(--border-primary)">
            <p class="text-xs font-medium text-muted uppercase tracking-wider mb-4">Recent Alerts</p>
            <div v-if="recentAlerts.length" class="space-y-2">
                <div
                    v-for="alert in recentAlerts"
                    :key="alert.id"
                    class="py-3 px-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40"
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
    </div>
</template>
