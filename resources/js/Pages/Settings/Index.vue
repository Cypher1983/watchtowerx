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
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Status Message -->
                <div v-if="status" class="mb-6">
                    <div class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                        {{ status }}
                    </div>
                </div>
                
                <div class="bg-dark-card border border-white/10 overflow-hidden shadow-xs sm:rounded-lg">
                    <div class="p-6 text-light">
                        <h3 class="text-lg font-semibold mb-4">Application Settings</h3>
                        <p class="text-muted">Settings configuration will be available here in future updates.</p>
                        
                        <!-- Placeholder for future settings sections -->
                        <div class="mt-8 space-y-6">
                            <!-- Theme Settings -->
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-2">Appearance</h4>
                                <p class="text-muted text-sm mb-6">Customize the application's visual theme</p>
                                
                                <div class="space-y-4">
                                    <div class="flex items-center justify-between py-3">
                                        <div class="flex-1">
                                            <h5 class="text-sm font-medium text-light">Theme Preference</h5>
                                            <p class="text-xs text-muted mt-1">
                                                Current: {{ currentThemeOption?.label || 'Unknown' }}
                                                <span v-if="currentTheme === 'auto'">
                                                    (Using {{ resolvedTheme }})
                                                </span>
                                            </p>
                                        </div>
                                        <div class="flex gap-2">
                                            <button
                                                v-for="option in themeOptions"
                                                :key="option.value"
                                                @click="updateTheme(option.value)"
                                                class="theme-btn"
                                                :class="{ 
                                                    'theme-btn-active': currentTheme === option.value,
                                                    'theme-btn-disabled': isThemeUpdating
                                                }"
                                                :disabled="isThemeUpdating"
                                                :title="option.description"
                                            >
                                                <!-- Moon icon -->
                                                <svg
                                                    v-if="option.icon === 'moon'"
                                                    class="w-4 h-4"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
                                                    />
                                                </svg>
                                                <!-- Sun icon -->
                                                <svg
                                                    v-else-if="option.icon === 'sun'"
                                                    class="w-4 h-4"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"
                                                    />
                                                </svg>
                                                <!-- Squares icon for grey -->
                                                <svg
                                                    v-else-if="option.icon === 'squares'"
                                                    class="w-4 h-4"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"
                                                    />
                                                </svg>
                                                <!-- Computer icon -->
                                                <svg
                                                    v-else-if="option.icon === 'computer'"
                                                    class="w-4 h-4"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24"
                                                >
                                                    <path
                                                        stroke-linecap="round"
                                                        stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                                                    />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-4">General</h4>
                                <p class="text-muted text-sm mb-6">General application settings</p>

                                <div class="space-y-4">
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between py-3 border-b border-white/5">
                                        <div class="flex-1">
                                            <h5 class="text-sm font-medium text-light">URL Monitor Timeout (Seconds)</h5>
                                            <p class="text-xs text-muted mt-1">
                                                Per-request timeout for each URL monitoring attempt. Lower values improve alert speed.
                                            </p>
                                        </div>

                                        <form class="flex items-center gap-2" @submit.prevent="saveUrlMonitorTimeout">
                                            <input
                                                v-model.number="urlMonitorTimeoutSeconds"
                                                type="number"
                                                min="1"
                                                max="120"
                                                step="1"
                                                class="timeout-input"
                                                :disabled="isSavingUrlMonitorTimeout"
                                                aria-label="URL monitor timeout in seconds"
                                            >
                                            <button
                                                type="submit"
                                                class="save-btn"
                                                :disabled="isSavingUrlMonitorTimeout"
                                            >
                                                {{ isSavingUrlMonitorTimeout ? 'Saving...' : 'Save' }}
                                            </button>
                                        </form>
                                    </div>

                                    <div class="flex flex-col gap-3 py-3">
                                        <div>
                                            <h5 class="text-sm font-medium text-light">Resource Alert Thresholds (%)</h5>
                                            <p class="text-xs text-muted mt-1">
                                                CPU/RAM/Disk percentage levels that trigger alerts when crossed. Global default — can be overridden per server.
                                            </p>
                                        </div>

                                        <div class="flex flex-wrap gap-2">
                                            <span
                                                v-for="t in thresholds"
                                                :key="t"
                                                class="threshold-tag"
                                            >
                                                {{ t }}%
                                                <button
                                                    type="button"
                                                    class="threshold-tag-remove"
                                                    :disabled="isSavingThresholds"
                                                    @click="removeThreshold(t)"
                                                    aria-label="Remove threshold"
                                                >×</button>
                                            </span>
                                        </div>

                                        <form class="flex items-center gap-2" @submit.prevent="addThreshold">
                                            <input
                                                v-model.number="newThreshold"
                                                type="number"
                                                min="1"
                                                max="99"
                                                step="1"
                                                placeholder="e.g. 85"
                                                class="timeout-input"
                                                :disabled="isSavingThresholds"
                                                aria-label="New threshold percentage"
                                            >
                                            <button type="submit" class="save-btn" :disabled="isSavingThresholds || !newThreshold">
                                                Add
                                            </button>
                                            <button type="button" class="save-btn" :disabled="isSavingThresholds" @click="saveThresholds">
                                                {{ isSavingThresholds ? 'Saving...' : 'Save' }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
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
                                        <ToggleSwitch
                                            :is-active="setting.enabled"
                                            :disabled="setting.loading"
                                            @toggle="toggleSetting(setting.key)"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-4">Telegram</h4>
                                <p class="text-muted text-sm mb-6">Telegram messaging configuration</p>
                                
                                <div class="space-y-4">
                                    <!-- Dynamic Telegram Settings Toggles -->
                                    <div 
                                        v-for="setting in telegramSettings" 
                                        :key="setting.key"
                                        class="flex items-center justify-between py-3 border-b border-white/5 last:border-b-0"
                                    >
                                        <div class="flex-1">
                                            <h5 class="text-sm font-medium text-light">{{ setting.title }}</h5>
                                            <p class="text-xs text-muted mt-1">{{ setting.description }}</p>
                                        </div>
                                        <ToggleSwitch
                                            :is-active="setting.enabled"
                                            :disabled="setting.loading"
                                            @toggle="toggleSetting(setting.key)"
                                        />
                                    </div>
                                </div>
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
import { Head, router, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import { useAppConfig } from '@/composables/useAppConfig.js';
import { useTheme } from '@/composables/useTheme.js';

const props = defineProps({
    status: {
        type: String,
    },
});

// Status for showing messages
const status = ref(props.status || null);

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

// Use theme composable
const {
    currentTheme,
    themeOptions,
    resolvedTheme,
    isUpdating: isThemeUpdating,
    currentThemeOption,
    updateTheme,
} = useTheme();

// Define route mapping for settings (since routes don't change based on config)
const settingsRoutes = {
    'send_monitored_site_email': 'settings.toggle-email',
    'send_monitored_site_notifications': 'settings.toggle-notifications',
    'telegram_disabled': 'settings.toggle-generic',
    // Future routes can be added here
};

// Loading states for all toggles
const loadingStates = reactive(
    Object.keys(config.value || {}).reduce((acc, key) => {
        acc[key] = false;
        return acc;
    }, {})
);

// Local state for optimistic updates (reactive copy of global config)
const localConfig = reactive({ ...(config.value || {}) });
const urlMonitorTimeoutSeconds = ref(Number(getConfig('url_monitor_timeout_seconds', 15)));
const isSavingUrlMonitorTimeout = ref(false);

const thresholds = ref([...(getConfig('resource_alert_thresholds', [50, 75, 90]))].sort((a, b) => a - b));
const newThreshold = ref(null);
const isSavingThresholds = ref(false);

const addThreshold = () => {
    const val = Number(newThreshold.value);
    if (!Number.isInteger(val) || val < 1 || val > 99) return;
    if (!thresholds.value.includes(val)) {
        thresholds.value = [...thresholds.value, val].sort((a, b) => a - b);
    }
    newThreshold.value = null;
};

const removeThreshold = (val) => {
    thresholds.value = thresholds.value.filter(t => t !== val);
};

const saveThresholds = () => {
    if (isSavingThresholds.value || thresholds.value.length === 0) return;
    isSavingThresholds.value = true;

    router.patch(route('settings.update-resource-alert-thresholds'), {
        resource_alert_thresholds: thresholds.value,
    }, {
        onSuccess: () => { isSavingThresholds.value = false; },
        onError: () => { isSavingThresholds.value = false; },
        preserveState: true,
        preserveScroll: true,
    });
};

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

    // Handle generic route with field parameter
    const routeParams = routeName === 'settings.toggle-generic' ? { field: configKey } : {};

    router.patch(route(routeName, routeParams), {}, {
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

const saveUrlMonitorTimeout = () => {
    if (isSavingUrlMonitorTimeout.value) return;

    const timeoutValue = Number(urlMonitorTimeoutSeconds.value);
    if (!Number.isInteger(timeoutValue) || timeoutValue < 1 || timeoutValue > 120) {
        return;
    }

    isSavingUrlMonitorTimeout.value = true;

    router.patch(route('settings.update-url-monitor-timeout'), {
        url_monitor_timeout_seconds: timeoutValue,
    }, {
        onSuccess: () => {
            localConfig.url_monitor_timeout_seconds = timeoutValue;
            isSavingUrlMonitorTimeout.value = false;
        },
        onError: () => {
            isSavingUrlMonitorTimeout.value = false;
        },
        preserveState: true,
        preserveScroll: true,
    });
};

// Computed properties for easy access to setting states
const isSettingEnabled = (configKey) => {
    return Boolean(localConfig[configKey]);
};

const isSettingLoading = (configKey) => {
    return loadingStates[configKey] || false;
};

// Computed property for notification settings (dynamically generated from config metadata)
const notificationSettings = computed(() => {
    if (!configMeta.value || !config.value) return [];
    
    return Object.keys(configMeta.value)
        .filter(key => configMeta.value[key]?.category === 'notifications')
        .map(key => ({
            key,
            title: configMeta.value[key]?.title || key,
            description: configMeta.value[key]?.description || '',
            enabled: Boolean(config.value[key]),
            loading: isSettingLoading(key),
            route: settingsRoutes[key]
        }));
});

// Computed property for telegram settings (dynamically generated from config metadata)
const telegramSettings = computed(() => {
    if (!configMeta.value || !config.value) return [];
    
    return Object.keys(configMeta.value)
        .filter(key => configMeta.value[key]?.category === 'telegram')
        .map(key => ({
            key,
            title: configMeta.value[key]?.title || key,
            description: configMeta.value[key]?.description || '',
            enabled: Boolean(config.value[key]),
            loading: isSettingLoading(key),
            route: settingsRoutes[key]
        }));
});
</script>

<style scoped>
.bg-dark-card {
    background: var(--bg-card);
}

.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.theme-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-hover);
    color: var(--text-secondary);
    transition: all 150ms ease-in-out;
    cursor: pointer;
}

.theme-btn:hover:not(:disabled) {
    background: rgba(110, 231, 183, 0.1);
    border-color: rgba(110, 231, 183, 0.2);
    color: var(--text-accent);
}

.theme-btn-active {
    background: rgba(110, 231, 183, 0.15) !important;
    border-color: rgba(110, 231, 183, 0.3) !important;
    color: var(--text-accent) !important;
}

.theme-btn-disabled,
.theme-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.timeout-input {
    width: 88px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.15);
    border-radius: 8px;
    padding: 0.5rem 0.625rem;
    color: var(--text-primary);
    font-size: 0.875rem;
}

.timeout-input:focus {
    outline: none;
    border-color: rgba(110, 231, 183, 0.5);
    box-shadow: 0 0 0 2px rgba(110, 231, 183, 0.15);
}

.save-btn {
    border: 1px solid rgba(110, 231, 183, 0.35);
    background: rgba(110, 231, 183, 0.12);
    color: rgb(167, 243, 208);
    border-radius: 8px;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 600;
    transition: all 150ms ease-in-out;
}

.save-btn:hover:not(:disabled) {
    background: rgba(110, 231, 183, 0.18);
    border-color: rgba(110, 231, 183, 0.45);
}

.save-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.threshold-tag {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem 0.625rem;
    border-radius: 9999px;
    border: 1px solid rgba(110, 231, 183, 0.3);
    background: rgba(110, 231, 183, 0.1);
    color: rgb(167, 243, 208);
    font-size: 0.8125rem;
    font-weight: 500;
}

.threshold-tag-remove {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    border-radius: 9999px;
    background: transparent;
    color: rgb(167, 243, 208);
    font-size: 1rem;
    line-height: 1;
    opacity: 0.6;
    cursor: pointer;
    transition: opacity 150ms ease-in-out;
}

.threshold-tag-remove:hover:not(:disabled) {
    opacity: 1;
}

.threshold-tag-remove:disabled {
    cursor: not-allowed;
}
</style>