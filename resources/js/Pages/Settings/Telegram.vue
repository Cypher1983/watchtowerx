<template>
    <Head title="Telegram Settings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Telegram Settings</h2>
                    <p class="text-sm text-muted mt-1">Manage Telegram bot configurations and notifications</p>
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
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h3 class="text-lg font-semibold">Telegram Configurations</h3>
                                <p class="text-muted text-sm mt-1">Manage Telegram bot tokens and chat IDs for different services</p>
                            </div>
                            <Link
                                :href="route('settings.index')"
                                class="px-4 py-2 bg-gray-600 text-white rounded hover:bg-gray-700 transition-colors"
                            >
                                ← Back to Settings
                            </Link>
                        </div>

                        <div class="space-y-6">
                            <div v-for="telegramConfig in telegramConfigs" :key="telegramConfig.name"
                                 class="border border-white/10 rounded-lg p-6">
                                <div class="flex items-center justify-between mb-4">
                                    <div>
                                        <h4 class="font-medium text-light text-lg">{{ telegramConfig.name }}</h4>
                                        <p v-if="telegramConfig.description" class="text-muted text-sm mt-1">
                                            {{ telegramConfig.description }}
                                        </p>
                                    </div>
                                    <ToggleSwitch
                                        :is-active="telegramConfig.is_active"
                                        :disabled="telegramConfig.updating"
                                        @toggle="toggleTelegramConfig(telegramConfig.name, !telegramConfig.is_active)"
                                    />
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium mb-2 text-light">Bot Token</label>
                                        <input
                                            type="password"
                                            :value="telegramConfig.bot_token_masked"
                                            @input="updateTelegramField(telegramConfig.name, 'bot_token', $event.target.value)"
                                            class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                            placeholder="Enter bot token..."
                                            :disabled="telegramConfig.updating"
                                        >
                                        <p class="text-xs text-muted mt-1">Token is encrypted and stored securely</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium mb-2 text-light">Chat ID</label>
                                        <input
                                            type="text"
                                            :value="telegramConfig.chat_id"
                                            @input="updateTelegramField(telegramConfig.name, 'chat_id', $event.target.value)"
                                            class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                            placeholder="Enter chat ID..."
                                            :disabled="telegramConfig.updating"
                                        >
                                        <p class="text-xs text-muted mt-1">The chat ID where messages will be sent</p>
                                    </div>
                                </div>

                                <div class="mt-4">
                                    <label class="block text-sm font-medium mb-2 text-light">Description</label>
                                    <input
                                        type="text"
                                        :value="telegramConfig.description"
                                        @input="updateTelegramField(telegramConfig.name, 'description', $event.target.value)"
                                        class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                        placeholder="Enter description..."
                                        :disabled="telegramConfig.updating"
                                    >
                                </div>

                                <div class="flex justify-between items-center mt-6">
                                    <div class="text-sm">
                                        <span class="text-muted">Status: </span>
                                        <span :class="telegramConfig.is_active ? 'text-green-400' : 'text-red-400'">
                                            {{ telegramConfig.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                    <button
                                        @click="saveTelegramConfig(telegramConfig.name)"
                                        :disabled="!telegramConfig.hasChanges || telegramConfig.updating"
                                        class="px-6 py-2 bg-primary text-white rounded hover:bg-primary/80 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                                    >
                                        {{ telegramConfig.updating ? 'Saving...' : 'Save Changes' }}
                                    </button>
                                </div>
                            </div>

                            <!-- Empty state -->
                            <div v-if="telegramConfigs.length === 0" class="text-center py-12">
                                <div class="text-muted">
                                    <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                    </svg>
                                    <h3 class="mt-2 text-sm font-medium text-light">No Telegram configurations</h3>
                                    <p class="mt-1 text-sm text-muted">Get started by adding your first Telegram bot configuration.</p>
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
import { ref, reactive, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import axios from 'axios';

const props = defineProps({
    status: {
        type: String,
    },
});

// Status for showing messages
const status = ref(props.status || null);

// Telegram configurations
const telegramConfigs = ref([]);
const telegramConfigChanges = reactive({});

// Fetch telegram configs on mount
onMounted(async () => {
    try {
        const response = await axios.get(route('settings.telegram-configs'));
        telegramConfigs.value = response.data.telegramConfigs.map(config => ({
            ...config,
            updating: false,
            hasChanges: false,
        }));
    } catch (error) {
        console.error('Failed to load Telegram configs:', error);
    }
});

// Telegram configuration methods
const updateTelegramField = (configName, field, value) => {
    if (!telegramConfigChanges[configName]) {
        telegramConfigChanges[configName] = {};
    }
    telegramConfigChanges[configName][field] = value;

    const config = telegramConfigs.value.find(c => c.name === configName);
    if (config) {
        config.hasChanges = true;
    }
};

const saveTelegramConfig = async (configName) => {
    const config = telegramConfigs.value.find(c => c.name === configName);
    if (!config || !telegramConfigChanges[configName]) return;

    config.updating = true;

    try {
        const changes = telegramConfigChanges[configName];
        await axios.patch(route('settings.telegram-configs.update'), {
            name: configName,
            ...changes
        });

        // Update local config
        Object.assign(config, changes);
        config.hasChanges = false;
        delete telegramConfigChanges[configName];

        // Show success message
        status.value = `Telegram configuration '${configName}' updated successfully`;
    } catch (error) {
        console.error('Failed to update Telegram config:', error);
        status.value = 'Failed to update Telegram configuration';
    } finally {
        config.updating = false;
    }
};

const toggleTelegramConfig = async (configName, isActive) => {
    const config = telegramConfigs.value.find(c => c.name === configName);
    if (!config) return;

    config.updating = true;

    try {
        await axios.patch(route('settings.telegram-configs.toggle'), {
            name: configName,
            is_active: isActive
        });

        config.is_active = isActive;
        status.value = `Telegram configuration '${configName}' ${isActive ? 'enabled' : 'disabled'}`;
    } catch (error) {
        console.error('Failed to toggle Telegram config:', error);
        status.value = 'Failed to toggle Telegram configuration';
    } finally {
        config.updating = false;
    }
};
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

.bg-primary {
    background: rgb(110, 231, 183);
}

.text-primary {
    color: rgb(110, 231, 183);
}

.focus\:border-primary:focus {
    border-color: rgb(110, 231, 183);
}

.focus\:ring-primary:focus {
    --tw-ring-color: rgb(110, 231, 183);
}
</style>