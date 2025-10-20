<template>
    <Head title="Settings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Settings</h2>
                    <p class="text-sm text-muted mt-1">Configure your application settings</p>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Status Message -->
                <div v-if="status" class="mb-6">
                    <div class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                        {{ status }}
                    </div>
                </div>
                
                <div class="bg-dark-card border border-white/10 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-light">
                        <h3 class="text-lg font-semibold mb-4">Application Settings</h3>
                        <p class="text-muted">Settings configuration will be available here in future updates.</p>
                        
                        <!-- Placeholder for future settings sections -->
                        <div class="mt-8 space-y-6">
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-2">General</h4>
                                <p class="text-muted text-sm">General application settings</p>
                            </div>
                            
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-4">Notifications</h4>
                                <p class="text-muted text-sm mb-6">Email and Telegram notification preferences</p>
                                
                                <div class="space-y-4">
                                    <!-- Dynamic Settings Toggles -->
                                    <div 
                                        v-for="setting in notificationSettings" 
                                        :key="setting.key"
                                        class="flex items-center justify-between py-3 border-b border-white/5 last:border-b-0"
                                    >
                                        <div class="flex-1">
                                            <h5 class="text-sm font-medium text-light">{{ setting.title }}</h5>
                                            <p class="text-xs text-muted mt-1">{{ setting.description }}</p>
                                        </div>
                                        <ToggleButton
                                            :model-value="setting.enabled"
                                            :loading="setting.loading"
                                            :show-status="true"
                                            @toggle="toggleSetting(setting.key)"
                                        />
                                    </div>
                                </div>
                            </div>
                            
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-2">Monitoring</h4>
                                <p class="text-muted text-sm">Default monitoring intervals and thresholds</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ToggleButton from '@/Components/ToggleButton.vue';
import { useAppConfig } from '@/composables/useAppConfig.js';

const props = defineProps({
    status: {
        type: String,
    },
});

// Use the app config composable
const { 
    config, 
    configMeta, 
    getConfig, 
    isEnabled, 
    getConfigMeta, 
    getConfigsByCategory,
    notificationConfigs 
} = useAppConfig();

// Define route mapping for settings (since routes don't change based on config)
const settingsRoutes = {
    'send_monitored_site_email': 'settings.toggle-email',
    'send_monitored_site_notifications': 'settings.toggle-notifications',
    // Future routes can be added here
};

// Loading states for all toggles
const loadingStates = reactive(
    Object.keys(config).reduce((acc, key) => {
        acc[key] = false;
        return acc;
    }, {})
);

// Local state for optimistic updates (reactive copy of global config)
const localConfig = reactive({ ...config });

// Generic toggle function that works for any setting
const toggleSetting = (configKey) => {
    if (!settingsRoutes[configKey] || loadingStates[configKey]) return;

    const routeName = settingsRoutes[configKey];
    const meta = getConfigMeta(configKey);

    // Set loading state
    loadingStates[configKey] = true;
    
    // Optimistic update
    const previousValue = localConfig[configKey];
    localConfig[configKey] = !previousValue;

    router.patch(route(routeName), {}, {
        onSuccess: () => {
            loadingStates[configKey] = false;
        },
        onError: (errors) => {
            // Revert optimistic update on error
            localConfig[configKey] = previousValue;
            loadingStates[configKey] = false;
            console.error(`Failed to update ${meta?.title || configKey}:`, errors);
        },
        preserveState: true,
        preserveScroll: true,
    });
};

// Convenience methods for specific toggles
const toggleEmail = () => toggleSetting('send_monitored_site_email');
const toggleNotifications = () => toggleSetting('send_monitored_site_notifications');

// Computed properties for easy access to setting states
const isSettingEnabled = (configKey) => {
    return Boolean(localConfig[configKey]);
};

const isSettingLoading = (configKey) => {
    return loadingStates[configKey] || false;
};

// Computed property for notification settings (dynamically generated from config metadata)
const notificationSettings = computed(() => {
    return Object.keys(configMeta)
        .filter(key => configMeta[key].category === 'notifications')
        .map(key => ({
            key,
            title: configMeta[key].title,
            description: configMeta[key].description,
            enabled: isSettingEnabled(key),
            loading: isSettingLoading(key),
            route: settingsRoutes[key]
        }));
});
</script>

<style scoped>
.bg-dark-card {
    background: rgba(11, 18, 32, 0.8);
}

.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}
</style>