import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Composable for accessing and managing application configuration
 */
export function useAppConfig() {
    const page = usePage();

    // Reactive config values from global shared props
    const config = computed(() => page.props.appConfig || {});
    const configMeta = computed(() => page.props.configMeta || {});

    // Helper function to get a specific config value
    const getConfig = (key, defaultValue = null) => {
        return config.value[key] ?? defaultValue;
    };

    // Helper function to check if a config value is enabled (for boolean configs)
    const isEnabled = (key) => {
        return Boolean(getConfig(key, false));
    };

    // Helper function to get config metadata
    const getConfigMeta = (key) => {
        return configMeta.value[key] || null;
    };

    // Helper function to get all configs by category
    const getConfigsByCategory = (category) => {
        const result = {};
        Object.keys(configMeta.value).forEach(key => {
            if (configMeta.value[key].category === category) {
                result[key] = {
                    value: config.value[key],
                    meta: configMeta.value[key]
                };
            }
        });
        return result;
    };

    // Helper function to get config title from metadata
    const getConfigTitle = (key) => {
        const meta = getConfigMeta(key);
        return meta ? meta.title : key;
    };

    // Helper function to get config description from metadata
    const getConfigDescription = (key) => {
        const meta = getConfigMeta(key);
        return meta ? meta.description : '';
    };

    // Computed properties for common config groups
    const notificationConfigs = computed(() => getConfigsByCategory('notifications'));
    const emailNotifications = computed(() => isEnabled('send_monitored_site_email'));
    const telegramNotifications = computed(() => isEnabled('send_monitored_site_notifications'));

    return {
        // Core config access
        config: config.value,
        configMeta: configMeta.value,
        
        // Helper functions
        getConfig,
        isEnabled,
        getConfigMeta,
        getConfigsByCategory,
        getConfigTitle,
        getConfigDescription,
        
        // Computed convenience properties
        notificationConfigs,
        emailNotifications,
        telegramNotifications,
    };
}
