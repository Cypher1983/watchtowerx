<template>
    <div class="info-feed">
        <h3 class="feed-title">System Information</h3>
        <div class="info-list" v-for="item in info" :key="item.id">
            <div class="ml-2">
                <dt class="text-sm font-medium text-theme-secondary">Name</dt>
                <dd class="mt-1 text-theme-primary">{{ item.name }}</dd>
            </div>
            <div class="ml-2 mt-3">
                <dt class="text-sm font-medium text-theme-secondary">Env Type</dt>
                <dd class="mt-1">
                    <span 
                                class="inline-flex px-2 py-1 text-xs font-medium rounded-full border cursor-help"
                                :class="getEnvBadgeColor(item.env_type)"
                                :title="item.env_type"
                            >{{ item.env_type }}</span>
                </dd>
            </div>
            <div class="ml-2 mt-3">
                <dt class="text-sm font-medium text-theme-secondary">ISP</dt>
                <dd class="mt-1 text-theme-primary">
                    {{ item.isp?.name ?? 'N/A' }}
                </dd>
            </div>
            <div class="ml-2 mt-3">
                <dt class="text-sm font-medium text-theme-secondary">Url</dt>
                <dd class="mt-1 text-theme-primary">
                    {{ item.url }}
                </dd>
            </div>
            <div class="ml-2 mt-3">
                <dt class="text-sm font-medium text-theme-secondary">Active</dt>
                <dd class="mt-1">
                    <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                            :class="item.is_active ? 'text-green-400 bg-green-400/10 border-green-400/20' : 'text-red-400 bg-red-400/10 border-red-400/20'">
                        {{ item.is_active ? 'Yes' : 'No' }}
                    </span>
                </dd>
            </div>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';

const { getEnvBadgeColor } = useMonitoringFormatters();

defineProps({
    info: {
        type: Array,
        default: () => []
    }
});

</script>

<style scoped>
.info-feed {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    height: fit-content;
    border: 1px solid var(--border-primary);
}

.feed-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: var(--text-primary);
    font-weight: 500;
}

.info-list {
    max-height: 440px;
    overflow: auto;
    margin-bottom: 12px;
}

/* Custom scrollbar */
.info-list::-webkit-scrollbar {
    width: 4px;
}

.info-list::-webkit-scrollbar-track {
    background: var(--border-secondary);
    border-radius: 2px;
}

.info-list::-webkit-scrollbar-thumb {
    background: var(--text-accent, rgba(110, 231, 183, 0.3));
    border-radius: 2px;
}

.info-list::-webkit-scrollbar-thumb:hover {
    background: var(--text-accent, rgba(110, 231, 183, 0.5));
}

@media (max-width: 768px) {
    .info-feed {
        padding: 12px;
        border-radius: 8px;
    }
    
    .feed-title {
        font-size: 13px;
        margin-bottom: 10px;
    }
    
    .info-list {
        max-height: 300px;
        margin-bottom: 10px;
    }
}

@media (max-width: 480px) {
    .info-feed {
        padding: 8px;
    }
    
    .feed-title {
        font-size: 12px;
        margin-bottom: 8px;
    }
    
    .info-list {
        max-height: 250px;
        margin-bottom: 8px;
    }
    
}
</style>